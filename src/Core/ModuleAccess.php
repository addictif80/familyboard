<?php
namespace App\Core;

use App\Models\Family;
use App\Models\FamilySubscription;

/**
 * Règle d'accès à un module pour un utilisateur connecté : module désactivé par la famille, module réservé aux adultes
 * (rôle « ado », voir Family::ADO_RESTRICTED_MODULES), ou module hors de l'offre de la famille (FamilySubscription::isEntitled).
 *
 * Une seule définition, utilisée par BaseController::requireModule() (pages) ET par ModuleGate (toutes les routes d'un module,
 * y compris l'API JSON). Avant ModuleGate, seule la page principale de chaque module appelait requireModule() : une famille en
 * offre gratuite, un module désactivé ou un compte ado atteignaient les modules Premium en appelant directement leur API
 * (constaté : /api/budget/data, création de catégories, documents, position, journal parental…).
 */
final class ModuleAccess
{
    public const DISABLED = 'disabled';
    public const ADO = 'ado';
    public const LOCKED = 'locked';
    public const UNAVAILABLE = 'unavailable';

    /**
     * Décision pure (sans accès base) : null = accès autorisé, sinon la raison du refus.
     * $entitled = null signifie « abonnement illisible » : on refuse (fermé) plutôt que d'ouvrir l'accès.
     * @param list<string> $disabledModules
     */
    public static function evaluate(string $slug, array $disabledModules, string $role, ?bool $entitled): ?string
    {
        if (in_array($slug, $disabledModules, true)) return self::DISABLED;
        if ($role === 'ado' && in_array($slug, Family::ADO_RESTRICTED_MODULES, true)) return self::ADO;
        if ($entitled === null) return self::UNAVAILABLE;
        return $entitled ? null : self::LOCKED;
    }

    /** null si l'utilisateur peut utiliser ce module, sinon la raison du refus (constantes ci-dessus). */
    public static function check(string $slug, array $user): ?string
    {
        $familyId = (int)($user['family_id'] ?? 0);
        try {
            $family = Family::findById($familyId);
            $disabled = Family::getDisabledModules($family ?? []);
        } catch (\Throwable $e) {
            error_log('[ModuleAccess] lecture de la famille impossible : ' . $e->getMessage());
            return self::UNAVAILABLE;
        }
        try {
            $entitled = FamilySubscription::isEntitled($familyId, $slug);
        } catch (\Throwable $e) {
            error_log('[ModuleAccess] lecture de l\'abonnement impossible : ' . $e->getMessage());
            $entitled = null;
        }
        return self::evaluate($slug, $disabled, (string)($user['role'] ?? ''), $entitled);
    }

    public static function isAjax(): bool
    {
        return !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'
            || !empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json');
    }

    /** Réponse de refus : JSON (403 / 402 / 503) pour l'API, redirection avec message pour une page. Ne retourne jamais. */
    public static function deny(string $reason, string $slug, ?bool $ajax = null): never
    {
        $ajax ??= self::isAjax();
        [$status, $json, $flash, $to] = match ($reason) {
            self::DISABLED => [403, ['error' => 'Module désactivé.'], 'Ce module est désactivé par votre administrateur familial.', '/'],
            self::ADO => [403, ['error' => 'Module non accessible avec ce type de compte.'], 'Ce module n\'est pas accessible avec ce type de compte.', '/'],
            self::LOCKED => [402, ['error' => 'Ce module fait partie de l\'offre Premium.', 'upsell' => true], null, '/abonnement?upsell=' . urlencode($slug)],
            default => [503, ['error' => 'Service momentanément indisponible. Réessayez dans un instant.'], 'Service momentanément indisponible. Réessayez dans un instant.', '/'],
        };
        if ($ajax) {
            http_response_code($status);
            header('Content-Type: application/json');
            echo json_encode($json);
            exit;
        }
        if ($flash !== null) Session::flash('error', $flash);
        header('Location: ' . BASE_URL . $to);
        exit;
    }
}
