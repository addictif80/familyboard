<?php
namespace App\Controllers;

use App\Core\Session;
use App\Core\StripeEventLog;
use App\Core\StripeGateway;
use App\Models\AppSetting;
use App\Models\Family;
use App\Models\FamilySubscription;
use App\Models\Plan;

class SubscriptionController extends BaseController
{
    /** L'ancienne page dédiée /abonnement redirige désormais vers l'onglet "Abonnement" des
     *  réglages famille (voir templates/settings/pages/offre.php) — conservée comme point d'entrée
     *  stable puisque BaseController::requireModule() y redirige encore en cas de module
     *  premium bloqué, en faisant suivre le paramètre upsell. */
    public function index(array $params): void
    {
        $this->requireAuth();
        // Retour du paiement (essai démarré) : le fondateur choisit maintenant ses modules, avec toute l'offre disponible.
        if (!empty($_GET['success']) && (Session::user()['role'] ?? '') === 'admin') {
            $fam = \App\Models\Family::findById((int)Session::user()['family_id']);
            if ($fam && empty($fam['onboarding_completed_at'])) { header('Location: ' . BASE_URL . '/onboarding/modules'); exit; }
        }
        $upsell = trim($_GET['upsell'] ?? '');
        $qs = [];
        if ($upsell !== '') $qs['upsell'] = $upsell;
        // Fondateur tout juste inscrit (voir AuthController::register()) : affiche un accueil
        // dédié "démarrez votre essai" au lieu du tableau de bord abonnement habituel.
        if (!empty($_GET['new'])) $qs['new'] = '1';
        $target = BASE_URL . '/settings/offre' . ($qs ? '?' . http_build_query($qs) : '');
        header('Location: ' . $target);
        exit;
    }

    /** Parcours "faites votre choix" affiché à la fin d'un essai non converti (voir
     *  FamilySubscription::needsTrialChoice(), redirection depuis DashboardController::index()). */
    public function choice(array $params): void
    {
        $this->requireAuth();
        $user = Session::user();
        $familyId = (int)$user['family_id'];
        if ($user['role'] !== 'admin' || !FamilySubscription::needsTrialChoice($familyId)) {
            header('Location: ' . BASE_URL . '/');
            exit;
        }

        $plans = Plan::getAll(true);
        $plan = $plans[0] ?? null;
        $sub = FamilySubscription::getByFamily($familyId);

        $premiumFamilyGb   = \App\Core\StorageQuota::familyQuotaGb();
        $premiumPersonalGb = \App\Core\StorageQuota::freeQuotaGb();
        $freeFamilyGb      = (int)(AppSetting::get('storage_family_quota_free_gb') ?? '1');
        $freePersonalGb    = (int)(AppSetting::get('storage_personal_quota_free_gb') ?? '0');
        $graceDays         = (int)(AppSetting::get('sub_grace_days') ?? '60');
        $purgeDate          = $sub['grace_ends_at'] ? (new \DateTime($sub['grace_ends_at']))->format('d/m/Y') : null;

        require BASE_PATH . '/templates/subscription/choice.php';
    }

    public function confirmFree(array $params): void
    {
        $this->requireAuth();
        $user = Session::user();
        $familyId = (int)$user['family_id'];
        if ($user['role'] === 'admin') {
            FamilySubscription::confirmFreeTier($familyId);
            header('Location: ' . BASE_URL . '/onboarding/modules?after=free');
            exit;
        }
        header('Location: ' . BASE_URL . '/');
        exit;
    }

