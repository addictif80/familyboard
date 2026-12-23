<?php
return [
    'summary' => 'Un bloc-notes pour garder une idée, une liste ou une information : personnel par défaut, partageable avec les membres de votre choix.',
    'who' => ['Tous les membres', 'Notes personnelles, sauf partage explicite'],
    'sections' => [
        ['id' => 'creer', 'title' => 'Créer et écrire une note', 'html' => <<<'H'
<ol>
<li>Ouvrez <strong>Notes</strong> (rubrique Au quotidien) et cliquez sur <span class="hg-ui">+ Nouvelle note</span> (ou utilisez le bouton <strong>＋ Créer</strong> en haut de l'écran).</li>
<li>Saisissez un <strong>Titre</strong>, puis le texte dans l'éditeur : mise en forme, listes…</li>
</ol>
<p>Il n'y a pas de bouton « Enregistrer » : la note est <strong>enregistrée automatiquement</strong> quelques instants après votre dernière frappe. Le mot <em>Enregistré</em> s'affiche sous l'éditeur pour confirmer.</p>
H],
        ['id' => 'epingler', 'title' => 'Épingler et retrouver', 'html' => <<<'H'
<p>Le bouton <span class="hg-ui">📌 Épingler</span> place une note en tête de la liste (marquée 📌) ; cliquez de nouveau pour la désépingler. Sur une note partagée, l'épingle est commune : elle s'applique pour tous ceux qui ont accès à la note. Chaque carte affiche le titre, un extrait et la date de dernière modification.</p>
<p>Les notes sont aussi retrouvées par la <a href="{{app_url}}/aide/recherche-alertes">recherche rapide</a> (<kbd>Ctrl</kbd>+<kbd>K</kbd>).</p>
H],
        ['id' => 'partager', 'title' => 'Partager une note', 'html' => <<<'H'
<p>Une note est <strong>privée</strong> : personne d'autre que vous ne la voit tant que vous ne la partagez pas.</p>
<ol>
<li>Ouvrez la note, cliquez sur <span class="hg-ui">🤝 Partager</span>.</li>
<li>Cochez les membres de la famille concernés, puis <span class="hg-ui">Enregistrer</span>.</li>
</ol>
<ul>
<li>Les membres choisis peuvent <strong>lire et modifier</strong> la note. Elle apparaît chez eux avec la mention « Partagée par … ».</li>
<li>Un bandeau 🤝 rappelle en haut de la note avec qui elle est partagée.</li>
<li>Seul l'<strong>auteur</strong> peut partager à nouveau, retirer un membre ou supprimer la note (<span class="hg-ui">🗑 Supprimer</span>).</li>
</ul>
H],
    ],
];
