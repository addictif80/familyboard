<?php
namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\Mail;
use App\Core\Session;
use App\Models\AbhdHighlight;
use App\Models\AccountDeletion;
use App\Models\PortalLink;
use App\Models\RoadmapItem;
use App\Models\AppSetting;
use App\Models\EmailContent;
use App\Models\LegalContent;
use App\Core\OfficialAlertFeed;
use App\Models\ImpersonationLog;
use App\Models\NameDay;
use App\Models\Notification;
use App\Models\SmtpSettings;
use App\Models\SupportTicket;
use App\Models\User;
use App\Core\EmailLayout;
use App\Core\Vaultwarden;
use App\Models\VaultwardenSettings;
use App\Core\StripeGateway;
use App\Models\Plan;
use App\Models\FamilySubscription;
use App\Models\StorageProduct;
use App\Models\StorageSettings;


class BillingController extends AdminBaseController
{
    protected string $perm = 'billing';

    public function updateSubscriptionSettings(array $params): void
    {
        $this->requireSuperAdmin();
        AppSetting::set('sub_billing_enabled', !empty($_POST['sub_billing_enabled']) ? '1' : '0');
        AppSetting::set('sub_trial_days', (string)max(0, (int)($_POST['sub_trial_days'] ?? 14)));
        AppSetting::set('sub_trial_requires_card', !empty($_POST['sub_trial_no_card']) ? '0' : '1');
        AppSetting::set('sub_grace_days', (string)max(0, (int)($_POST['sub_grace_days'] ?? 30)));
        AppSetting::set('sub_renewal_grace_days', (string)max(0, (int)($_POST['sub_renewal_grace_days'] ?? 14)));
        AppSetting::set('sub_annual_discount_pct', (string)max(0, min(90, (int)($_POST['sub_annual_discount_pct'] ?? 20))));
        $freeModules = array_values(array_intersect(
            array_map('trim', (array)($_POST['sub_free_modules'] ?? [])),
            array_keys(\App\Models\Family::MODULES)
        ));
        AppSetting::set('sub_free_modules', implode(',', $freeModules));
        $this->redirect('/admin/facturation/reglages?msg=sub_settings_saved');
    }

    public function updateStripeSettings(array $params): void
    {
        $this->requireSuperAdmin('integrations');
        $publishable = trim($_POST['stripe_publishable_key'] ?? '');
        $newSecret = trim($_POST['stripe_secret_key'] ?? '');
        $newWebhookSecret = trim($_POST['stripe_webhook_secret'] ?? '');
        // Comme pour Vaultwarden : champ vide + keep_existing=1 veut dire "panneau non
        // ouvert", pas "effacer la clé".
        if ($newSecret === '' && !empty($_POST['keep_existing_secret'])) {
            $newSecret = AppSetting::get('stripe_secret_key') ?? '';
        }
        if ($newWebhookSecret === '' && !empty($_POST['keep_existing_webhook'])) {
            $newWebhookSecret = AppSetting::get('stripe_webhook_secret') ?? '';
        }
        AppSetting::set('stripe_publishable_key', $publishable);
        AppSetting::set('stripe_secret_key', $newSecret);
        AppSetting::set('stripe_webhook_secret', $newWebhookSecret);
        $this->redirect('/admin/integrations/stripe?msg=stripe_saved');
    }

    /** Rapport mensuel de chiffre d'affaires (déclaration URSSAF) — voir App\Core\UrssafReport
     *  et cron.php::sendUrssafReport(). Chiffre d'affaires de la PLATEFORME (paiements Stripe
     *  encaissés auprès des familles), sans rapport avec le module Budget d'une famille. */
    public function updateUrssafSettings(array $params): void
    {
        $this->requireSuperAdmin();
        AppSetting::set('urssaf_report_enabled', !empty($_POST['urssaf_report_enabled']) ? '1' : '0');
        AppSetting::set('urssaf_report_day', (string)max(1, min(28, (int)($_POST['urssaf_report_day'] ?? 5))));
        $this->redirect('/admin/facturation/rapport-urssaf?msg=urssaf_settings_saved');
    }