    public function checkout(array $params): void
    {
        $this->requireAuth();
        $user = Session::user();
        if ($user['role'] !== 'admin') {
            Session::flash('error', "Seul l'administrateur de la famille peut gérer l'abonnement.");
            header('Location: ' . BASE_URL . '/abonnement');
            exit;
        }

        $stripe = StripeGateway::client();
        if (!$stripe) {
            Session::flash('error', 'La facturation n\'est pas encore configurée.');
            header('Location: ' . BASE_URL . '/abonnement');
            exit;
        }

        $planId   = (int)($_POST['plan_id'] ?? 0);
        $interval = ($_POST['interval'] ?? 'monthly') === 'yearly' ? 'yearly' : 'monthly';
        $plan = Plan::getById($planId);
        if (!$plan || !$plan['active']) {
            Session::flash('error', 'Palier invalide.');
            header('Location: ' . BASE_URL . '/abonnement');
            exit;
        }
        $priceId = $interval === 'yearly' ? $plan['stripe_price_id_yearly'] : $plan['stripe_price_id_monthly'];
        if (!$priceId) {
            Session::flash('error', "Ce palier n'est pas encore relié à Stripe (configuration admin incomplète).");
            header('Location: ' . BASE_URL . '/abonnement');
            exit;
        }

        $familyId = (int)$user['family_id'];
        $family = Family::findById($familyId);
        $sub = FamilySubscription::getByFamily($familyId);
        $customerId = $sub['stripe_customer_id'] ?? null;
        if (!$customerId) {
            $customer = $stripe->customers->create([
                'email' => $user['email'],
                'name'  => $family['name'] ?? $user['name'],
                'metadata' => ['family_id' => $familyId],
            ]);
            $customerId = $customer->id;
            FamilySubscription::setStripeCustomer($familyId, $customerId);
        }

        $subscriptionData = [];
        if (!FamilySubscription::hasUsedTrial($familyId)) {
            $trialDays = (int)(AppSetting::get('sub_trial_days') ?? '14');
            if ($trialDays > 0) $subscriptionData['trial_period_days'] = $trialDays;
        } elseif (($left = FamilySubscription::remainingTrialDays($familyId)) > 0) {
            // Essai local sans carte en cours : on s'abonne sans perdre les jours restants (premier prélèvement à la fin de l'essai).
            $subscriptionData['trial_period_days'] = $left;
        }

        try {
            $session = $stripe->checkout->sessions->create([
                'mode' => 'subscription',
                'customer' => $customerId,
                'line_items' => [['price' => $priceId, 'quantity' => 1]],
                'subscription_data' => $subscriptionData,
                // Codes promo gérés entièrement côté Stripe (Coupons + Codes promotionnels,
                // tableau de bord Stripe) — le client les saisit lui-même sur la page Checkout,
                // aucun stockage ni logique de validation à construire ici.
                'allow_promotion_codes' => true,
                'success_url' => \App\Core\Url::absolute('/abonnement?success=1'),
                'cancel_url' => \App\Core\Url::absolute('/abonnement?canceled=1'),
                'metadata' => ['family_id' => $familyId, 'plan_id' => $planId],
            ]);
        } catch (\Throwable $e) {
            Session::flash('error', "Impossible de contacter Stripe pour le moment.");
            header('Location: ' . BASE_URL . '/abonnement');
            exit;
        }

        header('Location: ' . $session->url);
        exit;
    }

    public function portal(array $params): void
    {
        $this->requireAuth();
        $user = Session::user();
        if ($user['role'] !== 'admin') {
            Session::flash('error', "Seul l'administrateur de la famille peut gérer l'abonnement.");
            header('Location: ' . BASE_URL . '/abonnement');
            exit;
        }

        $stripe = StripeGateway::client();
        $sub = FamilySubscription::getByFamily((int)$user['family_id']);
        if (!$stripe || !$sub || !$sub['stripe_customer_id']) {
            Session::flash('error', 'Aucun abonnement Stripe actif.');
            header('Location: ' . BASE_URL . '/abonnement');
            exit;
        }

        try {
            $portalSession = $stripe->billingPortal->sessions->create([
                'customer' => $sub['stripe_customer_id'],
                'return_url' => \App\Core\Url::absolute('/abonnement'),
            ]);
        } catch (\Throwable $e) {
            Session::flash('error', "Impossible de contacter Stripe pour le moment.");
            header('Location: ' . BASE_URL . '/abonnement');
            exit;
        }

        header('Location: ' . $portalSession->url);
        exit;
    }

    // ── Webhook Stripe (public, signature vérifiée) ─────────────────

