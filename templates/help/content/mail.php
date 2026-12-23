<?php
return [
    'summary' => 'La boîte e-mail partagée de la famille et son adresse de scan : transférez un papier ou un PDF, il est lu automatiquement et rangé dans Documents.',
    'who' => ['Administrateurs et membres', 'Non disponible pour les ados ni les accès co-parent'],
    'sections' => [
        ['id' => 'dispo', 'title' => 'Disponibilité', 'html' => <<<'H'
<p>La messagerie est proposée si votre instance {{app}} l'a activée et si l'administrateur de la famille ne l'a pas désactivée (<a href="{{app_url}}/aide/famille">Gérer la famille</a>). Dans ce cas, <strong>Messagerie</strong> apparaît dans la section <em>Échanges</em> du menu. Les comptes <em>ado</em> et les accès co-parent n'y ont pas accès.</p>
H],
        ['id' => 'boite', 'title' => 'Le courrier de la famille', 'html' => <<<'H'
<p>La page affiche l'<strong>adresse e-mail partagée</strong> de la famille : un seul courrier pour tous les membres, utile pour les écoles, les assurances, les fournisseurs…</p>
<ol>
<li>Cliquez sur <span class="hg-ui">Ouvrir la messagerie</span> : la boîte s'ouvre dans un nouvel onglet.</li>
<li>Vous n'avez <strong>aucun mot de passe à retenir</strong> : {{app}} vous connecte directement.</li>
</ol>
<p>Le courrier se lit et s'écrit dans la messagerie elle-même ; {{app}} n'en conserve ni le contenu ni de mot de passe de messagerie.</p>
H],
        ['id' => 'nonlus', 'title' => 'Non lus et notifications', 'html' => <<<'H'
<ul>
<li>Un <strong>compteur de messages non lus</strong> s'affiche sur l'entrée du menu, dans la barre du haut et sur le bouton <span class="hg-ui">Ouvrir la messagerie</span>. C'est le compteur de la <strong>boîte commune</strong> : un message lu par un membre est lu pour tous.</li>
<li>Selon la configuration, un widget du <a href="{{app_url}}/aide/tableau-de-bord">tableau de bord</a> liste les derniers messages non lus ; un clic ouvre le message.</li>
<li>À l'arrivée d'un nouveau message, une notification arrive dans la 🔔 et en <strong>push</strong> si vous les avez activées. La catégorie <em>Messagerie</em> se règle dans <a href="{{app_url}}/aide/mon-compte">vos préférences de notifications</a>. Le compteur peut mettre un instant à se rafraîchir.</li>
</ul>
H],
        ['id' => 'scan', 'title' => 'L\'adresse de scan : du courrier papier à Documents', 'html' => <<<'H'
<p>La page affiche une seconde adresse, dédiée au <strong>scan</strong>, avec un bouton <span class="hg-ui">Copier</span>. Envoyez ou faites suivre un e-mail à cette adresse avec en pièce jointe :</p>
<ul>
<li>un <strong>PDF</strong> ou une <strong>photo</strong> (le courrier papier pris avec votre téléphone, un scan de la box…) ;</li>
<li>un document <strong>Word, Excel ou PowerPoint</strong>.</li>
</ul>
<p>Le texte est lu automatiquement (<strong>OCR</strong>), puis le document est rangé dans <a href="{{app_url}}/aide/documents">Documents</a>, où il devient recherchable.</p>
<div class="hg-note"><strong>Règles de sécurité :</strong>
<ul>
<li>Seuls les e-mails envoyés <strong>depuis l'adresse d'un membre de la famille</strong> sont acceptés ; les autres sont ignorés.</li>
<li>Les fichiers contenant des <strong>macros</strong> sont refusés.</li>
<li>Taille maximale : <strong>20 Mo par fichier</strong>.</li>
<li>Gardez cette adresse pour vous : toute personne qui la connaît peut essayer d'y écrire.</li>
</ul></div>
H],
        ['id' => 'trier', 'title' => 'À trier à la main', 'html' => <<<'H'
<p>Si un fichier est bien arrivé mais que son texte n'a pas pu être lu (photo floue, scan illisible), il n'est jamais perdu : il apparaît dans <strong>⚠️ À trier à la main</strong> en bas de la page. Pour chaque fichier :</p>
<ul>
<li><span class="hg-ui">Ranger dans Documents</span> : le fichier est classé tel quel ;</li>
<li><span class="hg-ui">Supprimer</span> : suppression définitive (une confirmation est demandée).</li>
</ul>
H],
    ],
];
