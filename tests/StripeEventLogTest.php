<?php
/**
 * Déduplication et ordre des événements Stripe (App\Core\StripeEventLog) + câblage dans SubscriptionController::webhook().
 * Base requise (comme les autres tests) ; ne crée que des lignes à identifiants aléatoires, supprimées à la fin.
 * Usage : php tests/StripeEventLogTest.php
 */
$root = dirname(__DIR__);
require $root . '/config/config.php';
spl_autoload_register(function (string $class) use ($root) {
    if (str_starts_with($class, 'App\\')) { $f = $root . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php'; if (is_file($f)) require $f; }
});
use App\Core\Database;
use App\Core\StripeEventLog as L;

$fail = 0; $pass = 0;
$check = function (bool $ok, string $msg) use (&$fail, &$pass) { if ($ok) { $pass++; } else { echo "✗ $msg\n"; $fail++; } };

try { Database::getInstance(); Database::fetch('SELECT 1 FROM stripe_webhook_events LIMIT 1'); }
catch (Throwable $e) { echo "(ignoré : base ou table stripe_webhook_events indisponible)\n"; exit(0); }

$r = bin2hex(random_bytes(4));
$sub = "sub_test_$r"; $t0 = 1_800_000_000;
$ev = fn (string $n) => "evt_{$r}_$n";
register_shutdown_function(fn () => Database::execute("DELETE FROM stripe_webhook_events WHERE event_id LIKE ?", ["evt\\_{$r}\\_%"]));
$status = fn (string $id) => Database::fetch('SELECT status FROM stripe_webhook_events WHERE event_id = ?', [$id])['status'] ?? null;

// objectId
$check(L::objectId('customer.subscription.updated', (object)['id' => 'sub_1']) === 'sub_1', 'objectId : abonnement');
$check(L::objectId('checkout.session.completed', (object)['id' => 'cs_1', 'subscription' => 'sub_9']) === 'sub_9', 'objectId : session de paiement → son abonnement');
$check(L::objectId('checkout.session.completed', (object)['id' => 'cs_1', 'subscription' => null]) === null, 'objectId : session sans abonnement → null');

// Premier passage, relivraison
$check(L::claim($ev('a'), 'customer.subscription.updated', $sub, $t0) === L::CLAIMED, 'premier événement : pris');
$check(L::claim($ev('a'), 'customer.subscription.updated', $sub, $t0) === L::BUSY, 'relivré PENDANT son traitement : refus temporaire (Stripe relivrera)');
L::done($ev('a'));
$check($status($ev('a')) === 'done', 'marqué « done » après traitement réussi');
$check(L::claim($ev('a'), 'customer.subscription.updated', $sub, $t0) === L::DUPLICATE, 'relivré après traitement : doublon, pas rejoué');

// Échec : repris à la relivraison
$check(L::claim($ev('f'), 'customer.subscription.updated', $sub, $t0 + 1) === L::CLAIMED, 'événement qui va échouer : pris');
L::failed($ev('f'), 'boom');
$check($status($ev('f')) === 'failed' && L::failedSummary()['count'] >= 1, 'échec noté et compté pour /admin');
$check(L::claim($ev('f'), 'customer.subscription.updated', $sub, $t0 + 1) === L::CLAIMED, 'événement en échec relivré : repris');
$row = Database::fetch('SELECT attempts, status FROM stripe_webhook_events WHERE event_id = ?', [$ev('f')]);
$check((int)$row['attempts'] === 2 && $row['status'] === 'processing', 'reprise : 2 essais, de nouveau « processing »');
L::done($ev('f'));

// Traitement interrompu (processus tué) : repris après le délai
$check(L::claim($ev('k'), 'customer.subscription.updated', $sub, $t0 + 2) === L::CLAIMED, 'événement dont le processus sera tué : pris');
Database::execute("UPDATE stripe_webhook_events SET updated_at = (UTC_TIMESTAMP() - INTERVAL 10 MINUTE) WHERE event_id = ?", [$ev('k')]);
$check(L::claim($ev('k'), 'customer.subscription.updated', $sub, $t0 + 2) === L::CLAIMED, 'traitement abandonné depuis 10 min : repris');
L::done($ev('k'));

// ORDRE : le scénario de l'audit — l'annulation (récente) est appliquée, puis un ancien « active » arrive
$sub2 = "sub_test_{$r}_2";
$check(L::claim($ev('s1'), 'customer.subscription.updated', $sub2, $t0 + 100) === L::CLAIMED, 'ordre : « active » à t+100 pris');
L::done($ev('s1'));
$check(L::claim($ev('s2'), 'customer.subscription.deleted', $sub2, $t0 + 150) === L::CLAIMED, 'ordre : annulation à t+150 prise');
L::done($ev('s2'));
$check(L::claim($ev('s0'), 'customer.subscription.updated', $sub2, $t0 + 50) === L::STALE, 'ordre : ANCIEN « active » (t+50) livré après l\'annulation : écarté');
$check($status($ev('s0')) === 'stale', 'écarté marqué « stale »');
$check(L::claim($ev('s0'), 'customer.subscription.updated', $sub2, $t0 + 50) === L::DUPLICATE, 'l\'événement écarté relivré : doublon, pas de nouvelle évaluation');
$check(L::claim($ev('s3'), 'customer.subscription.updated', $sub2, $t0 + 150) === L::STALE, 'ordre : après une suppression, même à la même seconde, plus rien n\'est appliqué (identifiant jamais réutilisé)');

// Un événement NON appliqué (en échec) ne bloque pas un plus ancien : seuls les « done » comptent
$sub3 = "sub_test_{$r}_3";
L::claim($ev('p1'), 'customer.subscription.updated', $sub3, $t0 + 200); L::failed($ev('p1'), 'boom');
$check(L::claim($ev('p0'), 'customer.subscription.updated', $sub3, $t0 + 100) === L::CLAIMED, 'un événement récent en échec ne fait pas écarter un plus ancien');

// Objets différents : pas d'interférence ; sessions de paiement : jamais écartées (elles relisent l'abonnement courant)
$check(L::claim($ev('o1'), 'customer.subscription.updated', "sub_other_$r", $t0) === L::CLAIMED, 'autre abonnement : indépendant');
L::done($ev('o1'));
$check(L::claim($ev('c1'), 'checkout.session.completed', $sub2, $t0 - 999) === L::CLAIMED, 'checkout.session.completed : jamais écarté (il relit l\'abonnement courant chez Stripe)');
// Événement sans objet (type ignoré) : pris puis dédupliqué
$check(L::claim($ev('x'), 'invoice.paid', null, $t0) === L::CLAIMED, 'type non géré, sans objet : pris');
L::done($ev('x'));
$check(L::claim($ev('x'), 'invoice.paid', null, $t0) === L::DUPLICATE, 'type non géré relivré : doublon');

// Câblage du contrôleur (analyse statique)
$src = (string)file_get_contents($root . '/src/Controllers/SubscriptionController.php');
$check(str_contains($src, 'StripeEventLog::claim(') && str_contains($src, 'StripeEventLog::done(') && str_contains($src, 'StripeEventLog::failed('), 'le webhook utilise claim / done / failed');
$check(preg_match('/catch \(\\\\Throwable \$e\) \{[^}]*http_response_code\(500\)/s', $src) === 1, 'une erreur de traitement répond 500 (Stripe relivre) au lieu de 200');
$check(str_contains($src, 'http_response_code(409)'), 'événement en cours de traitement ailleurs : 409');

echo "Stripe webhook : $pass vérification(s) réussie(s), $fail échec(s)\n";
exit($fail ? 1 : 0);