    public function webhook(array $params): void
    {
        $payload = @file_get_contents('php://input') ?: '';
        $sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';
        $secret = StripeGateway::webhookSecret();

        if (!$secret) { http_response_code(503); exit; }

        try {
            $event = \Stripe\Webhook::constructEvent($payload, $sigHeader, $secret);
        } catch (\Throwable $e) {
            http_response_code(400);
            exit;
        }

        $obj = $event->data->object;
        $type = (string)$event->type;
        $eventId = (string)($event->id ?? '');
        $log = $eventId !== '' ? StripeEventLog::claim($eventId, $type, StripeEventLog::objectId($type, $obj), (int)($event->created ?? 0)) : StripeEventLog::CLAIMED;
        if ($log === StripeEventLog::BUSY) {
            http_response_code(409);          // traité en ce moment par une autre requête : Stripe relivrera
            echo 'busy';
            return;
        }
        if ($log === StripeEventLog::DUPLICATE || $log === StripeEventLog::STALE) {
            http_response_code(200);          // déjà traité, ou périmé : rien à faire, et surtout ne pas relivrer
            echo $log;
            return;
        }

        try {
            switch ($type) {
                case 'checkout.session.completed':
                    if (!empty($obj->subscription)) {
                        $stripe = StripeGateway::client();
                        if ($stripe) $this->dispatchSubscriptionSync($stripe->subscriptions->retrieve($obj->subscription));
                    }
                    break;
                case 'customer.subscription.created':
                case 'customer.subscription.updated':
                case 'customer.subscription.deleted':
                    $this->dispatchSubscriptionSync($obj);
                    break;
                case 'charge.dispute.created':
                case 'charge.dispute.updated':
                case 'charge.dispute.closed':
                    $this->syncDispute($obj);
                    break;
                default:
                    break;
            }
        } catch (\Throwable $e) {
            // Avant : l'erreur était avalée et la réponse restait 200, donc Stripe ne relivrait jamais l'événement et l'abonnement
            // restait faux. Maintenant : événement marqué en échec et réponse 500, Stripe relivre (avec délais croissants, jusqu'à 3 jours).
            error_log('Stripe webhook handling error (' . $type . ' ' . $eventId . ') : ' . $e->getMessage());
            if ($eventId !== '') StripeEventLog::failed($eventId, $e->getMessage());
            http_response_code(500);
            echo 'error';
            return;
        }
        if ($eventId !== '') StripeEventLog::done($eventId);

        http_response_code(200);
        echo 'ok';
    }

    /** Un seul webhook Stripe pour tous les domaines de facturation de cette appli (abonnement
     *  familial de base, stockage perso, stockage familial) — distingués par metadata.kind sur
     *  l'abonnement Stripe lui-même (jamais sur la seule Session, absente des événements
     *  customer.subscription.*). Son absence correspond au comportement historique
     *  (abonnement familial), inchangé : ce flux ne définit jamais metadata.kind. */
    private function dispatchSubscriptionSync($stripeSub): void
    {
        $kind = $stripeSub->metadata->kind ?? null;
        match ($kind) {
            'storage_member' => $this->syncMemberStorageSubscriptionObject($stripeSub),
            'storage_family' => $this->syncFamilyStorageSubscriptionObject($stripeSub),
            'pack' => $this->syncPackSubscriptionObject($stripeSub),
            default => $this->syncSubscriptionObject($stripeSub),
        };
    }

    private const STORAGE_STATUS_MAP = [
        'trialing' => 'active',
        'active'   => 'active',
        'past_due' => 'past_due',
        'unpaid'   => 'past_due',
        'canceled' => 'canceled',
        'incomplete_expired' => 'canceled',
        // 'incomplete' (pas encore payé) : volontairement absent — rien à synchroniser tant
        // que le premier paiement n'a pas abouti.
    ];

    private function syncMemberStorageSubscriptionObject($stripeSub): void
    {
        $meta = $stripeSub->metadata;
        $beneficiaryId = (int)($meta->beneficiary_id ?? 0);
        $productId = (int)($meta->storage_product_id ?? 0);
        $requestId = (int)($meta->request_id ?? 0);
        $status = self::STORAGE_STATUS_MAP[$stripeSub->status] ?? null;
        if (!$beneficiaryId || !$productId || !$status) return;

        $payer = \App\Models\User::findByStripeCustomerId($stripeSub->customer);
        if (!$payer) return;

        $existing = \App\Models\MemberStorageSubscription::findByStripeSubscriptionId($stripeSub->id);
        if ($existing) {
            $status === 'canceled'
                ? \App\Models\MemberStorageSubscription::cancel((int)$existing['id'])
                : \App\Models\MemberStorageSubscription::updateStatus((int)$existing['id'], $status);
        } elseif ($status !== 'canceled') {
            $id = \App\Models\MemberStorageSubscription::create($beneficiaryId, (int)$payer['id'], $productId, $stripeSub->id);
            if ($status !== 'active') \App\Models\MemberStorageSubscription::updateStatus($id, $status);
        }

        if ($requestId) {
            \App\Models\StorageRequest::markApproved($requestId, (int)$payer['id'], (int)$payer['id']);
        }
    }

