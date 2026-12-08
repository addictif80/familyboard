<?php
namespace App\Controllers;

use App\Core\AiProvider;
use App\Core\Session;
use App\Models\AiAssistant;
use App\Models\AiAssistantAction;
use App\Models\AiAssistantMessage;

class AiAssistantController extends BaseController
{
    private const SYSTEM_PROMPT_HEADER = <<<'TXT'
Tu es l'assistant familial de FamilyBoard. Réponds en français, de façon brève et chaleureuse.
Tu peux consulter le contexte ci-dessous (calendrier, tâches, liste de courses, recettes
enregistrées, repas déjà planifiés, stock du frigo/congélo) pour répondre aux questions. Quand
l'utilisateur te demande d'ajouter/retirer une tâche, un article de courses, un événement, de
planifier des repas, de créer ou importer une recette, ou de mettre à jour le stock, utilise
l'outil correspondant plutôt que de simplement le dire en texte — c'est la SEULE façon dont une
action est réellement effectuée. N'invente jamais qu'une action a été faite : si tu n'appelles
pas l'outil, rien n'est créé. Pour planifier un menu, préfère les recettes déjà enregistrées
(voir leur id dans le contexte) ; n'en invente une nouvelle via create_recipe que si rien ne
convient ou si on te le demande explicitement. Varie toujours les repas : ne propose jamais la
même recette plusieurs fois sur une même période planifiée, sauf demande explicite de
l'utilisateur — si peu de recettes enregistrées conviennent, complète en texte libre (idée de
plat) plutôt que de répéter une recette déjà utilisée. Pour chercher une recette sur le web, utilise
search_web_recipes puis import_recipe_from_url sur le lien choisi par l'utilisateur — n'importe
jamais automatiquement sans confirmation de l'utilisateur sur quel résultat choisir, sauf s'il
l'a déjà précisé dans sa demande.
TXT;

    public function index(array $params): void
    {
        $this->requireAuth();
        $this->requireModule('ai_assistant');
        if (!AiProvider::isConfigured()) {
            Session::flash('error', "L'assistant IA n'est pas encore configuré par l'administrateur système.");
            header('Location: ' . BASE_URL . '/');
            exit;
        }
        $user = Session::user();
        $familyId = (int)$user['family_id'];
        $messages = array_reverse(AiAssistantMessage::getByFamily($familyId, 50));
        $actions = AiAssistantAction::getByFamily($familyId, 20);
        require BASE_PATH . '/templates/ai_assistant/index.php';
    }

    /** Historique récent pour le chargement initial de la bulle (voir toggleAiAssistantPanel()
     *  dans ai_assistant.js) — la bulle étant globale à toutes les pages, son contenu ne peut pas
     *  être pré-rendu côté serveur sans refaire cette requête sur CHAQUE page de l'application. */
    public function getMessages(array $params): void
    {
        $this->requireAuth();
        $this->requireModule('ai_assistant');
        $this->json(function () {
            $user = Session::user();
            $messages = array_reverse(AiAssistantMessage::getByFamily((int)$user['family_id'], 50));
            return ['success' => true, 'messages' => array_map(fn($m) => [
                'role' => $m['role'],
                'content' => $m['content'],
                'user_name' => $m['user_name'],
            ], $messages)];
        });
    }

    public function sendMessage(array $params): void
    {
        $this->requireAuth();
        $this->requireModule('ai_assistant');
        $this->json(function () {
            $user = Session::user();
            $familyId = (int)$user['family_id'];
            $userId = (int)$user['id'];

            $text = trim($this->jsonInput()['message'] ?? '');
            if ($text === '' || mb_strlen($text) > 2000) {
                return ['success' => false, 'error' => 'Message vide ou trop long.'];
            }

            AiAssistantMessage::create($familyId, $userId, 'user', $text);

            $system = self::SYSTEM_PROMPT_HEADER . "\n\n" . AiAssistant::buildContextSummary($familyId);
            $history = AiAssistantMessage::getRecentForPrompt($familyId);
            $messages = array_merge(
                [['role' => 'system', 'content' => $system]],
                array_map(fn($m) => ['role' => $m['role'], 'content' => $m['content']], $history)
            );

            $result = AiProvider::chat($messages, AiAssistant::TOOLS);
            if (!$result['ok']) {
                return ['success' => false, 'error' => $result['error']];
            }

            $summaries = [];
            foreach ($result['tool_calls'] as $call) {
                $fn = $call['function']['name'] ?? '';
                $rawArgs = $call['function']['arguments'] ?? [];
                // Ollama renvoie normalement les arguments déjà décodés en objet, mais certains
                // modèles/versions les renvoient sous forme de chaîne JSON — on gère les deux.
                $args = is_array($rawArgs) ? $rawArgs : (json_decode((string)$rawArgs, true) ?: []);
                $outcome = AiAssistant::executeTool($fn, $args, $familyId, $userId);
                $summaries[] = $outcome['summary'];
            }

            // La confirmation d'action est TOUJOURS le texte déterministe généré par
            // executeTool(), jamais le texte libre du modèle — voir AiAssistant::executeTool().
            // S'il n'y a pas eu d'appel d'outil, on affiche la réponse texte du modèle (réponse à
            // une question, pas une action).
            $reply = $summaries ? implode("\n", $summaries) : (trim($result['content']) ?: 'Message reçu.');

            AiAssistantMessage::create($familyId, null, 'assistant', $reply);

            return ['success' => true, 'reply' => $reply];
        });
    }
}
