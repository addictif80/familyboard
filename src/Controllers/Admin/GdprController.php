<?php
namespace App\Controllers\Admin;

use App\Core\AdminAudit;
use App\Core\AdminAuth;
use App\Core\Database;

/**
 * Registre des demandes RGPD (accès, effacement, rectification) : date de réception, échéance légale
 * (un mois), traitement. Permission « gdpr ». L'export de données lui-même est dans
 * ClientsController::exportFamilyData(), l'effacement d'un compte dans ClientsController::deleteUserAccount().
 */
class GdprController extends AdminBaseController
{
    protected string $perm = 'gdpr';

    public function create(array $params): void
    {
        $this->requireSuperAdmin();
        $type = $_POST['type'] ?? 'access';
        if (!in_array($type, ['access', 'erasure', 'rectification', 'other'], true)) $type = 'other';
        $requester = trim($_POST['requester'] ?? '');
        $received = trim($_POST['received_at'] ?? '');
        if ($requester === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $received)) { $this->redirect('/admin/clients/demandes-rgpd?error=gdpr_invalid'); return; }
        $familyId = (int)($_POST['family_id'] ?? 0) ?: null;
        $family = $familyId ? Database::fetch('SELECT name FROM families WHERE id = ?', [$familyId]) : null;

        $id = Database::insert(
            'INSERT INTO gdpr_requests (family_id, family_name, type, requester, notes, received_at, due_at, created_by) VALUES (?,?,?,?,?,?,DATE_ADD(?, INTERVAL 1 MONTH),?)',
            [$family ? $familyId : null, $family['name'] ?? '', $type, mb_substr($requester, 0, 190), trim($_POST['notes'] ?? '') ?: null, $received, $received, AdminAuth::username()]
        );
        AdminAudit::record('gdpr.created', "Demande RGPD enregistrée ($type)", 'gdpr_request', (string)$id, ['family_id' => $familyId]);
        $this->redirect('/admin/clients/demandes-rgpd?msg=gdpr_created');
    }

    public function handled(array $params): void
    {
        $this->requireSuperAdmin();
        $id = (int)($params['id'] ?? 0);
        $n = Database::execute('UPDATE gdpr_requests SET handled_at = UTC_TIMESTAMP(), handled_by = ? WHERE id = ? AND handled_at IS NULL', [AdminAuth::username(), $id]);
        if ($n) AdminAudit::record('gdpr.handled', 'Demande RGPD marquée traitée', 'gdpr_request', (string)$id);
        $this->redirect('/admin/clients/demandes-rgpd?msg=gdpr_handled');
    }
}
