<?php
namespace App\Core;

use App\Models\AbmailSettings;
use App\Models\Document;
use App\Models\MailScanMessage;
use App\Models\Notification;
use App\Models\User;

/**
 * Réception d'un message de scan envoyé par abmailserver (voir MailScanSignature pour le contrat de
 * signature). Un appel = un message ; chaque pièce jointe est rangée dans Documents (OCR), mise de
 * côté « à traiter » (illisible), ou refusée (abmailserver la conserve alors dans « refusés ») —
 * jamais de perte silencieuse.
 */
class MailScanIngest
{
    /**
     * @param array<string,string> $headers  clés en minuscules : x-ab-timestamp, x-ab-message-id, x-ab-family, x-ab-sender, x-ab-sender-verified, x-ab-signature
     * @param array<int,array{name:string,type:string,tmp_name:string,error:int,size:int}> $files
     * @return array{0:int,1:array} [statut HTTP, corps JSON]
     */
    public static function handle(array $headers, array $files, ?int $now = null): array
    {
        if (!AbmailSettings::enabled()) return [404, ['ok' => false, 'error' => 'disabled']];

        $ts        = (int)($headers['x-ab-timestamp'] ?? 0);
        $messageId = trim($headers['x-ab-message-id'] ?? '');
        $slug      = trim($headers['x-ab-family'] ?? '');
        $sender    = strtolower(trim($headers['x-ab-sender'] ?? ''));
        $verified  = ($headers['x-ab-sender-verified'] ?? '0') === '1';
        $signature = trim($headers['x-ab-signature'] ?? '');
        if ($ts <= 0 || $messageId === '' || strlen($messageId) > 255 || $slug === '' || $signature === '') {
            return [400, ['ok' => false, 'error' => 'bad_request']];
        }

        // Empreinte de ce qui a été réellement reçu (jamais de celle annoncée par l'appelant).
        $received = [];
        foreach ($files as $f) {
            if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_file($f['tmp_name'])) {
                return [400, ['ok' => false, 'error' => 'upload_error']];
            }
            $received[] = [
                'name'   => (string)$f['name'],
                'mime'   => strtolower(trim(explode(';', (string)$f['type'])[0])),
                'sha256' => hash_file('sha256', $f['tmp_name']),
                'path'   => $f['tmp_name'],
                'size'   => (int)$f['size'],
            ];
        }
        $forSignature = array_map(fn($r) => ['sha256' => $r['sha256'], 'mime' => $r['mime'], 'name' => $r['name']], $received);

        if (!MailScanSignature::verify(AbmailSettings::webhookSecret(), $signature, $ts, $messageId, $slug, $sender, $verified, $forSignature, $now)) {
            return [401, ['ok' => false, 'error' => 'bad_signature']];
        }

        $family = Database::fetch('SELECT id, name FROM families WHERE mail_slug = ?', [$slug]);
        if (!$family) return [404, ['ok' => false, 'error' => 'unknown_family']];
        $familyId = (int)$family['id'];

        if (!MailScanMessage::claim($messageId, $familyId, $sender)) {
            return [200, ['ok' => true, 'duplicate' => true, 'files' => []]];
        }

