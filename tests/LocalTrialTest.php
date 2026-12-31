<?php
/** Essai sans carte (FamilySubscription::startLocalTrial) : un seul essai par famille, atomique, fin par le cron puis choix Premium/Gratuit,
 *  jours restants préservés à la souscription, comportement historique inchangé par défaut. Base de test requise (FB_TEST_DB_OK=1, nom « test »). */
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});
use App\Core\Database;
use App\Models\AppSetting;
use App\Models\FamilySubscription as FS;

if (getenv('FB_TEST_DB_OK') !== '1' || stripos(DB_NAME, 'test') === false) { fwrite(STDERR, "Refus : base « " . DB_NAME . " » non déclarée jetable (FB_TEST_DB_OK=1 et nom contenant « test » requis).\n"); exit(2); }
$pass = 0; $fail = 0;
function check(string $l, bool $ok): void { global $pass, $fail; if ($ok) $pass++; else { $fail++; echo "ÉCHEC : $l\n"; } }
$tag = bin2hex(random_bytes(4));
$f1 = \App\Models\Family::create("TRIAL1-$tag"); $f2 = \App\Models\Family::create("TRIAL2-$tag"); $f3 = \App\Models\Family::create("TRIAL3-$tag");
$oldBilling = AppSetting::get('sub_billing_enabled'); $oldCard = AppSetting::get('sub_trial_requires_card'); $oldGrace = AppSetting::get('sub_grace_days');
try {
    AppSetting::set('sub_billing_enabled', '1'); AppSetting::set('sub_grace_days', '30');
    check('défaut : la carte reste exigée (comportement historique)', (function () use ($oldCard) { Database::execute("DELETE FROM app_settings WHERE `key`='sub_trial_requires_card'"); return FS::trialRequiresCard() === true; })());
    AppSetting::set('sub_trial_requires_card', '0');
    check('réglage « sans carte » lu', FS::trialRequiresCard() === false);

    check('famille neuve : pas premium avant l\'essai', FS::isPremium($f1) === false);
    check('essai accordé', FS::startLocalTrial($f1, 14) === true);
    $sub = FS::getByFamily($f1);
    check('statut « trialing », fin dans ~14 jours, trial_used=1', $sub['status'] === 'trialing' && (int)$sub['trial_used'] === 1
        && abs(strtotime($sub['trial_ends_at']) - (time() + 14 * 86400)) < 120 && $sub['stripe_subscription_id'] === null);
    check('accès Premium pendant l\'essai', FS::isPremium($f1) === true);
    check('un seul essai : deuxième demande refusée', FS::startLocalTrial($f1, 14) === false);
    check('refus qui ne modifie rien', FS::getByFamily($f1)['trial_ends_at'] === $sub['trial_ends_at']);
    check('jours restants : 14', FS::remainingTrialDays($f1) === 14);
    check('hasUsedTrial vrai (Stripe n\'accordera pas un second essai complet)', FS::hasUsedTrial($f1) === true);

    // Refus : durée nulle, famille ayant déjà un abonnement Stripe, essai déjà consommé.
    check('durée 0 refusée', FS::startLocalTrial($f2, 0) === false);
    FS::ensureRow($f2); Database::execute("UPDATE family_subscriptions SET stripe_subscription_id='sub_test', status='active' WHERE family_id=?", [$f2]);
    check('famille déjà abonnée : refusé', FS::startLocalTrial($f2, 14) === false && FS::getByFamily($f2)['status'] === 'active');
    FS::ensureRow($f3); Database::execute("UPDATE family_subscriptions SET trial_used=1 WHERE family_id=?", [$f3]);
    check('essai Stripe déjà consommé : refusé', FS::startLocalTrial($f3, 14) === false && FS::getByFamily($f3)['status'] === 'none');
    check('sans essai local : 0 jour restant', FS::remainingTrialDays($f3) === 0 && FS::remainingTrialDays($f2) === 0);

    // Fin d'essai non converti : le cron le fait sortir de « trialing », puis le choix Premium / Gratuit est proposé.
    check('essai en cours : pas de choix à faire', FS::needsTrialChoice($f1) === false);
    Database::execute("UPDATE family_subscriptions SET trial_ends_at = NOW() - INTERVAL 1 HOUR WHERE family_id=?", [$f1]);
    check('essai terminé : plus de jours restants', FS::remainingTrialDays($f1) === 0);
    FS::expireUnconvertedTrials();
    $sub = FS::getByFamily($f1);
    check('expiré par le cron : annulé, délai de rétention posé, pas « lapsed »', $sub['status'] === 'canceled' && $sub['grace_ends_at'] !== null && (int)$sub['lapsed_from_active'] === 0);
    check('plus d\'accès Premium', FS::isPremium($f1) === false);
    check('la famille doit choisir Premium ou Gratuit', FS::needsTrialChoice($f1) === true);
    FS::confirmFreeTier($f1);
    check('après choix de l\'offre Gratuite : plus de sollicitation', FS::needsTrialChoice($f1) === false);
    check('l\'essai ne peut pas être redemandé', FS::startLocalTrial($f1, 14) === false);

    // Relance de fin d'essai : les essais locaux entrent dans le même pipeline d'e-mails.
    $f4 = \App\Models\Family::create("TRIAL4-$tag"); FS::startLocalTrial($f4, 2);
    $ending = array_column(FS::getTrialEndingSoon(), 'family_id');
    check('relance « essai bientôt terminé » concerne les essais locaux', in_array($f4, array_map('intval', $ending), true));
    Database::execute('DELETE FROM families WHERE id=?', [$f4]);
} finally {
    foreach ([['sub_billing_enabled', $oldBilling], ['sub_trial_requires_card', $oldCard], ['sub_grace_days', $oldGrace]] as [$k, $v]) {
        if ($v === null) Database::execute("DELETE FROM app_settings WHERE `key`=?", [$k]); else AppSetting::set($k, $v);
    }
    Database::execute('DELETE FROM families WHERE id IN (?,?,?)', [$f1, $f2, $f3]);
}
echo "\n$pass vérification(s) réussie(s), $fail échec(s).\n";
exit($fail ? 1 : 0);
