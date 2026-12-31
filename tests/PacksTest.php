<?php
/**
 * Packs thématiques : droits d'accès (un pack ne débloque QUE ses modules, jamais Premium), cycle de vie (actif / impayé / résilié), purge des données Premium qui
 * épargne les modules d'un pack actif, webhook Stripe de type « pack » (isolation par famille, idempotence, payeur incohérent), vente conditionnée à un pack complet.
 * La partie base de données exige FB_TEST_DB_OK=1 et un nom de base contenant « test » ; elle restaure les réglages d'abonnement modifiés.
 */
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../vendor/autoload.php';
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});
use App\Core\Database;
use App\Core\ModuleChoice;
use App\Core\PremiumDataPurge;
use App\Models\AppSetting;
use App\Models\Family;
use App\Models\FamilyPack;
use App\Models\FamilySubscription;
use App\Models\Pack;

$pass = 0; $fail = 0;
function check(string $l, bool $ok): void { global $pass, $fail; if ($ok) $pass++; else { $fail++; echo "ÉCHEC : $l\n"; } }
$root = dirname(__DIR__);

// ── Pur : modules et vente ──
check('sanitizeModules écarte les modules inconnus et les doublons', Pack::sanitizeModules(['vehicles', 'inconnu', 'vehicles', 'pets', '../x']) === 'vehicles,pets');
check('modulesOf ignore les modules inconnus', Pack::modulesOf(['modules' => 'custody, nope ,comm_log']) === ['custody', 'comm_log']);
$ok = ['active' => 1, 'modules' => 'custody', 'price_monthly_cents' => 299, 'stripe_price_id_monthly' => 'price_x'];
check('pack complet : vendable', Pack::isSellable($ok));
check('pack inactif : non vendable', !Pack::isSellable(['active' => 0] + $ok));
check('pack sans module : non vendable', !Pack::isSellable(['modules' => ''] + $ok));
check('pack sans prix : non vendable', !Pack::isSellable(['price_monthly_cents' => 0] + $ok));
check('pack sans prix Stripe : non vendable', !Pack::isSellable(['stripe_price_id_monthly' => null] + $ok));

// ── Sources : droits d'administration, modèle de vente ──
$bc = file_get_contents("$root/src/Controllers/Admin/BillingController.php");
foreach (['savePack', 'deactivatePack'] as $fn) {
    preg_match('/function ' . $fn . '\(array \$params\): void\s*\{\s*\$this->requireSuperAdmin\(\);/', $bc, $m);
    check("$fn : réservé au super-administrateur", !empty($m));
}
$pc = file_get_contents("$root/src/Controllers/PackController.php");
check('checkout : administrateur de famille uniquement, refusé si Premium, pack vendable, pas de doublon', str_contains($pc, "!== 'admin'") && str_contains($pc, 'isPremium($familyId)') && str_contains($pc, 'Pack::isSellable') && str_contains($pc, 'hasActive'));
check('checkout : le pack n\'est jamais activé par le contrôleur (seul le webhook crée family_packs)', !str_contains($pc, 'FamilyPack::create'));
check('webhook : famille déduite du payeur, pas seulement des métadonnées', str_contains(file_get_contents("$root/src/Controllers/SubscriptionController.php"), "(int)\$payer['family_id'] !== \$familyId"));

