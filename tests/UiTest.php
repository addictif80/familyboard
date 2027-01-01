<?php
/**
 * Composants d'interface (App\Core\Ui) et garde-fou de style des pages de modules migrées :
 *  - le HTML produit est équilibré, échappé et conserve les classes / identifiants attendus par app.js et les scripts de page ;
 *  - dans les templates migrés (calendrier, tâches, notes, budget, documents), un attribut style="" n'est admis que pour
 *    « display:none » (état initial d'un élément que le script de la page affiche) ou pour une valeur calculée côté serveur
 *    (couleur d'un membre, largeur d'une barre de progression…) ; les fenêtres modales passent par Ui::modalStart().
 * Sans base de données.
 *
 * Usage : php tests/UiTest.php
 */
spl_autoload_register(function (string $class) {
    if (!str_starts_with($class, 'App\\')) return;
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (file_exists($file)) require $file;
});

use App\Core\Ui;

$fail = 0;
$check = function (bool $ok, string $msg) use (&$fail) { if (!$ok) { echo "✗ $msg\n"; $fail++; } };
$render = function (callable $fn): string { ob_start(); $fn(); return ob_get_clean(); };
$balanced = function (string $html): bool {
    // Compte des <div> ouverts / fermés (le composant ne produit que des div, h2/h3/h4, p, button, header, span, li).
    return substr_count($html, '<div') === substr_count($html, '</div>');
};

// ── pageHead ──
$h = $render(fn () => Ui::pageHead('Notes & idées', '🗒️', 'Sous-titre <b>', '<a class="btn" href="#">Ajouter</a>', 'Famille'));
$check(str_contains($h, 'class="page-head"') && str_contains($h, 'page-head-title') && str_contains($h, 'page-head-actions'), 'pageHead : classes du composant existant');
$check(str_contains($h, 'Notes &amp; idées') && str_contains($h, '&lt;b&gt;'), 'pageHead : texte échappé');
$check(str_contains($h, '<a class="btn" href="#">Ajouter</a>'), 'pageHead : actions en HTML tel quel');
$check(!str_contains($render(fn () => Ui::pageHead('Titre')), 'page-head-actions'), 'pageHead : pas de bloc d\'actions vide');

// ── emptyState ──
$e = $render(fn () => Ui::emptyState('✅', 'Aucune tâche', 'Ajoutez-en une.', '<button class="btn">+</button>', id: 'x', hidden: true, extraClass: 'empty-state-wide', tag: 'li'));
$check(str_starts_with($e, '<li class="empty-state-card empty-state-wide" id="x" style="display:none">') && str_ends_with($e, '</li>'), 'emptyState : balise, classes, id, masquage');
$check(str_contains($e, '<h4>Aucune tâche</h4>') && str_contains($e, '<p>Ajoutez-en une.</p>') && str_contains($e, '<button class="btn">+</button>'), 'emptyState : titre, texte, action');
$check(str_starts_with($render(fn () => Ui::emptyState('', 'T', tag: 'script')), '<div'), 'emptyState : balise non autorisée ramenée à div');
$check(!str_contains($render(fn () => Ui::emptyState('', 'T')), 'empty-state-icon'), 'emptyState : sans icône, pas de bloc d\'icône');

// ── modale ──
$m = $render(function () {
    Ui::modalStart('event-modal', "L'événement <1>", ['size' => 'sm', 'titleId' => 'event-modal-title', 'extraClass' => 'foo', 'bodyClass' => 'u-center']);
    echo '<p>corps</p>';
    Ui::modalFooter();
    echo '<button>OK</button>';
    Ui::modalEnd();
});
$check($balanced($m), 'modale : balises div équilibrées');
$check(str_starts_with($m, '<div class="modal-overlay" id="event-modal" style="display:none">'), 'modale : recouvrement masqué avec son id');
$check(str_contains($m, '<div class="modal modal-sm foo" role="dialog" aria-modal="true" aria-labelledby="event-modal-title">'), 'modale : taille, classes, rôle ARIA');
$check(str_contains($m, '<h3 id="event-modal-title">L&#039;événement &lt;1&gt;</h3>'), 'modale : titre échappé, id du titre');
$check(str_contains($m, "data-on-click=\"closeModal('event-modal')\"") && str_contains($m, 'aria-label="Fermer"'), 'modale : bouton fermer');
$check(str_contains($m, '<div class="modal-body u-center"><p>corps</p></div><div class="modal-footer"><button>OK</button></div></div></div>'), 'modale : corps, pied, fermeture');
$noFoot = $render(function () { Ui::modalStart('a', 'A', ['size' => 'lg']); echo 'x'; Ui::modalEnd(); });
$check($balanced($noFoot) && str_contains($noFoot, 'modal modal-lg'), 'modale sans pied : équilibrée');
$check(str_contains($render(fn () => Ui::modalStart('quote"id', 'T')), 'id="quote&quot;id"'), 'modale : id échappé');