    /** Génère et envoie immédiatement le rapport du mois civil précédent — pour vérifier la
     *  configuration sans attendre le jour programmé. Met aussi à jour urssaf_report_last_sent
     *  pour que le cron du jour programmé ne le renvoie pas une seconde fois le même mois. */
    public function sendUrssafReportNow(array $params): void
    {
        $this->requireSuperAdmin();
        $adminEmail = AppSetting::get('admin_email') ?? '';
        if (!$adminEmail) {
            $this->redirect('/admin/facturation/rapport-urssaf?msg=urssaf_no_admin_email');
            return;
        }
        if (!\App\Core\StripeGateway::isConfigured()) {
            $this->redirect('/admin/facturation/rapport-urssaf?msg=urssaf_stripe_not_configured');
            return;
        }
        $prevMonth = new \DateTimeImmutable('first day of last month');
        try {
            $sent = \App\Core\UrssafReport::sendForMonth((int)$prevMonth->format('Y'), (int)$prevMonth->format('n'), $adminEmail);
        } catch (\Throwable $e) {
            error_log('URSSAF manual report error: ' . $e->getMessage());
            $sent = false;
        }
        if ($sent) {
            AppSetting::set('urssaf_report_last_sent', date('Y-m'));
        }
        $this->redirect('/admin/facturation/rapport-urssaf?msg=' . ($sent ? 'urssaf_sent' : 'urssaf_send_failed'));
    }

    public function savePlan(array $params): void
    {
        $this->requireSuperAdmin();
        $id = (int)($_POST['id'] ?? 0);
        $existing = $id ? Plan::getById($id) : null;
        $name = trim($_POST['name'] ?? '') ?: 'Premium';
        $d = [
            'code' => preg_replace('/[^a-z0-9_]/', '', strtolower(trim($_POST['code'] ?? ''))) ?: ('plan_' . time()),
            'name' => $name,
            'member_limit' => ($_POST['member_limit'] ?? '') === '' ? null : max(1, (int)$_POST['member_limit']),
            'price_monthly_cents' => max(0, (int)round(((float)str_replace(',', '.', $_POST['price_monthly'] ?? '0')) * 100)),
            'price_yearly_cents' => max(0, (int)round(((float)str_replace(',', '.', $_POST['price_yearly'] ?? '0')) * 100)),
            'stripe_product_id' => $existing['stripe_product_id'] ?? null,
            'stripe_price_id_monthly' => $existing['stripe_price_id_monthly'] ?? null,
            'stripe_price_id_yearly' => $existing['stripe_price_id_yearly'] ?? null,
            'sort_order' => (int)($_POST['sort_order'] ?? 0),
            'active' => !empty($_POST['active']),
        ];
        // Crée/rafraîchit automatiquement le Produit et les Prix Stripe correspondants — l'admin
        // n'a plus besoin de gérer quoi que ce soit dans le dashboard Stripe. Si Stripe n'est pas
        // configuré ou en cas d'erreur API, le palier est quand même enregistré (sans blocage).
        $msg = 'plan_saved';
        if (StripeGateway::isConfigured()) {
            try {
                $stripe = StripeGateway::syncPlanPrices(
                    $name,
                    $d['price_monthly_cents'],
                    $d['price_yearly_cents'],
                    $d['stripe_product_id'],
                    $d['stripe_price_id_monthly'],
                    $d['stripe_price_id_yearly'],
                    $existing['price_monthly_cents'] ?? null,
                    $existing['price_yearly_cents'] ?? null
                );
                $d['stripe_product_id'] = $stripe['stripe_product_id'];
                $d['stripe_price_id_monthly'] = $stripe['stripe_price_id_monthly'];
                $d['stripe_price_id_yearly'] = $stripe['stripe_price_id_yearly'];
            } catch (\RuntimeException $e) {
                $msg = 'plan_saved_stripe_error';
            }
        }
        if ($id) {
            Plan::update($id, $d);
        } else {
            $id = Plan::create($d);
        }
        $this->redirect('/admin/facturation/plans?msg=' . $msg);
    }

    public function deactivatePlan(array $params): void
    {
        $this->requireSuperAdmin();
        Plan::deactivate((int)$params['id']);
        $this->redirect('/admin/facturation/plans?msg=plan_deactivated');
    }

