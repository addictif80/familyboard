<?php
namespace App\Core;

use App\Models\AbmailSettings;
use App\Models\Family;

/** Cycle de vie de la messagerie d'une famille : création paresseuse des boîtes, compteur, suppression. */
class FamilyMail
{
    /**
     * Crée (une seule fois) les deux boîtes de la famille. Idempotent des deux côtés.
     * @return array{ok:bool,error:?string,family:?array}
     */
    public static function ensureProvisioned(int $familyId): array
    {
        if (!AbmailSettings::configured()) return ['ok' => false, 'error' => 'Messagerie non activée.', 'family' => null];
        $row = Database::fetch('SELECT * FROM families WHERE id = ?', [$familyId]);
        if (!$row) return ['ok' => false, 'error' => 'Famille introuvable.', 'family' => null];
        if (!empty($row['mail_provisioned_at']) && !empty($row['mail_address'])) return ['ok' => true, 'error' => null, 'family' => $row];

        $lastError = null;
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $slug = Family::ensureMailSlug($familyId, $attempt);
            $res = Abmail::createFamily($slug);
            if ($res['ok']) {
                Database::execute(
                    'UPDATE families SET mail_address = ?, mail_scan_address = ?, mail_provisioned_at = NOW() WHERE id = ?',
                    [$res['addresses']['family'], $res['addresses']['scan'], $familyId]
                );
                return ['ok' => true, 'error' => null, 'family' => Database::fetch('SELECT * FROM families WHERE id = ?', [$familyId])];
            }
            $lastError = $res['error'];
            if (!$res['conflict']) break; // seul un conflit d'adresse justifie un autre slug
        }
        error_log('[abmail] provisionnement famille ' . $familyId . ' : ' . $lastError);
        return ['ok' => false, 'error' => $lastError, 'family' => null];
    }

    /**
     * Non lus, mis en cache 60 s en session. $network = false : ne lit QUE le cache (même périmé) — c'est le mode
     * du menu, qui ne doit jamais attendre abmailserver ; le badge est ensuite rafraîchi par /api/mail/unread.
     * null = inconnu.
     */
    public static function unreadCached(array $family, bool $refresh = false, bool $network = true): ?int
    {
        if (empty($family['mail_slug']) || empty($family['mail_provisioned_at'])) return null;
        $c = $_SESSION['mail_unread'] ?? null;
        $same = is_array($c) && ($c['slug'] ?? '') === $family['mail_slug'];
        if (!$network) return $same ? $c['n'] : null;
        if (!$refresh && $same && time() - (int)$c['at'] < 60) return $c['n'];
        $n = Abmail::unread($family['mail_slug']);
        $_SESSION['mail_unread'] = ['slug' => $family['mail_slug'], 'n' => $n, 'at' => time()];
        return $n;
    }

    /**
     * Derniers non lus (titre + expéditeur), cache de 60 s en session. 'supported' = false si abmailserver
     * n'offre pas encore la liste (on n'affiche alors que le compteur).
     * @return array{unread:?int,messages:array,supported:bool}
     */
    public static function recentCached(array $family, bool $refresh = false): array
    {
        $none = ['unread' => null, 'messages' => [], 'supported' => false];
        if (empty($family['mail_slug']) || empty($family['mail_provisioned_at'])) return $none;
        $c = $_SESSION['mail_recent'] ?? null;
        if (!$refresh && is_array($c) && ($c['slug'] ?? '') === $family['mail_slug'] && time() - (int)$c['at'] < 60) return $c['data'];

        $r = Abmail::unreadMessages($family['mail_slug'], 5);
        $unread = $r['unread'] ?? Abmail::unread($family['mail_slug']);
        $data = ['unread' => $unread, 'messages' => $r['messages'] ?? [], 'supported' => $r['messages'] !== null];
        $_SESSION['mail_recent'] = ['slug' => $family['mail_slug'], 'at' => time(), 'data' => $data];
        $_SESSION['mail_unread'] = ['slug' => $family['mail_slug'], 'n' => $unread, 'at' => time()];
        return $data;
    }

    /** À la suppression de la famille : demande la suppression différée des boîtes (jamais bloquant). */
    public static function onFamilyDeleted(int $familyId): void
    {
        try {
            $row = Database::fetch('SELECT mail_slug, mail_provisioned_at FROM families WHERE id = ?', [$familyId]);
            if ($row && !empty($row['mail_slug']) && !empty($row['mail_provisioned_at']) && AbmailSettings::configured()) {
                if (!Abmail::deleteFamily($row['mail_slug'])) error_log('[abmail] suppression des boîtes de la famille ' . $familyId . ' non confirmée');
            }
        } catch (\Throwable $e) {
            error_log('[abmail] suppression famille ' . $familyId . ' : ' . $e->getMessage());
        }
    }
}