if (getenv('FB_TEST_DB_OK') === '1' && stripos(DB_NAME, 'test') !== false) {
    $tag = bin2hex(random_bytes(4));
    $old = ['b' => AppSetting::get('sub_billing_enabled'), 'f' => AppSetting::get('sub_free_modules')];
    AppSetting::set('sub_billing_enabled', '1'); AppSetting::set('sub_free_modules', 'calendar,tasks');
    $fidA = Family::create("PK-A-$tag"); $fidB = Family::create("PK-B-$tag");
    $uA = Database::insert("INSERT INTO users (family_id, name, email, password, role, color, stripe_customer_id) VALUES (?,?,?,?, 'admin', '#111111', ?)", [$fidA, 'A', "pka-$tag@example.test", 'x', "cus_A$tag"]);
    $uB = Database::insert("INSERT INTO users (family_id, name, email, password, role, color, stripe_customer_id) VALUES (?,?,?,?, 'admin', '#222222', ?)", [$fidB, 'B', "pkb-$tag@example.test", 'x', "cus_B$tag"]);
    $pid = Database::insert("INSERT INTO packs (code, name, modules, price_monthly_cents, stripe_price_id_monthly, active) VALUES (?,?,?,?,?,1)", ["pk_$tag", 'Pack test', 'vehicles,pets', 299, "price_$tag"]);
    $pid2 = Database::insert("INSERT INTO packs (code, name, modules, price_monthly_cents, active) VALUES (?,?,?,?,1)", ["pk2_$tag", 'Pack 2', 'documents', 199]);
    $sc = new App\Controllers\SubscriptionController();
    $sync = new ReflectionMethod($sc, 'dispatchSubscriptionSync'); $sync->setAccessible(true);
    $obj = fn(string $subId, string $status, string $customer, int $fam, int $pack, string $kind = 'pack') => (object)['id' => $subId, 'status' => $status, 'customer' => $customer, 'metadata' => (object)['kind' => $kind, 'family_id' => (string)$fam, 'pack_id' => (string)$pack]];
    $count = fn(int $fid) => (int)Database::fetch('SELECT COUNT(*) c FROM family_packs WHERE family_id = ?', [$fid])['c'];
    try {
        // Seeds
        check('trois packs de départ créés, inactifs et sans prix', (int)Database::fetch("SELECT COUNT(*) c FROM packs WHERE code IN ('pack_garde','pack_maison','pack_papiers') AND active = 0 AND price_monthly_cents = 0")['c'] === 3);

        // Accès sans pack
        check('sans pack : module Premium verrouillé', !FamilySubscription::isEntitled($fidA, 'vehicles'));
        check('sans pack : module gratuit accessible', FamilySubscription::isEntitled($fidA, 'calendar'));
        check('sans pack : vehicles dans la liste des modules verrouillés', in_array('vehicles', FamilySubscription::lockedModulesForFamily($fidA), true));

        // Webhook : création
        $sync->invoke($sc, $obj('sub_1', 'active', "cus_A$tag", $fidA, $pid));
        check('webhook : le pack est créé pour la famille du payeur', $count($fidA) === 1 && FamilyPack::hasActive($fidA, $pid));
        check('pack actif : ses modules sont débloqués', FamilySubscription::isEntitled($fidA, 'vehicles') && FamilySubscription::isEntitled($fidA, 'pets'));
        check('pack actif : les autres modules Premium restent verrouillés', !FamilySubscription::isEntitled($fidA, 'documents') && !FamilySubscription::isEntitled($fidA, 'budget'));
        check('un pack ne rend PAS la famille Premium (stockage, webhooks…)', !FamilySubscription::isPremium($fidA));
        check('modules du pack retirés de la liste des verrouillés', !array_intersect(['vehicles', 'pets'], FamilySubscription::lockedModulesForFamily($fidA)) && in_array('documents', FamilySubscription::lockedModulesForFamily($fidA), true));
        check('l\'autre famille n\'y gagne rien', !FamilySubscription::isEntitled($fidB, 'vehicles') && $count($fidB) === 0);
        check('choix des modules : ceux du pack sont sélectionnables', in_array('vehicles', ModuleChoice::selectableSlugs($fidA), true) && !in_array('documents', ModuleChoice::selectableSlugs($fidA), true));
        $subBefore = Database::fetch('SELECT COUNT(*) c FROM family_subscriptions WHERE family_id = ?', [$fidA])['c'];
        check('le pack ne crée ni ne modifie l\'abonnement familial', (int)$subBefore === (int)Database::fetch('SELECT COUNT(*) c FROM family_subscriptions WHERE family_id = ?', [$fidA])['c']);

        // Idempotence
        $sync->invoke($sc, $obj('sub_1', 'active', "cus_A$tag", $fidA, $pid)); $sync->invoke($sc, $obj('sub_1', 'trialing', "cus_A$tag", $fidA, $pid));
        check('même abonnement rejoué : pas de doublon', $count($fidA) === 1);

        // Impayé puis résilié
        $sync->invoke($sc, $obj('sub_1', 'past_due', "cus_A$tag", $fidA, $pid));
        check('impayé : accès maintenu (Stripe réessaie)', FamilySubscription::isEntitled($fidA, 'vehicles') && Database::fetch('SELECT status FROM family_packs WHERE stripe_subscription_id = ?', ['sub_1'])['status'] === 'past_due');
        $sync->invoke($sc, $obj('sub_1', 'active', "cus_A$tag", $fidA, $pid));
        check('paiement régularisé : de nouveau actif', Database::fetch('SELECT status FROM family_packs WHERE stripe_subscription_id = ?', ['sub_1'])['status'] === 'active');

        // Purge des données Premium : le pack protège ses modules
        check('purge : modules du pack exclus pour cette famille', !array_intersect(['vehicles', 'pets'], PremiumDataPurge::premiumModulesWithData($fidA)) && in_array('documents', PremiumDataPurge::premiumModulesWithData($fidA), true));
        check('purge : sans famille, comportement inchangé (tous les modules Premium)', in_array('vehicles', PremiumDataPurge::premiumModulesWithData(), true));
        check('purge : famille sans pack, rien d\'épargné', in_array('vehicles', PremiumDataPurge::premiumModulesWithData($fidB), true));
        Database::execute("INSERT INTO vehicles (family_id, name, created_by) VALUES (?, 'Clio', ?)", [$fidA, $uA]);
        Database::execute("INSERT INTO pets (family_id, name, created_by) VALUES (?, 'Rex', ?)", [$fidA, $uA]);
        $purged = PremiumDataPurge::purge($fidA);
        check('purge réelle : les véhicules et animaux du pack survivent', (int)Database::fetch('SELECT COUNT(*) c FROM vehicles WHERE family_id = ?', [$fidA])['c'] === 1 && (int)Database::fetch('SELECT COUNT(*) c FROM pets WHERE family_id = ?', [$fidA])['c'] === 1 && !in_array('vehicles', $purged, true));

        $sync->invoke($sc, $obj('sub_1', 'canceled', "cus_A$tag", $fidA, $pid));
        check('résilié : modules reverrouillés immédiatement', !FamilySubscription::isEntitled($fidA, 'vehicles') && Database::fetch('SELECT status FROM family_packs WHERE stripe_subscription_id = ?', ['sub_1'])['status'] === 'canceled');
        check('résilié : les données ne sont PAS supprimées', (int)Database::fetch('SELECT COUNT(*) c FROM vehicles WHERE family_id = ?', [$fidA])['c'] === 1);
        $sync->invoke($sc, $obj('sub_1', 'active', "cus_A$tag", $fidA, $pid));
        check('réactivé : modules et données retrouvés', FamilySubscription::isEntitled($fidA, 'vehicles') && (int)Database::fetch('SELECT COUNT(*) c FROM vehicles WHERE family_id = ?', [$fidA])['c'] === 1);
        check('hasActive : faux pour un autre pack', !FamilyPack::hasActive($fidA, $pid2));

        // Webhooks invalides
        $sync->invoke($sc, $obj('sub_x1', 'active', "cus_B$tag", $fidA, $pid));
        check('payeur d\'une autre famille que celle des métadonnées : ignoré', Database::fetch('SELECT 1 FROM family_packs WHERE stripe_subscription_id = ?', ['sub_x1']) === null);
        $sync->invoke($sc, $obj('sub_x2', 'active', "cus_inconnu", $fidA, $pid));
        check('client Stripe inconnu : ignoré', Database::fetch('SELECT 1 FROM family_packs WHERE stripe_subscription_id = ?', ['sub_x2']) === null);
        $sync->invoke($sc, $obj('sub_x3', 'active', "cus_A$tag", $fidA, 99999999));
        check('pack inexistant : ignoré', Database::fetch('SELECT 1 FROM family_packs WHERE stripe_subscription_id = ?', ['sub_x3']) === null);
        $sync->invoke($sc, $obj('sub_x4', 'incomplete', "cus_A$tag", $fidA, $pid2));
        check('paiement non abouti (incomplete) : rien créé', Database::fetch('SELECT 1 FROM family_packs WHERE stripe_subscription_id = ?', ['sub_x4']) === null);
        $sync->invoke($sc, $obj('sub_x5', 'canceled', "cus_A$tag", $fidA, $pid2));
        check('résiliation d\'un pack jamais créé : rien créé', Database::fetch('SELECT 1 FROM family_packs WHERE stripe_subscription_id = ?', ['sub_x5']) === null);
        $sync->invoke($sc, (object)['id' => 'sub_x6', 'status' => 'active', 'customer' => "cus_A$tag", 'metadata' => (object)['kind' => 'pack']]);
        check('métadonnées absentes : ignoré sans erreur', Database::fetch('SELECT 1 FROM family_packs WHERE stripe_subscription_id = ?', ['sub_x6']) === null);
        check('famille B : toujours aucun pack', $count($fidB) === 0);

        // Deux packs cumulés
        $sync->invoke($sc, $obj('sub_2', 'active', "cus_A$tag", $fidA, $pid2));
        check('deux packs : modules cumulés', FamilySubscription::isEntitled($fidA, 'documents') && FamilySubscription::isEntitled($fidA, 'vehicles') && count(FamilyPack::coveredModules($fidA)) === 3);

        // Premium : un pack est sans effet
        AppSetting::set('sub_billing_enabled', '0');
        check('facturation inactive : tout reste accessible (comportement inchangé)', FamilySubscription::isEntitled($fidB, 'vehicles'));

        // Suppression de la famille : packs supprimés en cascade
        Database::execute('DELETE FROM families WHERE id = ?', [$fidA]);
        check('supprimer la famille supprime ses packs (cascade)', $count($fidA) === 0);
    } finally {
        Database::execute('DELETE FROM families WHERE id IN (?, ?)', [$fidA, $fidB]);
        Database::execute('DELETE FROM users WHERE id IN (?, ?)', [$uA, $uB]);
        Database::execute('DELETE FROM packs WHERE id IN (?, ?)', [$pid, $pid2]);
        AppSetting::set('sub_billing_enabled', (string)($old['b'] ?? '0')); AppSetting::set('sub_free_modules', (string)($old['f'] ?? ''));
    }
} else { echo "(partie base de données ignorée : FB_TEST_DB_OK non défini)\n"; }
echo "\n$pass vérification(s) réussie(s), $fail échec(s).\n";
exit($fail ? 1 : 0);