    /** Geste commercial/support : attribue ou retire un palier à une famille sans passer par
     *  Stripe (aucune carte, aucun prélèvement — utile pour un partenariat, un dédommagement...). */
    public function grantManualSubscription(array $params): void
    {
        $this->requireSuperAdmin();
        $familyId = (int)$params['id'];
        $planId = (int)($_POST['plan_id'] ?? 0);
        $until = trim($_POST['until'] ?? '');
        $plan = Plan::getById($planId);
        if ($plan) {
            FamilySubscription::grantManual($familyId, $planId, $until !== '' ? $until . ' 23:59:59' : null);
        }
        $this->redirect('/admin/clients/fiche-famille?id=' . $familyId . '&msg=account_updated');
    }

    public function revokeManualSubscription(array $params): void
    {
        $this->requireSuperAdmin();
        $familyId = (int)$params['id'];
        FamilySubscription::revokeManual($familyId);
        $this->redirect('/admin/clients/fiche-famille?id=' . $familyId . '&msg=account_updated');
    }

    /** Geste commercial/support : fait repasser une famille en offre gratuite dans une nouvelle
     *  période d'essai (accès premium complet le temps de se décider). */
    public function restartFamilyTrial(array $params): void
    {
        $this->requireSuperAdmin();
        $familyId = (int)$params['id'];
        $days = max(1, (int)($_POST['days'] ?? (int)(AppSetting::get('sub_trial_days') ?? '14')));
        FamilySubscription::restartTrial($familyId, $days);
        $this->redirect('/admin/clients/fiche-famille?id=' . $familyId . '&msg=trial_restarted');
    }

    /** Derniers paiements Stripe d'une famille (geste commercial : remboursement) — Stripe reste
     *  la source de vérité, rien n'est dupliqué en base ici (contrairement aux litiges, qui
     *  arrivent par webhook et doivent survivre même si l'admin ne regarde jamais cet écran). */
    public function familyCharges(array $params): void
    {
        $this->requireSuperAdmin();
        $this->json(function () use ($params) {
            $familyId = (int)$params['id'];
            $client = \App\Core\StripeGateway::client();
            $sub = FamilySubscription::getByFamily($familyId);
            if (!$client || !$sub || empty($sub['stripe_customer_id'])) return ['charges' => []];

            $charges = $client->charges->all(['customer' => $sub['stripe_customer_id'], 'limit' => 10]);
            return ['charges' => array_map(fn($c) => [
                'id' => $c->id,
                'amount' => $c->amount,
                'currency' => strtoupper($c->currency),
                'created' => gmdate('d/m/Y', $c->created),
                'description' => $c->description ?: ($c->invoice ? 'Facture ' . $c->invoice : 'Paiement'),
                'refunded' => $c->refunded,
                'amount_refunded' => $c->amount_refunded,
            ], $charges->data) ?: []];
        });
    }

    /** Remboursement total ou partiel d'un paiement — geste commercial/support, voir
     *  familyCharges() pour la liste des paiements proposés dans l'écran admin. */
    public function refundCharge(array $params): void
    {
        $this->requireSuperAdmin();
        $this->json(function () use ($params) {
            $chargeId = trim((string)($_POST['charge_id'] ?? ''));
            $amountCents = isset($_POST['amount_cents']) && $_POST['amount_cents'] !== '' ? max(1, (int)$_POST['amount_cents']) : null;
            if ($chargeId === '') return ['success' => false, 'error' => 'Paiement invalide.'];

            $client = \App\Core\StripeGateway::client();
            if (!$client) return ['success' => false, 'error' => 'Stripe non configuré.'];

            try {
                $refundParams = ['charge' => $chargeId];
                if ($amountCents) $refundParams['amount'] = $amountCents;
                $client->refunds->create($refundParams);
                return ['success' => true];
            } catch (\Throwable $e) {
                return ['success' => false, 'error' => $e->getMessage()];
            }
        });
    }

    public function updateReferralSettings(array $params): void
    {
        $this->requireSuperAdmin();
        AppSetting::set('referral_enabled', !empty($_POST['referral_enabled']) ? '1' : '0');
        AppSetting::set('referral_reward_days', (string)max(1, (int)($_POST['referral_reward_days'] ?? 30)));
        AppSetting::set('public_signup_banner_enabled', !empty($_POST['public_signup_banner_enabled']) ? '1' : '0');
        $this->redirect('/admin?tab=referrals&msg=referral_settings_saved');
    }

