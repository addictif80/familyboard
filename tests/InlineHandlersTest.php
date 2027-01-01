<?php
/**
 * Gestionnaires d'évènements : aucun attribut onclick/onchange/… en ligne (interdits par la CSP une fois 'unsafe-inline' retiré de script-src-attr) ;
 * les actions passent par des attributs data-on-* (public/js/actions.js) dont la liste blanche est générée depuis les sources.
 *
 *  - aucun gestionnaire en ligne dans templates/, src/ et public/js/ ;
 *  - public/js/actions-allowed.js est à jour (php tools/gen-actions-allowed.php) et ne contient que des fonctions définies par l'application ;
 *  - aucune fonction dangereuse (eval, setTimeout, fetch…) dans la liste ;
 *  - chaque attribut data-on-* statique est analysable par l'analyseur réel (Node, ignoré si absent) ;
 *  - l'analyseur refuse le code arbitraire et n'exécute que des fonctions de la liste (Node).
 */
$root = dirname(__DIR__);
require $root . '/src/Core/ActionsAllowed.php';
use App\Core\ActionsAllowed;
$pass = 0; $fail = 0;
function check(string $l, bool $ok): void { global $pass, $fail; if ($ok) $pass++; else { $fail++; echo "ÉCHEC : $l\n"; } }

// ── 1. aucun gestionnaire en ligne ──
$events = 'click|dblclick|change|input|submit|keydown|keyup|keypress|load|error|focus|blur|mouseover|mouseout|mouseenter|mouseleave|toggle|dragstart|dragover|dragenter|dragleave|dragend|drop|touchstart|touchend|scroll|select|paste|contextmenu|wheel|copy|cut|reset|invalid|play|pause|ended|resize|pointerdown';
$inline = [];
foreach (ActionsAllowed::sourceFiles($root) as $rel) {
    $src = (string)file_get_contents("$root/$rel");
    if (preg_match_all('/(?<=[\s"\'<a-z0-9])on(' . $events . ')\s*=\s*\\\\?["\']/i', $src, $mm, PREG_OFFSET_CAPTURE)) {
        foreach ($mm[0] as [$txt, $off]) $inline[] = $rel . ':' . (substr_count(substr($src, 0, $off), "\n") + 1) . ' ' . trim($txt);
    }
    if (preg_match('/href\s*=\s*["\']\s*javascript:/i', $src)) $inline[] = "$rel (href javascript:)";
    if (preg_match('/setAttribute\(\s*[\'"]on[a-z]+[\'"]/i', $src)) $inline[] = "$rel (setAttribute on…)";
}
check('aucun gestionnaire en ligne (onclick=…) dans templates/, src/ et public/js/' . ($inline ? ' — ' . implode(', ', array_slice($inline, 0, 8)) : ''), !$inline);

// ── 2. liste blanche à jour, sans fonction dangereuse ──
$names = ActionsAllowed::collect($root);
$file = (string)@file_get_contents("$root/public/js/actions-allowed.js");
check('public/js/actions-allowed.js à jour (php tools/gen-actions-allowed.php)', $file === ActionsAllowed::render($names));
check('la liste contient des actions', count($names) > 100);
$danger = ['eval', 'Function', 'setTimeout', 'setInterval', 'fetch', 'XMLHttpRequest', 'alert', 'prompt', 'import', 'require', 'open', 'execScript', 'atob', 'btoa', 'Worker', 'WebSocket', 'localStorage', 'sessionStorage', 'document.write', 'document.cookie', 'location', 'history'];
$bad = array_values(array_filter($names, fn($n) => in_array($n, $danger, true) || in_array(explode('.', $n)[0], ['window', 'document', 'eval', 'Function', 'localStorage', 'sessionStorage', 'location'], true)));
check('aucune fonction dangereuse dans la liste' . ($bad ? ' — ' . implode(', ', $bad) : ''), !$bad);

