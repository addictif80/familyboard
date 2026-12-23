<?php
namespace App\Core;

use App\Models\AbmailSettings;
use App\Models\Notification;
use App\Models\User;

/**
 * Prévient la famille (cloche + notification push) quand un mail arrive dans sa boîte abmailserver.
 * Tâche planifiée chaque minute : on interroge abmailserver (liste des non lus si disponible, sinon simple
 * compteur) et on compare à l'état du relevé précédent. Premier relevé d'une famille = initialisation
 * silencieuse. Limites connues : sans liste de messages, un mail reçu pendant qu'un autre est lu entre deux
 * relevés passe inaperçu (le compteur n'augmente pas) ; avec la liste, un ancien mail remarqué « non lu » à la
 * main peut être pris pour nouveau s'il dépasse l'identifiant le plus élevé vu parmi les non lus.
 */
class MailNotifier
{
    /** Durée maximale d'un passage (le cron tourne chaque minute, sous verrou). */
    private const BUDGET_SECONDS = 45;
    private const LIST_LIMIT = 5;

    /**
     * Décision pure (testable sans réseau ni base).
     * @param ?array $messages liste des non lus (Abmail::unreadMessages) ; null = route non disponible
     * @return array{notify:?array{title:string,message:string},unread:?int,max_uid:?int}
     *         unread = null → relevé inutilisable, ne rien enregistrer
     */
    public static function decide(?int $prevUnread, ?int $prevMaxUid, ?int $unread, ?array $messages): array
    {
        if ($unread === null) return ['notify' => null, 'unread' => null, 'max_uid' => $prevMaxUid];

        if ($messages !== null) {
            $inbox = array_values(array_filter($messages, fn($m) => ($m['folder'] ?? '') === 'INBOX'));
            $currentMax = $inbox ? max(array_column($inbox, 'uid')) : null;
            if ($prevMaxUid === null) { // premier relevé : initialisation silencieuse
                return ['notify' => null, 'unread' => $unread, 'max_uid' => $currentMax ?? 0];
            }
            $new = array_values(array_filter($inbox, fn($m) => $m['uid'] > $prevMaxUid));
            $maxUid = max($prevMaxUid, $currentMax ?? 0);
            if (!$new) return ['notify' => null, 'unread' => $unread, 'max_uid' => $maxUid];

            usort($new, fn($a, $b) => $b['uid'] <=> $a['uid']); // le plus récent d'abord
            $k = count($new);
            if ($k >= self::LIST_LIMIT && $prevUnread !== null && $unread - $prevUnread > $k) $k = $unread - $prevUnread; // la liste est tronquée
            $latest = $new[0];
            $from = $latest['from'] !== '' ? $latest['from'] : 'un expéditeur inconnu';
            $notify = $k === 1
                ? ['title' => 'Nouveau message de ' . mb_substr($from, 0, 60), 'message' => mb_substr($latest['subject'], 0, 120)]
                : ['title' => $k . ' nouveaux messages', 'message' => mb_substr('Dernier : ' . $latest['subject'] . ' — ' . $from, 0, 140)];
            return ['notify' => $notify, 'unread' => $unread, 'max_uid' => $maxUid];
        }

        // Pas de liste : on ne voit que le compteur.
        if ($prevUnread === null || $unread <= $prevUnread) return ['notify' => null, 'unread' => $unread, 'max_uid' => $prevMaxUid];
        $d = $unread - $prevUnread;
        return ['notify' => [
            'title'   => $d === 1 ? 'Nouveau message' : $d . ' nouveaux messages',
            'message' => 'La messagerie de la famille compte ' . $unread . ' message' . ($unread > 1 ? 's' : '') . ' non lu' . ($unread > 1 ? 's' : '') . '.',
        ], 'unread' => $unread, 'max_uid' => $prevMaxUid];
    }

    /** Un passage sur les familles dont le relevé est le plus ancien. @return string résumé pour le journal des tâches */
    public static function run(?int $now = null): string|false
    {
        if (!AbmailSettings::configured()) return false;
        $start = $now ?? time();
        $families = Database::fetchAll(
            'SELECT id, mail_slug, mail_notify_unread, mail_notify_max_uid FROM families
             WHERE mail_provisioned_at IS NOT NULL AND mail_slug IS NOT NULL
             ORDER BY mail_notify_checked_at IS NOT NULL, mail_notify_checked_at ASC LIMIT 500'
        );
        $checked = $notified = $failed = 0;
        foreach ($families as $f) {
            if ($now === null && time() - $start > self::BUDGET_SECONDS) break;
            $r = Abmail::unreadMessages($f['mail_slug'], self::LIST_LIMIT);
            $unread = $r['unread'] ?? Abmail::unread($f['mail_slug']);
            $d = self::decide(
                $f['mail_notify_unread'] === null ? null : (int)$f['mail_notify_unread'],
                $f['mail_notify_max_uid'] === null ? null : (int)$f['mail_notify_max_uid'],
                $unread, $r['messages']
            );
            // Relevé inutilisable (abmailserver injoignable) : on retentera au prochain passage, sans perdre l'état.
            if ($d['unread'] === null) { $failed++; Database::execute('UPDATE families SET mail_notify_checked_at = NOW() WHERE id = ?', [(int)$f['id']]); continue; }
            // État enregistré AVANT d'envoyer : en cas d'incident, mieux vaut manquer une notification que la répéter chaque minute.
            Database::execute(
                'UPDATE families SET mail_notify_unread = ?, mail_notify_max_uid = ?, mail_notify_checked_at = NOW() WHERE id = ?',
                [$d['unread'], $d['max_uid'], (int)$f['id']]
            );
            $checked++;
            if ($d['notify']) { self::notifyFamily((int)$f['id'], $d['notify']['title'], $d['notify']['message']); $notified++; }
        }
        return "$checked famille(s) relevée(s), $notified notifiée(s)" . ($failed ? ", $failed injoignable(s)" : '');
    }

    /** Membres concernés : tous sauf les co-parents (accès restreint) et les ados (messagerie non proposée). */
    private static function notifyFamily(int $familyId, string $title, string $message): void
    {
        foreach (User::getByFamily($familyId) as $u) {
            if (in_array($u['role'], ['coparent', 'ado'], true)) continue;
            Notification::create((int)$u['id'], 'mail', $title, $message, BASE_URL . '/messagerie');
        }
    }
}