        try {
            $results = self::process($familyId, $messageId, $sender, $verified, $received);
        } catch (\Throwable $e) {
            // Le message n'a pas été traité jusqu'au bout : libérer l'identifiant pour qu'abmailserver
            // puisse réessayer (5xx), au lieu de le prendre pour un doublon déjà reçu.
            MailScanMessage::release($messageId);
            error_log('[mail-scan] ' . $e->getMessage());
            return [500, ['ok' => false, 'error' => 'processing_failed']];
        }
        return [200, ['ok' => true, 'duplicate' => false, 'files' => $results]];
    }

    private static function process(int $familyId, string $messageId, string $sender, bool $verified, array $received): array
    {
        // Seuls les expéditeurs vérifiés ET membres de cette famille sont acceptés : l'en-tête « De »
        // se falsifie, la vérification est faite côté serveur de messagerie (signée avec le message).
        $user = ($verified && $sender !== '') ? User::findByEmail($sender) : null;
        $userId = ($user && (int)$user['family_id'] === $familyId) ? (int)$user['id'] : null;

        $results = [];
        $toReview = 0;
        $processed = 0;
        foreach ($received as $r) {
            $name = $r['name'];
            if ($userId === null) {
                $reason = $verified ? 'sender_not_member' : 'sender_not_verified';
                MailScanMessage::recordFile($familyId, $messageId, null, $name, $r['mime'], $r['sha256'], 'rejected', $reason);
                $results[] = ['name' => $name, 'status' => 'rejected', 'reason' => $reason];
                continue;
            }

            $cls = MailScanFiles::classify($name, $r['path'], $r['size']);
            if ($cls['kind'] === 'rejected') {
                MailScanMessage::recordFile($familyId, $messageId, $userId, $name, $r['mime'], $r['sha256'], 'rejected', $cls['reason']);
                $results[] = ['name' => $name, 'status' => 'rejected', 'reason' => $cls['reason']];
                continue;
            }

            $work = null;
            try {
                $path = $r['path'];
                $ext = MailScanFiles::extension($name);
                $mime = MailScanFiles::DIRECT[$ext] ?? 'application/pdf';
                $convertedFrom = null;
                if ($cls['kind'] === 'office') {
                    $work = sys_get_temp_dir() . '/mailscan_' . bin2hex(random_bytes(8));
                    mkdir($work, 0700, true);
                    $pdf = MailScanFiles::convertToPdf($path, $ext, $work);
                    if ($pdf === null) {
                        // Pas de conversion possible (LibreOffice absent ou échec) : on ne range pas un
                        // fichier qu'on ne sait pas lire ; abmailserver le garde dans « refusés ».
                        MailScanMessage::recordFile($familyId, $messageId, $userId, $name, $r['mime'], $r['sha256'], 'rejected', 'conversion_failed');
                        $results[] = ['name' => $name, 'status' => 'rejected', 'reason' => 'conversion_failed'];
                        continue;
                    }
                    $path = $pdf;
                    $convertedFrom = $name;
                }

                $text = OcrHelper::run($path, $mime);
                $storeName = $convertedFrom ? (pathinfo($name, PATHINFO_FILENAME) . '.pdf') : $name;
                // On range une copie : le fichier d'origine reste géré par PHP (nettoyé en fin de requête).
                $copy = ($work ?? sys_get_temp_dir()) . '/m_' . bin2hex(random_bytes(6));
                if (!@copy($path, $copy)) throw new \RuntimeException('copie impossible');
                $file = ['name' => $storeName, 'type' => $mime, 'tmp_name' => $copy, 'error' => UPLOAD_ERR_OK, 'size' => filesize($copy), 'local_trusted' => true];

                if ($text === '') {
                    // Illisible pour l'OCR : mis de côté pour tri manuel, la famille est prévenue.
                    [$stored] = FileStore::save('documents', $familyId, $userId, $file);
                    MailScanMessage::recordFile($familyId, $messageId, $userId, $name, $r['mime'], $r['sha256'], 'to_review', 'ocr_empty', null, $stored);
                    $results[] = ['name' => $name, 'status' => 'to_review', 'reason' => 'ocr_empty'];
                    $toReview++;
                    continue;
                }

                $title = trim(pathinfo($name, PATHINFO_FILENAME)) ?: 'Document reçu par e-mail';
                $notes = 'Reçu par e-mail de ' . $sender . ' le ' . date('d/m/Y') . ($convertedFrom ? ' (converti depuis ' . $convertedFrom . ')' : '');
                $docId = Document::create($familyId, $userId, [
                    'title'       => mb_substr($title, 0, 180),
                    'doc_type'    => 'auto',
                    'issue_date'  => '',
                    'expiry_date' => OcrHelper::extractExpiryDate($text) ?: '',
                    'tags'        => 'scan-mail',
                    'notes'       => $notes,
                    'ocr_text'    => $text,
                ], $file);
                MailScanMessage::recordFile($familyId, $messageId, $userId, $name, $r['mime'], $r['sha256'], 'processed', null, $docId);
                $results[] = ['name' => $name, 'status' => 'processed', 'document_id' => $docId];
                $processed++;
            } finally {
                if ($work) self::removeDir($work);
            }
        }

        if ($processed > 0) {
            Notification::notifyFamily($familyId, 0, 'documents', 'Nouveaux documents scannés',
                $processed . ' document(s) reçu(s) par e-mail et rangé(s) dans Documents.', BASE_URL . '/documents');
        }
        if ($toReview > 0) {
            Notification::notifyFamily($familyId, 0, 'documents', 'Scan à traiter',
                $toReview . ' pièce(s) jointe(s) reçue(s) par e-mail n\'ont pas pu être lues automatiquement : à trier à la main.', BASE_URL . '/documents');
        }
        return $results;
    }

    private static function removeDir(string $dir): void
    {
        if (!is_dir($dir)) return;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }
}
