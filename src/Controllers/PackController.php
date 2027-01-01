<?php
namespace App\Controllers;

use App\Core\Session;
use App\Core\StripeGateway;
use App\Models\FamilyPack;
use App\Models\FamilySubscription;
use App\Models\Pack;
use App\Models\User;

/**
 * Achat de packs thématiques (modules vendus à l'unité, voir docs/PACKS.md). Réservé à l'administrateur de la famille. Même principe que le stockage additionnel :
 * le pack n'est JAMAIS activé avant la confirmation du paiement par le webhook Stripe (SubscriptionController::syncPackSubscriptionObject).
 */
class PackController extends BaseController
{
    private const BACK = '/settings/offre';

    public function checkout(array $params): void
    {
        $this->requireAuth();
        $user = Session::user();
        $familyId = (int)$user['family_id'];
        if (($user['role'] ?? '') !== 'admin') $this->fail("Seul l'administrateur de la famille peut acheter un pack.");
        if (!FamilySubscription::billingEnabled()) $this->fail("La facturation n'est pas activée.");
        if (FamilySubscription::isPremium($familyId)) $this->fail('Votre offre Premium inclut déjà tous les modules : un pack est inutile.');

        $pack = Pack::findById((int)$params['id']);
        if (!$pack || !Pack::isSellable($pack)) $this->fail("Ce pack n'est pas disponible.");
        if (FamilyPack::hasActive($familyId, (int)$pack['id'])) $this->fail('Votre famille a déjà ce pack.');

        $stripe = StripeGateway::client();
        if (!$stripe) $this->fail("La facturation n'est pas encore configurée.");

        $payer = User::findById((int)$user['id']);
        $customerId = $payer['stripe_customer_id'] ?? null;
        try {
            if (!$customerId) {
                $customer = $stripe->customers->create(['email' => $payer['email'], 'name' => $payer['name'], 'metadata' => ['user_id' => (int)$user['id']]]);
                $customerId = $customer->id;
                User::setStripeCustomerId((int)$user['id'], $customerId);
            }
            $metadata = ['kind' => 'pack', 'family_id' => (string)$familyId, 'pack_id' => (string)(int)$pack['id']];
            $session = $stripe->checkout->sessions->create([
                'mode' => 'subscription',
                'customer' => $customerId,
                'line_items' => [['price' => $pack['stripe_price_id_monthly'], 'quantity' => 1]],
                'subscription_data' => ['metadata' => $metadata],
                'success_url' => \App\Core\Url::absolute(self::BACK . '?pack_success=1'),
                'cancel_url' => \App\Core\Url::absolute(self::BACK . '?pack_canceled=1'),
                'metadata' => $metadata,
            ]);
        } catch (\Throwable $e) {
            error_log('Pack checkout error : ' . $e->getMessage());
            $this->fail('Impossible de contacter Stripe pour le moment.');
        }
        header('Location: ' . $session->url);
        exit;
    }

    /** Portail Stripe : résilier ou gérer un pack (les packs sont facturés au client Stripe de l'administrateur qui les a souscrits). */
    public function portal(array $params): void
    {
        $this->requireAuth();
        $user = Session::user();
        if (($user['role'] ?? '') !== 'admin') $this->fail("Seul l'administrateur de la famille peut gérer les packs.");
        $fresh = User::findById((int)$user['id']);
        $stripe = StripeGateway::client();
        if (!$stripe || empty($fresh['stripe_customer_id'])) $this->fail('Aucun pack à gérer.');
        try {
            $session = $stripe->billingPortal->sessions->create(['customer' => $fresh['stripe_customer_id'], 'return_url' => \App\Core\Url::absolute(self::BACK)]);
        } catch (\Throwable $e) {
            error_log('Pack portal error : ' . $e->getMessage());
            $this->fail('Impossible de contacter Stripe pour le moment.');
        }
        header('Location: ' . $session->url);
        exit;
    }

    private function fail(string $message): never
    {
        Session::flash('error', $message);
        header('Location: ' . BASE_URL . self::BACK);
        exit;
    }
}
