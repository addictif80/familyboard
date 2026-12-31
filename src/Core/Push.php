<?php
namespace App\Core;

use App\Models\AppSetting;
use App\Models\Notification;
use App\Models\PushSubscription;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;

class Push
{
    public static function vapidPublicKey(): string
    {
        return self::getKeys()['publicKey'];
    }

    private static function getKeys(): array
    {
        $public = AppSetting::get('vapid_public_key');
        $private = AppSetting::get('vapid_private_key');
        if (!$public || !$private) {
            $keys = VAPID::createVapidKeys();
            AppSetting::set('vapid_public_key', $keys['publicKey']);
            AppSetting::set('vapid_private_key', $keys['privateKey']);
            $public = $keys['publicKey'];
            $private = $keys['privateKey'];
        }
        return ['publicKey' => $public, 'privateKey' => $private];
    }

    /**
     * Abonnement Web Push prêt à l'envoi. Le format de chiffrement doit être indiqué : sans lui la bibliothèque retombe sur
     * « aesgcm » (ancien brouillon, que Safari / iOS n'accepte pas). Abonnement sans format enregistré = ancien : aes128gcm,
     * supporté par tous les navigateurs actuels.
     */
    public static function subscriptionFor(array $sub): Subscription
    {
        $encoding = in_array($sub['content_encoding'] ?? null, PushSubscription::ENCODINGS, true) ? $sub['content_encoding'] : 'aes128gcm';
        return Subscription::create([
            'endpoint' => $sub['endpoint'],
            'keys' => [
                'p256dh' => $sub['p256dh'],
                'auth'   => $sub['auth_key'],
            ],
            'contentEncoding' => $encoding,
        ]);
    }

    /** Contact VAPID : l'adresse publique (https) de l'application si elle est fixée, sinon l'ancienne valeur par défaut. */
    private static function vapidSubject(): string
    {
        $url = Url::configured();
        return ($url !== null && str_starts_with($url, 'https://')) ? $url : 'mailto:contact@familyboard.app';
    }

    /** $category : catégorie de notification (voir NotificationPreference) pour appliquer les préférences et
     *  les heures calmes de l'utilisateur ; null = jamais filtré (messages de sécurité, facturation…). */
    public static function sendToUser(int $userId, string $title, string $message, ?string $link = null, ?string $category = null, ?string $type = null): void
    {
        if ($category !== null && !\App\Models\NotificationPreference::pushAllowed($userId, $category)) return;
        // Canal ntfy / Gotify de l'utilisateur (file d'envoi, aucun réseau ici) : mêmes réglages Push, liste blanche de types.
        PushChannels::enqueue($userId, $title, $message, $link, $type, $category);
        $subs = PushSubscription::getByUser($userId);
        if (!$subs) return;

        $keys = self::getKeys();
        $webPush = new WebPush([
            'VAPID' => [
                'subject'    => self::vapidSubject(),
                'publicKey'  => $keys['publicKey'],
                'privateKey' => $keys['privateKey'],
            ],
        ]);

        // 'unread' alimente le badge natif de l'app (Badging API, voir sw.js) — compté ici,
        // après l'insertion de cette notification (Notification::create() appelle sendToUser()
        // une fois la ligne déjà en base), donc déjà à jour avec elle incluse.
        $payload = json_encode([
            'title'  => $title,
            'body'   => $message,
            'url'    => $link ?: '/',
            'unread' => Notification::getUnreadCount($userId),
        ]);

        foreach ($subs as $sub) {
            $webPush->queueNotification(self::subscriptionFor($sub), $payload);
        }

        foreach ($webPush->flush() as $report) {
            if ($report->isSuccess()) continue;
            if ($report->isSubscriptionExpired()) {
                PushSubscription::deleteByEndpoint($report->getEndpoint());
                continue;
            }
            // Échec non lié à l'expiration (timeout, erreur serveur du service de push...) :
            // on ne supprime pas l'abonnement (il peut redevenir valide), mais on trace
            // l'échec pour qu'un problème récurrent (ex. mauvaise config VAPID) soit visible
            // dans les logs plutôt que silencieusement avalé.
            error_log('[Push] Envoi échoué vers ' . $report->getEndpoint() . ' : ' . $report->getReason());
        }
    }
}
