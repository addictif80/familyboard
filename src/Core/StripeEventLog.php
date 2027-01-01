<?php
namespace App\Core;

/**
 * Déduplication et ordre des événements du webhook Stripe (table stripe_webhook_events).
 *
 * Constats avant : (1) un événement relivré était traité deux fois ; (2) un ancien customer.subscription.updated « active » livré
 * APRÈS un customer.subscription.deleted remettait l'abonnement en « active » (le contenu de l'événement est un instantané de
 * l'abonnement au moment de l'événement) ; (3) une erreur de traitement était avalée et le webhook répondait 200, donc Stripe ne
 * relivrait jamais l'événement et l'abonnement restait faux.
 *
 * Règles :
 *   - claim() : un événement déjà traité (« done ») ou écarté (« stale ») n'est pas rejoué ; un événement en cours de traitement par un
 *     autre processus est refusé temporairement (Stripe relivre) ; un événement en échec ou dont le traitement a été interrompu est repris.
 *   - un instantané plus ancien qu'un événement déjà appliqué pour le même objet est écarté (« stale »), et plus rien n'est appliqué
 *     après la suppression d'un abonnement : un identifiant d'abonnement Stripe n'est jamais réutilisé.
 *   - l'événement est marqué « done » seulement après un traitement réussi ; sinon « failed » et la réponse est une erreur, pour que
 *     Stripe relivre.
 */
final class StripeEventLog
{
    public const CLAIMED = 'claimed';
    public const DUPLICATE = 'duplicate';
    public const BUSY = 'busy';
    public const STALE = 'stale';

    /** Un traitement « en cours » depuis plus longtemps est considéré interrompu (processus tué) et peut être repris. */
    private const PROCESSING_TIMEOUT = 120;
    private const RETENTION_DAYS = 60;

    /** Événements qui sont un instantané d'un objet (le plus récent doit gagner). */
    private const SNAPSHOT_TYPES = ['customer.subscription.created', 'customer.subscription.updated', 'customer.subscription.deleted',
        'charge.dispute.created', 'charge.dispute.updated', 'charge.dispute.closed'];

    /** Identifiant de l'objet concerné (abonnement, litige) : sert à comparer les événements entre eux. */
    public static function objectId(string $type, $object): ?string
    {
        $id = is_object($object) ? ($object->id ?? null) : ($object['id'] ?? null);
        if ($type === 'checkout.session.completed') {
            $sub = is_object($object) ? ($object->subscription ?? null) : ($object['subscription'] ?? null);
            return $sub ? (string)$sub : null;
        }
        return $id ? (string)$id : null;
    }

    /** @return self::CLAIMED|self::DUPLICATE|self::BUSY|self::STALE */
    public static function claim(string $eventId, string $type, ?string $objectId, int $createdAtStripe): string
    {
        // Purge des vieux événements (Stripe ne relivre pas au-delà de quelques jours) : au plus une fois sur cinquante.
        if (random_int(1, 50) === 1) {
            Database::execute('DELETE FROM stripe_webhook_events WHERE received_at < (UTC_TIMESTAMP() - INTERVAL ' . self::RETENTION_DAYS . ' DAY)');
        }

        $inserted = Database::execute(
            "INSERT IGNORE INTO stripe_webhook_events (event_id, event_type, object_id, created_at_stripe, status, received_at, updated_at)
             VALUES (?, ?, ?, ?, 'processing', UTC_TIMESTAMP(), UTC_TIMESTAMP())",
            [$eventId, $type, $objectId, $createdAtStripe]
        ) === 1;

        if (!$inserted) {
            $row = Database::fetch('SELECT status, TIMESTAMPDIFF(SECOND, updated_at, UTC_TIMESTAMP()) AS age FROM stripe_webhook_events WHERE event_id = ?', [$eventId]);
            if (!$row) return self::BUSY;   // supprimé entre-temps : Stripe relivrera
            if (in_array($row['status'], ['done', 'stale'], true)) return self::DUPLICATE;
            if ($row['status'] === 'processing' && (int)$row['age'] < self::PROCESSING_TIMEOUT) return self::BUSY;
            // « failed », ou « processing » abandonné : reprise (une seule reprise gagne grâce à la condition sur le statut)
            $took = Database::execute(
                "UPDATE stripe_webhook_events SET status = 'processing', attempts = attempts + 1, updated_at = UTC_TIMESTAMP()
                 WHERE event_id = ? AND (status = 'failed' OR (status = 'processing' AND updated_at < (UTC_TIMESTAMP() - INTERVAL " . self::PROCESSING_TIMEOUT . " SECOND)))",
                [$eventId]
            );
            if ($took !== 1) return self::BUSY;
        }

        if ($objectId !== null && in_array($type, self::SNAPSHOT_TYPES, true) && self::isStale($eventId, $type, $objectId, $createdAtStripe)) {
            Database::execute("UPDATE stripe_webhook_events SET status = 'stale', updated_at = UTC_TIMESTAMP() WHERE event_id = ?", [$eventId]);
            return self::STALE;
        }
        return self::CLAIMED;
    }

    /** Un événement déjà APPLIQUÉ pour le même objet est-il plus récent (ou est-ce une suppression d'abonnement) ? */
    private static function isStale(string $eventId, string $type, string $objectId, int $createdAtStripe): bool
    {
        $newer = Database::fetch(
            "SELECT 1 FROM stripe_webhook_events WHERE object_id = ? AND event_id <> ? AND status = 'done' AND created_at_stripe > ? LIMIT 1",
            [$objectId, $eventId, $createdAtStripe]
        );
        if ($newer) return true;
        // Un abonnement supprimé ne revit jamais : même à la même seconde, rien d'autre n'est appliqué après sa suppression.
        if ($type !== 'customer.subscription.deleted' && str_starts_with($type, 'customer.subscription.')) {
            return (bool)Database::fetch(
                "SELECT 1 FROM stripe_webhook_events WHERE object_id = ? AND event_id <> ? AND status = 'done' AND event_type = 'customer.subscription.deleted' LIMIT 1",
                [$objectId, $eventId]
            );
        }
        return false;
    }

    public static function done(string $eventId): void
    {
        Database::execute("UPDATE stripe_webhook_events SET status = 'done', last_error = NULL, updated_at = UTC_TIMESTAMP() WHERE event_id = ?", [$eventId]);
    }

    public static function failed(string $eventId, string $error): void
    {
        Database::execute("UPDATE stripe_webhook_events SET status = 'failed', last_error = ?, updated_at = UTC_TIMESTAMP() WHERE event_id = ?", [mb_substr($error, 0, 2000), $eventId]);
    }

    /** Événements en échec (état de /admin) : nombre et plus ancien. */
    public static function failedSummary(): array
    {
        try {
            $r = Database::fetch("SELECT COUNT(*) AS n, MIN(received_at) AS oldest FROM stripe_webhook_events WHERE status = 'failed' AND received_at > (UTC_TIMESTAMP() - INTERVAL 7 DAY)");
            return ['count' => (int)($r['n'] ?? 0), 'oldest' => $r['oldest'] ?? null];
        } catch (\Throwable) {
            return ['count' => 0, 'oldest' => null];
        }
    }
}
