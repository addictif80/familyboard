<?php
namespace App\Core;

/**
 * Liste blanche des actions de l'interface (attributs data-on-click, data-on-change…, voir public/js/actions.js).
 *
 * public/js/actions-allowed.js est GÉNÉRÉ depuis les sources : chaque fonction appelée par un attribut data-on-* y figure, et rien d'autre.
 * Un attribut injecté par un attaquant (faille XSS) ne peut donc appeler que des fonctions déjà utilisées par l'interface, avec des
 * arguments littéraux — jamais du code arbitraire. tests/InlineHandlersTest.php échoue si le fichier n'est pas à jour.
 * Régénération : php tools/gen-actions-allowed.php
 *
 * Les attributs construits dynamiquement (Ui::tabs, Ui::chips, JS qui assemble une chaîne) ne sont pas lisibles par une analyse
 * statique : ils sont repérés par leurs appels PHP, ou déclarés à la main par un commentaire « fb-action: nomDeFonction autreFonction ».
 */
final class ActionsAllowed
{
    /** @return string[] corps des attributs data-on-* d'une source : "…", '…' ou \'…\' (guillemets échappés d'une chaîne PHP). */
    public static function attributeBodies(string $src): array
    {
        $out = [];
        if (preg_match_all('/data-on-[a-z]+=(?:"((?:[^"\\\\]|\\\\.)*)"|\'((?:[^\'\\\\]|\\\\.)*)\'|\\\\\'(.*?)\\\\\')/s', $src, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $m) $out[] = ($m[1] ?? '') !== '' ? $m[1] : (($m[2] ?? '') !== '' ? $m[2] : ($m[3] ?? ''));
        }
        return $out;
    }

    /** Corps d'attribut rendu analysable : morceaux dynamiques (PHP, ${…}, concaténations) remplacés par un littéral. */
    public static function forParse(string $body, bool $unescape = true): string
    {
        if ($unescape) $body = str_replace('\\\'', "'", $body);
        $body = str_replace(['&quot;', '&#39;', '&#039;', '&amp;'], ['"', "'", "'", '&'], $body);
        $body = preg_replace('/<\?.*?\?>/s', '0', $body) ?? $body;
        $body = preg_replace('/\$\{[^}]*\}/', '0', $body) ?? $body;
        if ($unescape) {
            $body = preg_replace('/[\'`]\s*\.\s*.*?\s*\.\s*[\'`]/s', '0', $body) ?? $body;
            $body = preg_replace('/[\'`]\s*\+\s*.*?\s*\+\s*[\'`]/s', '0', $body) ?? $body;
        }
        return $body;
    }

    /** Retire les chaînes littérales et les morceaux dynamiques (PHP, ${…}, concaténations) d'un corps d'attribut. */
    public static function strip(string $body): string
    {
        $body = str_replace(['\\\'', '&quot;', '&#39;', '&#039;'], ["'", '"', "'", "'"], $body);
        $body = preg_replace('/<\?.*?\?>/s', '0', $body) ?? $body;
        $body = preg_replace('/\$\{[^}]*\}/', '0', $body) ?? $body;
        $body = preg_replace('/[\'`]\s*[.+]\s*.*?\s*[.+]\s*[\'`]/s', '0', $body) ?? $body;
        $body = preg_replace('/\'(?:[^\'\\\\]|\\\\.)*\'/s', "''", $body) ?? $body;
        $body = preg_replace('/"(?:[^"\\\\]|\\\\.)*"/s', '""', $body) ?? $body;
        return $body;
    }

    /** @return string[] chemins de fonctions appelés en tête d'instruction (ex. « openModal », « Dialog.confirm »). */
    public static function callsIn(string $body): array
    {
        $out = [];
        foreach (preg_split('/;/', self::strip($body)) ?: [] as $stmt) {
            $stmt = trim($stmt);
            if (preg_match('/^(?:return\s+)?([A-Za-z_$][\w$]*(?:\.[A-Za-z_$][\w$]*)*)\s*\(/', $stmt, $m)
                && !in_array(explode('.', $m[1])[0], ['this', 'event', 'document', 'JSON', 'window', 'if', 'fb'], true)) {
                $out[] = $m[1];
            }
        }
        return $out;
    }

    /** @return string[] fichiers sources à analyser (chemins relatifs à la racine du dépôt). */
    public static function sourceFiles(string $root): array
    {
        $files = [];
        foreach (['templates', 'src', 'public/js'] as $dir) {
            if (!is_dir("$root/$dir")) continue;
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/$dir", \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                $p = $f->getPathname();
                $rel = substr($p, strlen($root) + 1);
                if (!preg_match('/\.(php|js)$/', $p) || str_contains($rel, '/vendor/') || str_contains($rel, '.min.')) continue;
                if (in_array($rel, ['public/js/actions.js', 'public/js/actions-allowed.js', 'src/Core/ActionsAllowed.php'], true)) continue;
                $files[] = $rel;
            }
        }
        sort($files);
        return $files;
    }

    /** @return string[] liste triée des chemins autorisés. */
    public static function collect(string $root): array
    {
        $names = [];
        foreach (self::sourceFiles($root) as $rel) {
            $src = (string)file_get_contents("$root/$rel");
            // 1. attributs data-on-* écrits dans la source
            foreach (self::attributeBodies($src) as $body) {
                foreach (self::callsIn($body) as $n) $names[$n] = true;
            }
            // 2. déclarations manuelles
            if (preg_match_all('/fb-action:\s*([A-Za-z_$][\w$. ]*)/', $src, $mm)) {
                foreach ($mm[1] as $list) foreach (preg_split('/\s+/', trim($list)) ?: [] as $n) if ($n !== '') $names[$n] = true;
            }
            // 3. appels PHP qui fabriquent des boutons : Ui::chips($items, 'openNewXModal()', …) et Ui::tabs([…], 'switchXTab', …)
            if (preg_match_all('/Ui::chips\([^;]*?,\s*(?:\$\w+\s*\?\s*)?\'([A-Za-z_$][\w$.]*)\(/s', $src, $mm)) {
                foreach ($mm[1] as $n) $names[$n] = true;
            }
            if (preg_match_all('/Ui::wizardStart\(\s*\'[^\']*\'\s*,\s*\'(?:[^\'\\\\]|\\\\.)*\'\s*,\s*\'([A-Za-z_$][\w$.]*)\(/s', $src, $mm)) {
                foreach ($mm[1] as $n) $names[$n] = true;
            }
            if (preg_match_all('/Ui::tabs\(\s*\[.*?\]\s*,\s*\'([A-Za-z_$][\w$.]*)\'/s', $src, $mm)) {
                foreach ($mm[1] as $n) $names[$n] = true;
            }
        }
        // Les aides génériques fb.* (public/js/actions.js) sont toujours permises : inutile de les lister.
        $names = array_filter($names, fn($k) => !str_starts_with((string)$k, 'fb.'), ARRAY_FILTER_USE_KEY);
        $list = array_keys($names);
        sort($list);
        return $list;
    }

    public static function render(array $names): string
    {
        $lines = array_map(fn($n) => "    '" . $n . "',", $names);
        return "/* FICHIER GÉNÉRÉ — ne pas modifier à la main. Régénération : php tools/gen-actions-allowed.php\n"
            . " * Liste blanche des fonctions appelables par les attributs data-on-* (voir public/js/actions.js et src/Core/ActionsAllowed.php). */\n"
            . "window.FBActionsAllowed = [\n" . implode("\n", $lines) . "\n];\n";
    }
}
