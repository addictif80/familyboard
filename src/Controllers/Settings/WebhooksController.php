<?php
namespace App\Controllers\Settings;

use App\Core\Csrf;
use App\Core\Session;
use App\Core\ValidationException;
use App\Core\Webhooks;
use App\Models\FamilySubscription;

/**
 * Webhooks sortants de la famille (réservé à l'administrateur de famille, fonction Premium). Voir App\Core\Webhooks et docs/WEBHOOKS.md.
 * Chaque action vérifie que le point d'accès appartient à la famille de l'administrateur connecté.
 */
class WebhooksController extends SettingsBaseController
{
    private function back(): never
    {
        header('Location: ' . BASE_URL . '/settings/integrations');
        exit;
    }

    private function requirePremium(int $familyId): void
    {
        if (!FamilySubscription::isPremium($familyId)) {
            Session::flash('error', 'Les webhooks font partie de l\'offre Premium.');
            $this->back();
        }
    }

    private function owned(array $params, int $familyId): array
    {
        $ep = Webhooks::findForFamily((int)($params['id'] ?? 0), $familyId);
        if (!$ep) {
            Session::flash('error', 'Point d\'accès introuvable.');
            $this->back();
        }
        return $ep;
    }

    public function create(array $params): void
    {
        $this->requireAdmin();
        $user = Session::user();
        $fid = (int)$user['family_id'];
        $this->requirePremium($fid);
        try {
            [$id, $secret] = Webhooks::create($fid, (int)$user['id'], (string)($_POST['label'] ?? ''), (string)($_POST['url'] ?? ''), array_map('strval', (array)($_POST['events'] ?? [])));
            Session::flash('webhook_secret', $id . ':' . $secret);
            Session::flash('success', 'Point d\'accès créé. Copiez le secret maintenant : il ne sera plus affiché.');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }
        $this->back();
    }

    public function toggle(array $params): void
    {
        $this->requireAdmin();
        $user = Session::user();
        $fid = (int)$user['family_id'];
        $ep = $this->owned($params, $fid);
        if (!(int)$ep['is_active']) $this->requirePremium($fid);
        Webhooks::setActive((int)$ep['id'], $fid, !(int)$ep['is_active']);
        Session::flash('success', (int)$ep['is_active'] ? 'Point d\'accès mis en pause.' : 'Point d\'accès réactivé.');
        $this->back();
    }

    public function regenerate(array $params): void
    {
        $this->requireAdmin();
        $fid = (int)Session::user()['family_id'];
        $ep = $this->owned($params, $fid);
        $secret = Webhooks::regenerateSecret((int)$ep['id'], $fid);
        Session::flash('webhook_secret', $ep['id'] . ':' . $secret);
        Session::flash('success', 'Nouveau secret généré : l\'ancien ne fonctionne plus. Copiez-le maintenant.');
        $this->back();
    }

    public function test(array $params): void
    {
        $this->requireAdmin();
        $fid = (int)Session::user()['family_id'];
        $this->requirePremium($fid);
        $ep = $this->owned($params, $fid);
        Webhooks::enqueue((int)$ep['id'], $fid, 'ping', ['message' => 'Test FamilyBoard']);
        Session::flash('success', 'Envoi de test mis en file : il part dans la minute qui suit (voir le journal).');
        $this->back();
    }

    public function delete(array $params): void
    {
        $this->requireAdmin();
        $fid = (int)Session::user()['family_id'];
        $ep = $this->owned($params, $fid);
        Webhooks::delete((int)$ep['id'], $fid);
        Session::flash('success', 'Point d\'accès supprimé.');
        $this->back();
    }
}
