<?php
namespace App\Controllers;

use App\Core\MailScanIngest;

/**
 * POST /api/mail-scan/ingest — appelé uniquement par abmailserver (signature HMAC, pas de session ni
 * de CSRF). Multipart : champ « files[] » (pièces jointes, dans l'ordre signé) + en-têtes X-AB-*.
 */
class MailScanController extends BaseController
{
    public function ingest(array $params): void
    {
        $headers = [];
        foreach (['timestamp', 'message-id', 'family', 'sender', 'sender-verified', 'signature'] as $h) {
            $key = 'HTTP_X_AB_' . strtoupper(str_replace('-', '_', $h));
            $headers['x-ab-' . $h] = (string)($_SERVER[$key] ?? '');
        }
        [$status, $body] = MailScanIngest::handle($headers, self::normalizeFiles($_FILES['files'] ?? null));
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($body);
    }

    /** $_FILES['files'] au format PHP « tableau de champs » → liste de fichiers, dans l'ordre reçu. */
    public static function normalizeFiles($raw): array
    {
        if (!is_array($raw) || !isset($raw['name'])) return [];
        if (!is_array($raw['name'])) return [$raw];
        $out = [];
        foreach (array_keys($raw['name']) as $i) {
            $out[] = ['name' => $raw['name'][$i], 'type' => $raw['type'][$i], 'tmp_name' => $raw['tmp_name'][$i], 'error' => $raw['error'][$i], 'size' => $raw['size'][$i]];
        }
        return $out;
    }
}