// ── 3. chaque action est définie quelque part ──
$corpus = '';
foreach (ActionsAllowed::sourceFiles($root) as $rel) {
    if (str_starts_with($rel, 'public/js/') || str_starts_with($rel, 'templates/')) $corpus .= (string)file_get_contents("$root/$rel") . "\n";
}
$undef = [];
foreach ($names as $n) {
    $r = explode('.', $n)[0];
    $q = preg_quote($r, '/');
    $ok = preg_match('/(?:function\s+' . $q . '\s*\(|window\.' . $q . '\s*=|(?:const|let|var)\s+' . $q . '\b|\b' . $q . '\s*=\s*(?:async\s*)?(?:function|\())/', $corpus) === 1;
    if (!$ok) $undef[] = $n;
}
// Un const/let/class de premier niveau n'est PAS une propriété de window : actions.js ne le retrouverait pas (contrairement à un gestionnaire en ligne). Il faut var, function ou window.X =.
$lexical = [];
foreach (array_unique(array_map(fn($n) => explode('.', $n)[0], $names)) as $r) {
    $q = preg_quote($r, '/');
    $isGlobal = preg_match('/(?:function\s+' . $q . '\s*\(|window\.' . $q . '\s*=|\bvar\s+' . $q . '\b)/', $corpus) === 1;
    if (!$isGlobal && preg_match('/\b(?:const|let|class)\s+' . $q . '\b/', $corpus)) $lexical[] = $r;
}
check('aucune action ne repose sur un const/let/class de premier niveau (non visible de actions.js) : utiliser var ou window.X' . ($lexical ? ' — ' . implode(', ', $lexical) : ''), !$lexical);
check('chaque action listée est définie dans public/js ou dans un gabarit' . ($undef ? ' — ' . implode(', ', array_slice($undef, 0, 10)) : ''), !$undef);

