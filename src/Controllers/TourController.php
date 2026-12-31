<?php
namespace App\Controllers;

use App\Core\ModuleGuide;
use App\Core\Session;
use App\Models\User;

/** Visites guidées "Comment ça marche" (une globale + une par module) — voir App\Core\ModuleGuide
 *  pour le contenu, et templates/partials/tour_widget.php pour l'affichage. */
class TourController extends BaseController
{
    public function markSeen(array $params): void
    {
        $this->requireAuth(true);
        $this->json(function () {
            $user = Session::user();
            $body = json_decode(file_get_contents('php://input'), true) ?: [];
            $key  = (string)($body['key'] ?? '');
            if ($key === '' || ModuleGuide::get($key) === null) {
                http_response_code(400);
                return ['error' => 'invalid'];
            }
            User::markTourSeen((int)$user['id'], $key);
            // La visite du tableau de bord EST la présentation générale : la fermer ne doit pas en rouvrir une deuxième sur la page
            // suivante (le guide « global » s'ouvrait sinon dès qu'un module avait déjà été vu).
            if ($key === 'dashboard') User::markTourSeen((int)$user['id'], 'global');
            // L'utilisateur de la session est celui lu à la connexion : sans ce rafraîchissement, la visite se rouvrait à chaque
            // page jusqu'à la prochaine connexion (hasSeenTour() lit cette copie).
            $fresh = \App\Core\Database::fetch('SELECT tours_seen FROM users WHERE id = ?', [(int)$user['id']]);
            if ($fresh && isset($_SESSION['user'])) $_SESSION['user']['tours_seen'] = $fresh['tours_seen'];
            return ['success' => true];
        });
    }
}