    public function saveStorageProduct(array $params): void
    {
        $this->requireSuperAdmin();
        $id = (int)($_POST['id'] ?? 0);
        $existing = $id ? StorageProduct::findById($id) : null;
        $name = trim($_POST['name'] ?? '') ?: '+100 Go';
        $d = [
            'id' => $id ?: null,
            'code' => preg_replace('/[^a-z0-9_]/', '', strtolower(trim($_POST['code'] ?? ''))) ?: ('storage_' . time()),
            'name' => $name,
            'quota_gb' => max(1, (int)($_POST['quota_gb'] ?? 100)),
            'scope' => in_array($_POST['scope'] ?? '', ['member', 'family'], true) ? $_POST['scope'] : 'member',
            'price_monthly_cents' => max(0, (int)round(((float)str_replace(',', '.', $_POST['price_monthly'] ?? '0')) * 100)),
            'sort_order' => (int)($_POST['sort_order'] ?? 0),
            'active' => !empty($_POST['active']),
        ];
        $id = StorageProduct::save($d);

        $msg = 'storage_product_saved';
        if (StripeGateway::isConfigured()) {
            try {
                $stripe = StripeGateway::syncSingleProduct(
                    $name,
                    $d['price_monthly_cents'],
                    $existing['stripe_product_id'] ?? null,
                    $existing['stripe_price_id_monthly'] ?? null,
                    $existing['price_monthly_cents'] ?? null
                );
                StorageProduct::setStripeIds($id, $stripe['stripe_product_id'], $stripe['stripe_price_id_monthly']);
            } catch (\RuntimeException $e) {
                $msg = 'storage_product_saved_stripe_error';
            }
        }
        $this->redirect('/admin/facturation/paliers-stockage?msg=' . $msg);
    }

    public function deactivateStorageProduct(array $params): void
    {
        $this->requireSuperAdmin();
        $product = StorageProduct::findById((int)$params['id']);
        if ($product) {
            $product['active'] = 0;
            StorageProduct::save($product);
        }
        $this->redirect('/admin/facturation/paliers-stockage?msg=storage_product_deactivated');
    }

    // ── Packs thématiques ────────────────────────────────────────

    public function savePack(array $params): void
    {
        $this->requireSuperAdmin();
        $id = (int)($_POST['id'] ?? 0);
        $existing = $id ? \App\Models\Pack::findById($id) : null;
        $name = trim($_POST['name'] ?? '') ?: 'Pack';
        $d = [
            'id' => $id ?: null,
            'code' => $existing['code'] ?? (preg_replace('/[^a-z0-9_]/', '', strtolower(trim($_POST['code'] ?? ''))) ?: ('pack_' . time())),
            'name' => mb_substr($name, 0, 100),
            'description' => mb_substr(trim($_POST['description'] ?? ''), 0, 255) ?: null,
            'modules' => \App\Models\Pack::sanitizeModules((array)($_POST['modules'] ?? [])),
            'price_monthly_cents' => max(0, (int)round(((float)str_replace(',', '.', $_POST['price_monthly'] ?? '0')) * 100)),
            'sort_order' => (int)($_POST['sort_order'] ?? 0),
            'active' => !empty($_POST['active']),
        ];
        // Un pack vide ou gratuit ne se vend pas : il reste inactif (aucun message d'erreur à l'utilisateur final, l'admin le voit ici).
        if ($d['modules'] === '' || $d['price_monthly_cents'] <= 0) $d['active'] = false;
        $id = \App\Models\Pack::save($d);

        $msg = 'pack_saved';
        if ($d['price_monthly_cents'] > 0 && StripeGateway::isConfigured()) {
            try {
                $stripe = StripeGateway::syncSingleProduct($d['name'], $d['price_monthly_cents'], $existing['stripe_product_id'] ?? null, $existing['stripe_price_id_monthly'] ?? null, $existing['price_monthly_cents'] ?? null);
                \App\Models\Pack::setStripeIds($id, $stripe['stripe_product_id'], $stripe['stripe_price_id_monthly']);
            } catch (\RuntimeException $e) {
                $msg = 'pack_saved_stripe_error';
            }
        }
        $this->redirect('/admin/facturation/packs?msg=' . $msg);
    }

    public function deactivatePack(array $params): void
    {
        $this->requireSuperAdmin();
        if (\App\Models\Pack::findById((int)$params['id'])) \App\Models\Pack::deactivate((int)$params['id']);
        $this->redirect('/admin/facturation/packs?msg=pack_deactivated');
    }
}