// ── Modèles de page et assistant de saisie ──
$w = $render(function () { Ui::wizardStart('w1', 'Titre', 'save()'); Ui::wizardStep('Q1 ?', 'aide'); echo '<input id="a">'; Ui::wizardStep('Q2 ?'); Ui::wizardRecap(); Ui::wizardEnd(); });
$check($balanced($w) && substr_count($w, '<section') === 2 && substr_count($w, '</section>') === 2, 'assistant : 2 étapes, balises équilibrées');
$check(str_contains($w, 'data-submit="save()"') && str_contains($w, 'id="w1"'), 'assistant : appel de soumission et id');
$st = $render(fn () => Ui::stats([['label' => 'L<b>', 'value' => '3', 'tone' => 'warn'], ['label' => 'D', 'value' => '15/01']]));
$check(str_contains($st, 'mod-stat-warn') && str_contains($st, 'L&lt;b&gt;') && str_contains($st, 'is-text'), 'stats : ton, échappement, valeur texte');
$tb = $render(fn () => Ui::tabs([['key' => 'a', 'label' => 'A', 'count' => 2], ['key' => 'b', 'label' => 'B']], 'sw', 'b'));
$check(str_contains($tb, "sw('a')") && substr_count($tb, ' active') === 1 && str_contains($tb, 'mod-tab-count'), 'tabs : fonction, onglet actif, compteur');

// ── Pages publiques ──
$pb = $render(function () { Ui::publicStart('Titre <x>', '🚑', 'Sous-titre', ['width' => 'sm', 'tone' => 'danger']); Ui::publicRows([['label' => 'Allergies', 'value' => 'Noix', 'tone' => 'warn'], ['label' => 'Vide', 'value' => ''], ['label' => 'Médecin', 'value' => 'Dr M', 'tel' => '01 23 45 67 89']]); Ui::publicEnd(); });
$check($balanced($pb) && str_contains($pb, 'pub-sm pub-danger') && str_contains($pb, 'Titre &lt;x&gt;'), 'public : carte, largeur, ton, échappement');
$check(str_contains($pb, 'href="tel:0123456789"') && !str_contains($pb, 'Vide') && str_contains($pb, 'pub-row-warn'), 'public : lien d\'appel, ligne vide ignorée, ligne d\'alerte');
$pi = $render(fn () => Ui::publicInvalid('Lien invalide', 'Expiré.'));
$check($balanced($pi) && str_contains($pi, 'pub-danger') && str_contains($pi, 'Expiré.'), 'publicInvalid : carte d\'erreur');

// ── Templates migrés : plus de style="" statique, modales par le composant ──
$root = __DIR__ . '/../templates';
$migrated = ['calendar/index.php', 'tasks/index.php', 'tasks/public.php', 'notes/index.php', 'notes/show.php', 'budget/index.php', 'documents/index.php',
    'health/index.php', 'medication/index.php', 'emergency/index.php', 'emergency/_card_form.php', 'location/index.php',
    'pets/index.php', 'vehicles/index.php', 'meters/index.php', 'nanny/index.php', 'leave/index.php'];
$handWritten = ['documents/index.php' => ['twodoc-camera-modal', 'doc-detail-modal'], 'tasks/index.php' => ['new-list-modal']]; // structure particulière (fermeture personnalisée, formulaire autour du corps)
foreach ($migrated as $rel) {
    $src = file_get_contents("$root/$rel");
    preg_match_all('/\sstyle="([^"]*)"/', $src, $m2);
    foreach ($m2[1] as $st) {
        if ($st === 'display:none' || str_contains($st, '<?')) continue;
        $check(false, "$rel : style=\"$st\" (utilisez une classe : app.css)");
    }
    preg_match_all('/<div class="modal-overlay" id="([^"]+)"/', $src, $mo);
    foreach ($mo[1] as $id) $check(in_array($id, $handWritten[$rel] ?? [], true), "$rel : la modale « $id » doit passer par Ui::modalStart()");
    $check(substr_count($src, 'Ui::modalStart') === substr_count($src, 'Ui::modalEnd'), "$rel : modalStart / modalEnd appariés");
}

printf("Composants d'interface : %d échec(s)\n", $fail);
exit($fail ? 1 : 0);