// ── 4. analyse réelle par Node ──
$node = trim((string)@shell_exec('command -v node 2>/dev/null'));
if ($node === '') {
    echo "  (Node absent : vérifications d'analyse ignorées)\n";
} else {
    $specs = [];
    foreach (ActionsAllowed::sourceFiles($root) as $rel) {
        $src = (string)file_get_contents("$root/$rel");
        foreach (ActionsAllowed::attributeBodies($src) as $body) {
            if (trim($body) === '') continue;
            if (!preg_match('/^\s*(?:return\s+)?[A-Za-z_$]/', ActionsAllowed::forParse($body))) continue;   // action entièrement construite à l'exécution (déclarée par fb-action)
            $specs[] = ['id' => $rel, 'spec' => ActionsAllowed::forParse($body), 'alt' => ActionsAllowed::forParse($body, false)];
        }
    }
    $batch = [];
    foreach ($specs as $i => $s) { $batch[] = ['id' => $i . ':a', 'spec' => $s['spec']]; $batch[] = ['id' => $i . ':b', 'spec' => $s['alt']]; }
    $tmp = tempnam(sys_get_temp_dir(), 'fbact');
    file_put_contents($tmp, json_encode($batch));
    $out = (string)shell_exec($node . ' ' . escapeshellarg("$root/tests/js/actions-parse.js") . ' < ' . escapeshellarg($tmp) . ' 2>&1');
    @unlink($tmp);
    $failed = json_decode($out, true);
    $failedIds = is_array($failed) ? array_column($failed, 'id') : [];
    $unparsable = [];
    foreach ($specs as $i => $s) if (in_array("$i:a", $failedIds, true) && in_array("$i:b", $failedIds, true)) $unparsable[] = $s['id'] . ' : ' . substr($s['spec'], 0, 70);
    check('analyseur Node lisible', is_array($failed));
    check('chaque attribut data-on-* statique est analysable (' . count($specs) . ' vérifiés)' . ($unparsable ? ' — ' . implode(' | ', array_slice($unparsable, 0, 5)) : ''), is_array($failed) && !$unparsable);

    // Comportement de l'analyseur : code arbitraire refusé, appels simples acceptés.
    $refuse = ["a(function(){})", "a(b)", "a().constructor('x')()", "a(this.constructor)", "a(this.__proto__)", "x=1", "a(document.cookie)", "a(window)", "a(() => 1)", "a(`x`)", "a(1,2", "a(this['constructor'])", "a(this.closest('x').constructor)", "a(JSON.stringify(this))", "a(document.querySelector('x'))", "a(eval('1'))", "a(this.click())", "a({a:1})", "a({\"a\":function(){}})"];
    $accepte = ["a('x')", "a.b('x', 1, -2, true, null)", "a(this.value)", "a(event.key)", "a(this.closest('.x'))", "a(JSON.parse(this.dataset.x))", "a(document.getElementById('x'))", "a(); b(1)", "return a(this, 'x')", "a(!this.checked)", "openEditPost({\"id\":1,\"content\":\"a (b) ; c\"})", "a([1,{\"x\":\"}\"}], 2)"];
    $batch = []; foreach (array_merge($refuse, $accepte) as $i => $sp) $batch[] = ['id' => $i, 'spec' => $sp];
    file_put_contents($tmp, json_encode($batch));
    $out = (string)shell_exec($node . ' ' . escapeshellarg("$root/tests/js/actions-parse.js") . ' < ' . escapeshellarg($tmp) . ' 2>&1');
    @unlink($tmp);
    $rej = array_column(json_decode($out, true) ?: [], 'id');
    foreach ($refuse as $i => $sp) check("analyseur : refuse « $sp »", in_array($i, $rej, true));
    foreach ($accepte as $j => $sp) check("analyseur : accepte « $sp »", !in_array(count($refuse) + $j, $rej, true));

    // Exécution : seule une fonction de la liste blanche est appelée, avec des arguments évalués.
    $js = <<<'JS'
global.window = global; global.document = { addEventListener() {}, getElementById: () => null, querySelectorAll: () => [] };
global.location = { origin: 'https://x.test' };
const calls = []; global.ok = (...a) => calls.push(['ok', ...a]); global.bad = (...a) => calls.push(['bad', ...a]);
global.FBActionsAllowed = ['ok', 'obj.m']; global.obj = { m(...a) { calls.push(['obj.m', ...a]); } };
const A = require(process.argv[2]);
const listeners = {};
global.document.addEventListener = (t, f) => { (listeners[t] = listeners[t] || []).push(f); };
delete require.cache[require.resolve(process.argv[2])];
require(process.argv[2]);
const mk = (spec, attrs = {}, extra = {}) => { const el = { nodeType: 1, parentElement: null, value: 'v1', dataset: { x: '{"a":1}' }, hasAttribute: n => n in Object.assign({ 'data-on-click': spec }, attrs), getAttribute: n => Object.assign({ 'data-on-click': spec }, attrs)[n] ?? null, ...extra }; return el; };
const fire = (el, type = 'click', evx = {}) => listeners[type].forEach(f => f(Object.assign({ type, target: el, key: 'Enter', shiftKey: false, preventDefault() { this.pd = true; }, stopPropagation() {}, stopImmediatePropagation() { this.sp = true; } }, evx)));
fire(mk("ok('a', 2, this.value)")); fire(mk("bad('x')")); fire(mk("eval('1')")); fire(mk("obj.m(JSON.parse(this.dataset.x))")); fire(mk("ok('once')", { 'data-key': 'Escape' }), 'click', { key: 'Enter' });
fire(mk("ok('k')", { 'data-key': 'Enter' }), 'click', { key: 'Enter' });
fire(mk("ok(1);bad(2)"));
console.log(JSON.stringify(calls));
JS;
    file_put_contents($tmp . '.js', $js);
    $out = trim((string)shell_exec($node . ' ' . escapeshellarg($tmp . '.js') . ' ' . escapeshellarg("$root/public/js/actions.js") . ' 2>/dev/null'));
    @unlink($tmp . '.js');
    $calls = json_decode($out, true);
    check('exécution : appelle une action listée avec ses arguments évalués', is_array($calls) && in_array(['ok', 'a', 2, 'v1'], $calls, true));
    check('exécution : n\'appelle pas une fonction hors liste (bad, eval)', is_array($calls) && !in_array('bad', array_column($calls, 0), true) || (is_array($calls) && count(array_filter($calls, fn($c) => $c[0] === 'bad' && $c[1] === 'x')) === 0));
    check('exécution : JSON.parse(dataset) transmis à une méthode listée', is_array($calls) && in_array(['obj.m', ['a' => 1]], $calls, true));
    check('exécution : data-key respecté (mauvaise touche ignorée, bonne touche exécutée)', is_array($calls) && !in_array(['ok', 'once'], $calls, true) && in_array(['ok', 'k'], $calls, true));
    check('exécution : une séquence dont une action est interdite s\'arrête à l\'action interdite', is_array($calls) && in_array(['ok', 1], $calls, true) && count(array_filter($calls, fn($c) => $c[0] === 'bad' && ($c[1] ?? null) === 2)) === 0);
}

echo "\nGestionnaires en ligne : $pass vérification(s) réussie(s), $fail échec(s)\n";
exit($fail ? 1 : 0);
