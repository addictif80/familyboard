<?php
namespace App\Core;

use App\Models\AppSetting;

/**
 * Recherche web via l'API Tavily (https://tavily.com), pensée pour être consommée par une IA :
 * contrairement à un moteur de recherche classique, chaque résultat porte déjà un extrait de
 * contenu nettoyé (sans menus/pubs/HTML), évitement de devoir aller chercher et parser nous-
 * mêmes chaque page trouvée. Utilisée par l'assistant IA pour chercher des recettes (voir
 * AiAssistant::doSearchWebRecipes()) — jamais appelée directement par une famille.
 */
class TavilySearch
{
    private const ENDPOINT = 'https://api.tavily.com/search';
    private const TIMEOUT = 15;

    public static function isConfigured(): bool
    {
        return (bool)AppSetting::get('tavily_api_key');
    }

    /**
     * @return array{ok:bool, results?:array<array{title:string,url:string,content:string}>, error?:string}
     */
    public static function search(string $query, int $maxResults = 5): array
    {
        $apiKey = AppSetting::get('tavily_api_key');
        if (!$apiKey) {
            return ['ok' => false, 'error' => "Recherche web non configurée (clé Tavily manquante)."];
        }

        $ch = curl_init(self::ENDPOINT);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode([
                'api_key'            => $apiKey,
                'query'              => $query,
                'search_depth'       => 'basic',
                'max_results'        => max(1, min(10, $maxResults)),
                'include_answer'     => false,
                'include_raw_content' => false,
            ], JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_USERAGENT  => 'FamilyBoard/1.0',
        ]);
        $body = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            return ['ok' => false, 'error' => "Impossible de joindre Tavily : $err"];
        }
        if ($status < 200 || $status >= 300) {
            return ['ok' => false, 'error' => "Tavily a répondu une erreur (HTTP $status)."];
        }

        $data = json_decode($body, true);
        if (!is_array($data) || !isset($data['results'])) {
            return ['ok' => false, 'error' => "Réponse inattendue de Tavily."];
        }

        $results = array_map(fn($r) => [
            'title'   => (string)($r['title'] ?? ''),
            'url'     => (string)($r['url'] ?? ''),
            'content' => (string)($r['content'] ?? ''),
        ], $data['results']);

        return ['ok' => true, 'results' => $results];
    }

    /** Récupère le contenu textuel déjà nettoyé par Tavily pour une URL précise (sans nouvelle
     *  recherche) — utilisé pour importer une recette depuis un lien précis (voir
     *  AiAssistant::doImportRecipeFromUrl()), en demandant à Tavily de n'indexer que cette URL. */
    public static function extractUrl(string $url): array
    {
        $apiKey = AppSetting::get('tavily_api_key');
        if (!$apiKey) {
            return ['ok' => false, 'error' => "Recherche web non configurée (clé Tavily manquante)."];
        }

        $ch = curl_init('https://api.tavily.com/extract');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode(['api_key' => $apiKey, 'urls' => [$url]], JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_USERAGENT      => 'FamilyBoard/1.0',
        ]);
        $body = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            return ['ok' => false, 'error' => "Impossible de joindre Tavily : $err"];
        }
        if ($status < 200 || $status >= 300) {
            return ['ok' => false, 'error' => "Tavily a répondu une erreur (HTTP $status)."];
        }
        $data = json_decode($body, true);
        $content = $data['results'][0]['raw_content'] ?? null;
        if (!is_array($data) || !$content) {
            return ['ok' => false, 'error' => "Impossible d'extraire le contenu de cette page."];
        }
        return ['ok' => true, 'content' => (string)$content];
    }

    /** Vérifie que la clé fonctionne (admin, bouton "tester la connexion") sans consommer un
     *  vrai crédit de recherche métier — une requête volontairement anodine suffit. */
    public static function testConnection(): array
    {
        $result = self::search('test', 1);
        return ['ok' => $result['ok'], 'error' => $result['error'] ?? ''];
    }
}
