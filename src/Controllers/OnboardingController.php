<?php
namespace App\Controllers;

use App\Core\Csrf;
use App\Core\Database;
use App\Core\ModuleChoice;
use App\Core\Session;
use App\Models\Family;
use App\Models\FamilyChild;
use App\Models\FamilySubscription;
use App\Models\User;

/** Configurateur affiché après l'inscription d'une nouvelle famille (fondateur uniquement,
 *  jamais pour un membre qui rejoint une famille existante via code/invitation — voir
 *  AuthController::register()) : enfants, invitation des membres, scolarité, activité pro,
 *  budget. N'orchestre aucune logique propre — chaque étape appelle les endpoints déjà
 *  existants de chaque module (App\Models\FamilyChild, Invitation, SchoolStudent,
 *  EmploymentProfile, Budget), pour rester cohérent avec ce qu'on peut faire depuis les
 *  modules eux-mêmes. Entièrement passable à tout moment (voir complete()), et peut être
 *  relancé depuis les réglages (onglet Famille).
 */
class OnboardingController extends BaseController
{
    public function index(array $params): void
    {
        $this->requireAdmin();
        $user = Session::user();
        $familyId = (int)$user['family_id'];

        $family = Family::findById($familyId);
        $familyChildren = FamilyChild::getByFamily($familyId);
        $members = User::getByFamily($familyId);

        // Une étape n'est proposée que si le module est inclus dans l'offre ET resté actif après le choix des modules.
        $disabledModules = Family::getDisabledModules($family ?? []);
        $schoolEntitled = FamilySubscription::isEntitled($familyId, 'school');
        $employmentEntitled = FamilySubscription::isEntitled($familyId, 'employment');
        $budgetEntitled = FamilySubscription::isEntitled($familyId, 'budget');
        $schoolOn = $schoolEntitled && !in_array('school', $disabledModules, true);
        $employmentOn = $employmentEntitled && !in_array('employment', $disabledModules, true);
        $budgetOn = $budgetEntitled && !in_array('budget', $disabledModules, true);

        require BASE_PATH . '/templates/onboarding/index.php';
    }

    public function complete(array $params): void
    {
        $this->requireAdmin();
        $this->json(function () {
            $user = Session::user();
            Database::execute('UPDATE families SET onboarding_completed_at = NOW() WHERE id = ?', [(int)$user['family_id']]);
            return ['success' => true];
        });
    }

    /** Choix des modules à activer : cartes groupées par famille de menu, avec une description courte et des sélections types. */
    public function modules(array $params): void
    {
        $this->requireAdmin();
        $user = Session::user();
        $familyId = (int)$user['family_id'];
        $family = Family::findById($familyId) ?? [];
        $catalog = ModuleChoice::catalog($familyId, Family::getDisabledModules($family));
        $billing = FamilySubscription::billingEnabled();
        $isPremium = FamilySubscription::isPremium($familyId);
        // Arrivée après le choix de l'offre gratuite (fin d'essai) : les modules hors offre sont désormais verrouillés.
        $afterFree = ($_GET['after'] ?? '') === 'free';
        $next = BASE_URL . '/onboarding';
        require BASE_PATH . '/templates/onboarding/modules.php';
    }

    public function saveModules(array $params): void
    {
        $this->requireAdmin();
        if (!Csrf::verify()) {
            Session::flash('error', 'Session expirée, veuillez recommencer.');
            header('Location: ' . BASE_URL . '/onboarding/modules');
            exit;
        }
        $user = Session::user();
        $familyId = (int)$user['family_id'];
        $selected = $_POST['modules'] ?? [];
        // Le serveur recalcule la liste autorisée : ce qui n'est pas dans l'offre de la famille est ignoré (ModuleChoice).
        $r = ModuleChoice::apply($familyId, is_array($selected) ? $selected : []);
        Session::flash('success', $r['enabled'] . ' module(s) activé(s).');
        $to = (($_POST['go'] ?? '') === 'settings') ? '/settings/modules' : '/onboarding';
        header('Location: ' . BASE_URL . $to);
        exit;
    }
}
