<?php
namespace App\Controllers\Settings;

use App\Core\Database;
use App\Core\Session;
use App\Core\StripeGateway;

/** Factures de l'abonnement (lecture seule, directement depuis Stripe — rien n'est copié en base). */
class BillingController extends SettingsBaseController
{
    public function invoices(array $params): void
    {
        $this->requireAuth();
        $this->json(function () {
            $user = Session::user();
            if ($user['role'] !== 'admin') { http_response_code(403); return ['error' => 'Réservé à l\'administrateur de la famille.']; }
            $sub = Database::fetch('SELECT stripe_customer_id FROM family_subscriptions WHERE family_id = ?', [(int)$user['family_id']]);
            $customer = $sub['stripe_customer_id'] ?? null;
            $client = StripeGateway::client();
            if (!$client || !$customer) return ['invoices' => []];
            $out = [];
            foreach ($client->invoices->all(['customer' => $customer, 'limit' => 12])->data as $inv) {
                $out[] = [
                    'number' => $inv->number ?: $inv->id,
                    'date'   => date('d/m/Y', (int)$inv->created),
                    'amount' => number_format(((int)$inv->amount_paid ?: (int)$inv->total) / 100, 2, ',', ' ') . ' ' . strtoupper((string)$inv->currency),
                    'status' => (string)$inv->status,
                    'url'    => $inv->hosted_invoice_url,
                    'pdf'    => $inv->invoice_pdf,
                ];
            }
            return ['invoices' => $out];
        });
    }
}
