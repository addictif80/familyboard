<?php
namespace App\Core;

/** Erreur de validation d'une saisie : BaseController::json() la transforme en réponse HTTP 422 avec le message et les champs fautifs
 *  (avant : une clé manquante provoquait un 500 « Une erreur est survenue », sans indication pour l'utilisateur). */
class ValidationException extends \InvalidArgumentException
{
    /** @param list<string> $fields */
    public function __construct(string $message, public array $fields = [])
    {
        parent::__construct($message, 422);
    }
}