    private function syncFamilyStorageSubscriptionObject($stripeSub): void
    {
        $meta = $stripeSub->metadata;
        $familyId = (int)($meta->family_id ?? 0);
        $productId = (int)($meta->storage_product_id ?? 0);
        $status = self::STORAGE_STATUS_MAP[$stripeSub->status] ?? null;
        if (!$familyId || !$productId || !$status) return;

        $payer = \App\Models\User::findByStripeCustomerId($stripeSub->customer);
        if (!$payer) return;

        $existing = \App\Models\FamilyStorageSubscription::findByStripeSubscriptionId($stripeSub->id);
        if ($existing) {
            $status === 'canceled'
                ? \App\Models\FamilyStorageSubscription::cancel((int)$existing['id'])
                : \App\Models\FamilyStorageSubscription::updateStatus((int)$existing['id'], $status);
        } elseif ($status !== 'canceled') {
            $id = \App\Models\FamilyStorageSubscription::create($familyId, (int)$payer['id'], $productId, $stripeSub->id);
            if ($status !== 'active') \App\Models\FamilyStorageSubscription::updateStatus($id, $status);
        }
    }

    /** Pack thématique (metadata.kind = 'pack', family_id, pack_id) : donne accès aux modules du pack, jamais au reste de Premium.
     *  Le payeur doit être un membre de la famille indiquée dans les métadonnées (défense en profondeur : les métadonnées sont posées par notre propre Checkout). */
    private function syncPackSubscriptionObject($stripeSub): void
    {
        $meta = $stripeSub->metadata;
        $familyId = (int)($meta->family_id ?? 0);
        $packId = (int)($meta->pack_id ?? 0);
        $status = self::STORAGE_STATUS_MAP[$stripeSub->status] ?? null;
        if (!$familyId || !$packId || !$status) return;
        if ($status === 'grace') $status = 'past_due';

        $payer = \App\Models\User::findByStripeCustomerId($stripeSub->customer);
        if (!$payer || (int)$payer['family_id'] !== $familyId || !\App\Models\Pack::findById($packId)) {
            error_log('Stripe pack webhook ignoré : payeur, famille ou pack incohérent (subscription ' . $stripeSub->id . ')');
            return;
        }

        $existing = \App\Models\FamilyPack::findByStripeSubscriptionId($stripeSub->id);
        if ($existing) {
            $status === 'canceled' ? \App\Models\FamilyPack::cancel((int)$existing['id']) : \App\Models\FamilyPack::updateStatus((int)$existing['id'], $status);
        } elseif ($status !== 'canceled') {
            $id = \App\Models\FamilyPack::create($familyId, (int)$payer['id'], $packId, $stripeSub->id);
            if ($status !== 'active') \App\Models\FamilyPack::updateStatus($id, $status);
        }
    }

