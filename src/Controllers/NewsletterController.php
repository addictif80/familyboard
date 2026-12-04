<?php
namespace App\Controllers;

use App\Core\Session;
use App\Models\Newsletter;

/**
 * Inscription/désinscription newsletter grand public — pas d'authentification requise (comme
 * AuthController::register/login), donc vérification CSRF manuelle plutôt que via
 * BaseController::requireAuth().
 */
class NewsletterController
{
    public function subscribe(array $params): void
    {
        if (!\App\Core\Csrf::verify()) {
            header('Location: ' . BASE_URL . '/#newsletter-signup?newsletter=error');
            exit;
        }
        $email = trim($_POST['email'] ?? '');
        $name = trim($_POST['name'] ?? '');
        if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            header('Location: ' . BASE_URL . '/#newsletter-signup?newsletter=invalid');
            exit;
        }
        Newsletter::subscribePublic($email, $name ?: null);
        header('Location: ' . BASE_URL . '/#newsletter-signup?newsletter=ok');
        exit;
    }

    public function unsubscribe(array $params): void
    {
        $token = trim($_GET['token'] ?? '');
        $ok = $token !== '' && Newsletter::unsubscribeByToken($token);
        require BASE_PATH . '/templates/newsletter/unsubscribed.php';
    }
}