    /** Litige commercial Stripe (chargeback) — suivi/visibilité uniquement, répondre avec des
     *  preuves se fait toujours depuis le tableau de bord Stripe. Alerte l'admin système par
     *  email dès la création, pour ne jamais découvrir un litige après l'échéance de réponse. */
    private function syncDispute($dispute): void
    {
        $familyId = null;
        $client = StripeGateway::client();
        if ($client) {
            try {
                $charge = $client->charges->retrieve($dispute->charge);
                if (!empty($charge->customer)) {
                    $sub = \App\Models\FamilySubscription::getByStripeCustomerId($charge->customer);
                    $familyId = $sub ? (int)$sub['family_id'] : null;
                }
            } catch (\Throwable $e) {
                error_log('Dispute charge lookup error: ' . $e->getMessage());
            }
        }

        $isNew = !\App\Core\Database::fetch('SELECT 1 FROM commercial_disputes WHERE stripe_dispute_id=?', [$dispute->id]);

        \App\Models\CommercialDispute::upsertFromStripe(
            $familyId,
            $dispute->id,
            $dispute->charge,
            (int)$dispute->amount,
            $dispute->currency ?? 'eur',
            $dispute->reason ?? null,
            $dispute->status,
            !empty($dispute->evidence_details->due_by) ? gmdate('Y-m-d H:i:s', $dispute->evidence_details->due_by) : null
        );

        if ($isNew) {
            $adminEmail = AppSetting::get('admin_email') ?? '';
            if ($adminEmail) {
                $amount = number_format($dispute->amount / 100, 2, ',', ' ') . ' ' . strtoupper($dispute->currency ?? 'EUR');
                $familyLabel = $familyId ? (\App\Models\Family::findById($familyId)['name'] ?? "famille #$familyId") : 'famille inconnue';
                $html = '<p>Un litige commercial (chargeback) vient d\'être ouvert sur Stripe.</p>'
                    . '<p>Famille : <strong>' . htmlspecialchars($familyLabel) . '</strong><br>'
                    . 'Montant : <strong>' . htmlspecialchars($amount) . '</strong><br>'
                    . 'Motif : ' . htmlspecialchars($dispute->reason ?? 'non précisé') . '</p>'
                    . '<p>⚠️ Répondez avec vos preuves directement depuis le tableau de bord Stripe'
                    . (!empty($dispute->evidence_details->due_by) ? ', avant le ' . gmdate('d/m/Y', $dispute->evidence_details->due_by) : '') . '.</p>';
                \App\Core\Mail::send(0, $adminEmail, 'Administrateur', '⚠️ Nouveau litige commercial Stripe', $html, 'commercial_dispute');
            }
        }
    }

    private function syncSubscriptionObject($stripeSub): void
    {
        $statusMap = [
            'trialing' => 'trialing',
            'active'   => 'active',
            'past_due' => 'past_due',
            'unpaid'   => 'past_due',
            'canceled' => 'canceled',
            'incomplete_expired' => 'canceled',
            'incomplete' => 'none',
        ];
        $status = $statusMap[$stripeSub->status] ?? 'none';

        $priceId = $stripeSub->items->data[0]->price->id ?? null;
        $plan = $priceId ? Plan::getByStripePriceId($priceId) : null;
        $interval = null;
        if ($plan) {
            $interval = $priceId === $plan['stripe_price_id_yearly'] ? 'yearly' : 'monthly';
        }

        $trialEnd = $stripeSub->trial_end ? gmdate('Y-m-d H:i:s', $stripeSub->trial_end) : null;
        $periodEnd = $stripeSub->current_period_end ? gmdate('Y-m-d H:i:s', $stripeSub->current_period_end) : null;

        FamilySubscription::syncFromStripe(
            $stripeSub->customer,
            $stripeSub->id,
            $status,
            $plan['id'] ?? null,
            $interval,
            $trialEnd,
            $periodEnd
        );

        // L'essai ne doit JAMAIS se convertir automatiquement en abonnement payant à sa fin — la
        // carte est enregistrée pour simplifier un abonnement ultérieur, pas pour être débitée
        // sans action explicite du client. Dès qu'un essai en cours n'a pas encore d'annulation
        // programmée, on en programme une pile à la date de fin d'essai : Stripe annule alors la
        // souscription au lieu de la faire passer "active" et de débiter la carte. Le client qui
        // veut basculer en Premium le fait via une nouvelle souscription explicite (checkout()),
        // normale et reconduite automatiquement jusqu'à résiliation, comme pour tout abonnement
        // payant classique. Idempotent (cancel_at déjà posé → rien à refaire, évite un appel API
        // à chaque relecture du même webhook par Stripe).
        if ($stripeSub->status === 'trialing' && $stripeSub->trial_end && !$stripeSub->cancel_at) {
            $client = StripeGateway::client();
            if ($client) {
                try {
                    $client->subscriptions->update($stripeSub->id, ['cancel_at' => $stripeSub->trial_end]);
                } catch (\Throwable $e) {
                    error_log('Stripe cancel_at scheduling error: ' . $e->getMessage());
                }
            }
        }
    }
}
