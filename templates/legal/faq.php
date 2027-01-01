<?php
$pageTitle = 'FAQ — ' . APP_NAME;
$extraCss = ['faq.css'];
ob_start();

// Durée d'essai configurée par la plateforme (comme sur la page d'accueil).
try { $faqTrial = (int)(\App\Models\AppSetting::get('sub_trial_days') ?? '14'); } catch (\Throwable) { $faqTrial = 14; }
$faqPrivacy = "<a href=\"" . BASE_URL . "/confidentialite\">politique de confidentialité</a>";

$sections = [
    'Pour commencer' => [
        [
            "Qu'est-ce que FamilyBoard ?",
            "FamilyBoard est un espace privé pour toute la famille : calendrier partagé, mur familial, tâches et courses, budget, garde partagée, documents, santé… plus de 45 modules réunis dans une seule application, que vous activez selon vos besoins.",
        ],
        [
            "Combien ça coûte ?",
            "Selon la configuration de la plateforme, certains modules sont gratuits sans limite de temps et d'autres relèvent d'un abonnement (prix mensuel ou annuel, par palier) : les offres sont détaillées dans la section Tarifs de la page d'accueil. " . ($faqTrial > 0 ? "Une période d'essai gratuite de " . $faqTrial . " jours s'applique au premier abonnement : une carte est alors enregistrée et débitée à la fin de l'essai, sauf résiliation avant. " : "") . "Si la facturation n'est pas activée sur votre instance, tous les modules sont accessibles librement.",
        ],
        [
            "Que se passe-t-il si je résilie ou si un paiement échoue ?",
            "Les modules Premium sont bloqués pour toute la famille, mais leurs données sont conservées jusqu'à une date limite affichée dans Paramètres → Abonnement : en vous réabonnant avant, vous les retrouvez telles quelles. Passé ce délai, elles sont supprimées définitivement. Seul un administrateur peut gérer l'abonnement.",
        ],
        [
            "Comment créer mon espace famille ?",
            "Depuis l'inscription, choisissez « Créer une nouvelle famille » : vous devenez automatiquement administrateur de cette famille. Vous pouvez ensuite inviter les autres membres.",
        ],
        [
            "Comment inviter les autres membres de ma famille ?",
            "Deux façons : partager le code d'invitation de la famille (visible dans Paramètres → Famille → Ma famille, à saisir lors de l'inscription), ou envoyer une invitation par e-mail depuis les paramètres — le lien envoyé est valable 7 jours et à usage unique.",
        ],
        [
            "Tous les membres doivent-ils créer un compte ?",
            "Oui pour utiliser l'application au quotidien : chaque membre a son propre compte, avec ses notifications et ses réglages. En revanche, certaines personnes n'ont besoin d'aucun compte : la baby-sitter (lien temporaire), l'écran mural de la maison (lien kiosque) et quiconque consulte une fiche d'urgence partagée par lien.",
        ],
        [
            "Dois-je utiliser tous les modules ?",
            "Non. L'administrateur active ou désactive les modules de la famille depuis Paramètres → Famille → Modules : un module désactivé disparaît du menu, de la recherche et du tableau de bord pour tout le monde. Vous pouvez commencer avec trois ou quatre modules et en ajouter ensuite.",
        ],
        [
            "Puis-je installer FamilyBoard comme une application sur mon téléphone ?",
            "Oui, sans passer par un store : depuis Paramètres → Mon compte → Apparence et application, un bouton propose l'installation directe (Android/Chrome) ou un guide pas-à-pas (iPhone/iPad via Safari → Partager → Sur l'écran d'accueil). L'app fonctionne ensuite hors-ligne partiellement et peut recevoir des notifications.",
        ],
    ],
    'Garde partagée' => [
        [
            "Comment fonctionne la garde alternée ?",
            "Vous créez un planning par enfant. Les récurrences se font en quelques clics : une semaine sur deux, un week-end sur deux, un week-end sur deux plus un jour fixe en semaine (par exemple le mercredi). Les périodes de vacances ont leur propre répartition (une semaine sur deux, semaines paires ou impaires…), et pour les cas les plus atypiques, vous pouvez peindre les jours un par un. Le co-parent peut lui aussi proposer des jours de garde depuis son accès.",
        ],
        [
            "Que voit l'autre parent ?",
            "Uniquement ce qui concerne l'enfant : le planning de garde, le journal parental, les documents et les événements liés. Jamais le mur familial, le chat, le budget ni le reste de votre vie de famille. C'est un accès « co-parent » distinct de celui d'un membre de la famille.",
        ],
        [
            "L'autre parent doit-il avoir un compte ?",
            "Oui : il est invité et dispose d'un accès dédié. Un journal d'activité horodaté (avec adresse IP) est activé automatiquement dès sa première connexion. Il peut aussi créer son propre espace FamilyBoard complet tout en conservant cet accès vers votre famille.",
        ],
        [
            "Les messages du journal parental peuvent-ils être modifiés ?",
            "Non. Les messages sont horodatés et ne peuvent être ni modifiés ni supprimés. Vous pouvez envoyer des messages vocaux, et des accusés de lecture indiquent qui a vu quoi : une trace claire des échanges entre parents.",
        ],
        [
            "Comment partager une dépense avec l'autre parent ?",
            "Depuis le module Garde alternée, le raccourci « Partager une dépense avec … » crée une addition avec le co-parent : la répartition se fait en pourcentage ou en montant libre.",
        ],
        [
            "Et si nous ne sommes pas d'accord ?",
            "Le module Dossiers de litige regroupe l'historique des échanges horodaté et les pièces au même endroit, avec un lien de partage sécurisé vers un tiers (avocat, médiateur, assurance). FamilyBoard conserve les traces ; il ne remplace ni un avocat ni une décision de justice.",
        ],
    ],
    'Comptes & rôles' => [
        [
            "Quelle est la différence entre administrateur et membre ?",
            "L'administrateur peut gérer les paramètres de la famille, inviter/retirer des membres, activer ou désactiver des modules, gérer l'abonnement, les accès baby-sitter et l'écran mural. Un membre a accès à toutes les données de la famille mais pas à ces réglages d'administration. Une famille peut avoir plusieurs administrateurs (par exemple les deux parents) : n'importe quel administrateur peut promouvoir un membre ou rétrograder un autre administrateur, depuis Paramètres → Famille → Membres et rôles. Le tout premier administrateur (l'administrateur fondateur) ne peut être rétrogradé ni retiré que par lui-même.",
        ],
        [
            "Qu'est-ce qu'un compte « ado » ?",
            "Un compte pour un adolescent de la famille : il a accès aux modules habituels mais pas aux modules sensibles — Budget, Coffre-fort, Démarches administratives, Litiges, Courriers, Suivi salarié, Suivi nounou, Journal parental, Additions et Messagerie. La famille ne peut pas les réactiver pour un compte ado.",
        ],
        [
            "Qu'est-ce qu'un accès co-parent ?",
            "C'est un accès restreint pensé pour un parent séparé qui a besoin de suivre la garde d'un enfant sans faire partie de la famille au sens large. Un compte co-parent ne voit que le planning de garde, le journal parental, les documents et les événements liés à l'enfant concerné — jamais le mur familial, le chat, le budget ou les autres données de la famille. Il peut en revanche être invité à des additions ou cagnottes, en tant que personne indépendante plutôt qu'au nom d'une famille. Un même compte peut d'ailleurs avoir sa propre famille FamilyBoard et recevoir en plus un accès de garde partagée vers une autre famille : les deux notions sont indépendantes.",
        ],
        [
            "Qu'est-ce qu'une « famille amie » ?",
            "Une autre famille FamilyBoard avec laquelle la vôtre est mise en relation, sur la base de son code famille — toujours avec acceptation mutuelle. Une fois amies, vous pouvez inviter cette famille à participer à vos événements de calendrier ; elle doit accepter chaque invitation, et obtient alors sa propre copie de l'événement qu'elle peut modifier ou annuler de son côté.",
        ],
    ],
    'Vie privée & sécurité' => [
        [
            "Qui gère mes données ?",
            "FamilyBoard est édité et opéré par son administrateur, qui est responsable du traitement de vos données au sens du RGPD. Les détails (identité, contact, finalités) sont dans la " . "<a href=\"" . BASE_URL . "/confidentialite\">politique de confidentialité</a>.",
        ],
        [
            "Y a-t-il de la publicité dans FamilyBoard ?",
            "Aucune régie publicitaire tierce, aucun tracking, aucune revente de données. Vous pouvez occasionnellement voir un encart présentant un autre service proposé par ABHD (l'éditeur de FamilyBoard) — géré exclusivement par ABHD, sans lien avec une plateforme publicitaire externe.",
        ],
        [
            "Qui peut voir mes données ?",
            "Les membres de votre famille voient les données des modules actifs de la famille ; un compte ado est limité, et un co-parent ne voit que ce qui concerne l'enfant. Hors de la famille, seules des personnes à qui vous donnez explicitement un lien (baby-sitter, écran mural, fiche d'urgence, album partagé) y accèdent ; les accès baby-sitter et écran mural se révoquent à tout moment, et le lien d'une fiche d'urgence peut être régénéré. Détail dans la " . $faqPrivacy . ".",
        ],
        [
            "Qu'est-ce que la double authentification (2FA) ?",
            "Une couche de sécurité supplémentaire au moment de la connexion, par code d'application d'authentification (TOTP) ou par code envoyé par e-mail. Activable depuis Paramètres → Mon compte → Sécurité ; l'administrateur système peut aussi la rendre obligatoire pour tous les utilisateurs du service, avec un délai de grâce avant blocage.",
        ],
        [
            "Que se passe-t-il si je perds l'accès à mon appareil 2FA ?",
            "Contactez l'administrateur de votre famille ou le support : une désactivation manuelle de la 2FA peut être nécessaire pour retrouver l'accès.",
        ],
        [
            "Où voir et déconnecter mes appareils ?",
            "Dans Paramètres → Mon compte → Sécurité : la liste des appareils connectés et l'activité récente de votre compte, avec la possibilité de déconnecter tous les appareils d'un coup.",
        ],
        [
            "Mes mots de passe peuvent-ils être stockés dans FamilyBoard ?",
            "Oui, dans le Coffre-fort de mots de passe : il est hébergé séparément de FamilyBoard, chiffré de bout en bout, et votre mot de passe maître n'est jamais connu de FamilyBoard — même un administrateur ne peut pas lire vos mots de passe.",
        ],
        [
            "Ma position est-elle suivie en permanence ?",
            "Non. Le module Position permet un partage ponctuel que vous déclenchez vous-même, pour une durée choisie (24 h maximum) : ce n'est pas un suivi permanent en arrière-plan.",
        ],
        [
            "Puis-je changer de mot de passe ou d'e-mail ?",
            "Le mot de passe se change depuis Paramètres → Mon compte → Sécurité (le mot de passe actuel est demandé, et toutes vos autres sessions/appareils sont automatiquement déconnectés par sécurité). L'adresse e-mail n'est pas modifiable directement — contactez le support si besoin.",
        ],
        [
            "Comment récupérer mes données ou supprimer mon compte ?",
            "Depuis Paramètres → Mon compte → Données et confidentialité, un export de vos données (JSON + fichiers) est disponible à tout moment. La suppression de compte y est également possible : votre mot de passe et votre photo de profil sont supprimés immédiatement, mais le contenu que vous avez ajouté à la vie de la famille (documents, événements, journal, photos, liens) reste conservé et rattaché à votre nom, sauf demande d'effacement complet auprès du support — voir la " . "<a href=\"" . BASE_URL . "/confidentialite\">politique de confidentialité</a> pour le détail.",
        ],
    ],
    'Notifications & astuces' => [
        [
            "Comment fonctionnent les notifications ?",
            "Trois canaux : une cloche dans l'application (historique consultable), des notifications push sur votre appareil (à activer depuis Paramètres → Mon compte → Notifications), et des rappels par e-mail (événements, tâches en attente). Un compte co-parent ne reçoit que les notifications liées à son accès de garde, jamais les notifications génériques d'une famille à laquelle il n'appartient pas.",
        ],
        [
            "Que contient « À faire aujourd'hui » ?",
            "En tête du tableau de bord, une carte rassemble ce qui demande une action de votre part, tous modules confondus : tâches en retard ou du jour (à cocher sur place), événements, prises de médicaments, anniversaires, dépenses récurrentes à venir, stock qui périme, garanties et documents qui arrivent à échéance, messages privés non lus. Elle respecte les modules désactivés et les restrictions de votre rôle.",
        ],
        [
            "Le résumé hebdomadaire",
            "Chaque dimanche en fin de journée, un e-mail récapitule la semaine à venir : agenda, tâches en attente, solde du mois et anniversaires proches. Un compte disposant d'un accès de garde partagée reçoit à la place (ou en plus, s'il a aussi sa propre famille) un résumé distinct et strictement limité au planning de garde et aux rendez-vous liés à l'enfant concerné.",
        ],
        [
            "Comment aller plus vite dans l'application ?",
            "Ctrl+K (⌘+K sur Mac) ouvre la recherche rapide : pages, actions et contenus. Le bouton ＋ Créer ouvre directement un formulaire de tâche, d'événement, de note, de dépense… Au clavier, « n » ouvre le menu Créer et « g » puis une lettre ouvre un module (« ? » affiche la liste). Dans le menu, l'étoile ★ ajoute un module à vos favoris, et les sections peuvent être repliées.",
        ],
        [
            "Pourquoi l'application change-t-elle de décor à certaines dates ?",
            "À l'occasion des grandes fêtes (Nouvel an, Saint-Valentin, Pâques, Halloween, Noël), l'équipe peut habiller toute l'application aux couleurs de l'événement. C'est le même pour tous les utilisateurs, en mode clair comme en mode sombre ; si vous avez activé « réduire les animations » dans votre système, le décor reste immobile.",
        ],
        [
            "Comment signaler un problème technique ?",
            "Depuis le menu du compte → 🎫 Support, un ticket peut être créé, avec un diagnostic technique joint automatiquement pour faciliter le dépannage.",
        ],
    ],
    'Les modules en détail' => [
        [
            "📸 Mur familial",
            "Un vrai petit réseau social réservé à votre famille (hors accès co-parent). Chaque publication est soit personnelle — visible seulement par les membres qui vous suivent, une fois votre demande d'abonnement acceptée —, soit « au nom de la famille » — visible par tous, mais soumise à la validation d'un administrateur avant publication. Réactions, commentaires, et partage direct de vos propres photos d'album sur le mur.",
        ],
        [
            "✉️ Messages privés",
            "Une conversation à deux n'est possible qu'entre membres qui se suivent mutuellement — pas de message privé non sollicité. Distinct du Chat familial, qui reste une messagerie de groupe visible par toute la famille.",
        ],
        [
            "🖼️ Albums photo",
            "Créez des albums partagés par tous les membres de la famille. Un album peut aussi être partagé avec un accès restreint (ex. un co-parent) via un lien dédié.",
        ],
        [
            "📅 Calendrier partagé",
            "Événements avec récurrence, et import de calendriers externes (Google, Nextcloud, iCloud…) via CalDAV/iCal, avec synchronisation automatique configurable. Un événement peut aussi être partagé avec une famille amie (avec son acceptation) : elle reçoit sa propre copie, modifiable de son côté ; si vous modifiez ou supprimez l'original ensuite, chaque famille participante reçoit une alerte pour accepter ou refuser le changement.",
        ],
        [
            "👶 Garde alternée",
            "Planning de garde par enfant : récurrences automatiques (semaine sur deux, un week-end sur deux, un jour fixe en semaine…), périodes de vacances avec répartition dédiée, jours peints un à un pour les cas atypiques, propositions de jours entre parents, journal parental partagé et historique horodaté de l'activité. Voir aussi la rubrique « Garde partagée » ci-dessus.",
        ],
        [
            "💬 Chat familial",
            "Une messagerie instantanée propre à votre famille, séparée du mur (fil d'actualité) — pour les échanges du quotidien.",
        ],
        [
            "🎂 Anniversaires",
            "FamilyBoard repère automatiquement les anniversaires connus (membres de la famille, enfants suivis, contacts du répertoire) et affiche un compte à rebours sur le tableau de bord, avec un rappel par e-mail 7 jours avant.",
        ],
        [
            "📬 Messagerie de la famille",
            "Une adresse e-mail partagée par toute la famille, ouverte en un clic depuis FamilyBoard sans mot de passe à retenir, avec un compteur de messages non lus. Une seconde adresse, dédiée au scan, range dans Documents (avec lecture OCR) tout PDF, photo ou document Office que vous lui transférez depuis l'adresse d'un membre de la famille — fichiers à macros refusés, 20 Mo maximum. Disponible si votre instance l'a activée ; non accessible aux comptes ado et co-parent.",
        ],
        [
            "🎁 Liste de cadeaux",
            "Chacun note ce qui lui ferait plaisir. Les autres membres peuvent réserver un cadeau en secret pour éviter les doublons : la personne concernée ne voit jamais si l'un de ses souhaits est réservé ou déjà acheté, pour préserver la surprise.",
        ],
        [
            "🗳️ Sondages familiaux",
            "Posez une question à choix multiple à toute la famille (« on mange où ce soir ? », « destination des vacances ? ») et suivez les votes en temps réel.",
        ],
        [
            "✅ Tâches & Courses",
            "Listes partagées avec assignation, priorités, échéances et rappels automatiques par e-mail pour les tâches en attente depuis plusieurs jours. Depuis le planning repas, les ingrédients des recettes de la semaine peuvent être ajoutés en un clic à la liste de courses, sans doublon. Une liste peut aussi être rattachée à un événement du calendrier (ex. « Vacances d'été ») : en la reliant à une nouvelle occasion, ses cases sont automatiquement décochées, pratique pour une checklist réutilisée d'une fois sur l'autre.",
        ],
        [
            "💰 Budget partagé",
            "Suivi des transactions par catégorie, objectifs d'épargne, et charges récurrentes avec alertes avant échéance.",
        ],
        [
            "📋 Projets",
            "Gestion de projet façon kanban, avec suivi de budget et liste de matériaux liés à chaque tâche.",
        ],
        [
            "🛡️ Garanties",
            "Suivi des garanties produits avec reconnaissance automatique du texte des factures (OCR) pour retrouver rapidement date d'achat et durée de garantie.",
        ],
        [
            "🔗 Portail de liens",
            "Une page de liens utiles pour la famille (portail de l'école, mutuelle, mairie…), présentés sous forme de cartes avec aperçu du site, titre et nombre de clics. L'administrateur de famille ajoute des liens directement ; les autres membres — et un accès co-parent — peuvent en proposer, soumis à validation avant publication. Chaque lien est vérifié automatiquement (accessibilité, adresse autorisée) avant d'être ajouté. Un lien peut être marqué visible pour un accès co-parent, qui reçoit alors uniquement ceux qui le concernent. L'administrateur système peut également y ajouter des liens « Certifiés », diffusés d'un coup à toutes les familles du service, qu'aucune famille ne peut modifier ni supprimer.",
        ],
        [
            "🧾 Additions & cagnotte",
            "Partagez une dépense (restaurant, cadeau commun, activité…) entre plusieurs personnes : membres de la famille, co-parent, membre d'une famille amie, ou personne sans compte invitée par e-mail (elle accède via un lien à son propre espace additions). La répartition se fait en pourcentage ou en montant libre, et chaque participant doit accepter individuellement. La cagnotte est une variante gratuite, sans paiement en ligne : un objectif, des moyens de paiement déclarés (espèces, virement, Wero), et un registre de perceptions saisi à la main par un administrateur de la famille.",
        ],
        [
            "🗂️ Documents",
            "Un coffre-fort documentaire familial avec OCR et recherche plein texte dans les documents scannés. En ajoutant un document au titre proche d'un document déjà présent, l'app propose de le remplacer (l'ancien est alors archivé et reste consultable depuis l'historique de la nouvelle version) ou de garder les deux.",
        ],
        [
            "🗒️ Notes",
            "Un bloc-notes à édition riche avec enregistrement automatique. Une note est privée tant que vous ne la partagez pas ; vous pouvez la partager avec les membres de votre choix, qui peuvent alors la lire et la modifier. Les notes peuvent être épinglées et sont retrouvées par la recherche rapide.",
        ],
        [
            "🎞️ Récap annuel",
            "Un diaporama PowerPoint de l'année de la famille (événements, tâches, budget, photos du mur, anniversaires), assemblé directement dans votre navigateur : rien n'est envoyé ailleurs que vers votre téléchargement.",
        ],
        [
            "📇 Répertoire",
            "Un carnet de contacts familiaux et professionnels partagé (médecin, école, artisans…).",
        ],
        [
            "🍽️ Repas",
            "Planification des repas de la semaine, pour ne plus se demander chaque soir « qu'est-ce qu'on mange ? ».",
        ],
        [
            "🍼 Suivi bébé",
            "Biberons, couches, sommeil, suivi de grossesse et liste de naissance, pour suivre le quotidien d'un nourrisson à plusieurs.",
        ],
        [
            "📍 Position",
            "Partage ponctuel de votre position (durée limitée choisie par vous, 24h maximum) et lieux enregistrés — ce n'est pas un suivi permanent en arrière-plan, seulement un partage explicite que vous déclenchez.",
        ],
        [
            "🚑 Fiches urgence",
            "Fiches médicales/urgence (allergies, traitements, contact d'urgence…) consultables via un lien dédié sans avoir besoin d'un compte — utile pour une baby-sitter, l'école ou les secours. Chaque consultation du lien est journalisée, et le lien peut être régénéré à tout moment si besoin (perte d'un QR code imprimé, par exemple).",
        ],
        [
            "🧑‍🍼 Accès baby-sitter",
            "Un lien temporaire donnant un accès limité (agenda, contacts, fiches urgence) sans créer de compte pour la personne qui garde vos enfants.",
        ],
        [
            "🌩️ Veille informationnelle",
            "Alertes officielles (canicule, inondation, feu de forêt…) pour votre zone géographique, remontées automatiquement.",
        ],
        [
            "📺 Écran mural / kiosque",
            "Un affichage plein écran pensé pour une télévision ou une tablette murale : agenda, tâches et budget du jour, accessible via un lien kiosque dédié sans connexion individuelle.",
        ],
    ],
];
$faqLoggedIn = \App\Core\Session::isLoggedIn();
$faqNav = array_keys($sections);
$faqSlug = fn (string $t) => 'faq-' . trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $t))), '-');

// Données structurées (FAQPage) : réponses en texte brut.
$faqLd = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => []];
foreach ($sections as $items) foreach ($items as [$q, $a]) {
    $faqLd['mainEntity'][] = ['@type' => 'Question', 'name' => $q, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => trim(strip_tags($a))]];
}
?>
<div class="faq-page">
    <header class="faq-hero">
        <h1>❓ Questions fréquentes</h1>
        <p>Tout ce qu'il faut savoir sur <?= APP_NAME ?> : démarrer, garde partagée, comptes, sécurité, modules. Pour les données personnelles, voir la <a href="<?= BASE_URL ?>/confidentialite">politique de confidentialité</a>.</p>
        <div class="faq-search">
            <input type="search" id="faq-q" placeholder="Rechercher une question (ex. garde, abonnement, 2FA…)" aria-label="Rechercher dans la FAQ" autocomplete="off">
        </div>
        <nav class="faq-nav" aria-label="Rubriques">
            <?php foreach ($faqNav as $t): ?><a href="#<?= $faqSlug($t) ?>"><?= htmlspecialchars($t) ?></a><?php endforeach; ?>
        </nav>
    </header>

    <p class="faq-empty" id="faq-empty" hidden>Aucune question ne correspond. Essayez un autre mot, ou consultez le <a href="<?= BASE_URL ?>/aide">guide d'utilisation</a>.</p>

    <?php foreach ($sections as $section => $items): ?>
        <section class="faq-section" id="<?= $faqSlug($section) ?>">
            <h2><?= htmlspecialchars($section) ?></h2>
            <?php foreach ($items as [$q, $a]): ?>
            <details class="faq-item">
                <summary><?= htmlspecialchars($q) ?></summary>
                <p><?= $a ?></p>
            </details>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>

    <aside class="faq-cta">
        <div>
            <h2>Une question sans réponse ?</h2>
            <p><?= $faqLoggedIn ? 'Le guide d\'utilisation détaille chaque module pas à pas, et le support est à un clic depuis le menu du compte.' : 'Le guide d\'utilisation détaille chaque module pas à pas. Le plus simple pour vous faire une idée : créer votre famille et essayer.' ?></p>
        </div>
        <div class="faq-cta-actions">
            <?php if ($faqLoggedIn): ?>
                <a href="<?= BASE_URL ?>/aide" class="btn btn-primary">Ouvrir le guide d'utilisation</a>
            <?php else: ?>
                <a href="<?= BASE_URL ?>/register" class="btn btn-primary">Créer ma famille</a>
                <a href="<?= BASE_URL ?>/" class="btn btn-secondary">Retour à l'accueil</a>
            <?php endif; ?>
        </div>
    </aside>
</div>
<script type="application/ld+json"><?= json_encode($faqLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
(function () {
    var input = document.getElementById('faq-q'), empty = document.getElementById('faq-empty');
    var items = Array.prototype.slice.call(document.querySelectorAll('.faq-item'));
    var norm = function (s) { return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); };
    var texts = items.map(function (d) { return norm(d.textContent); });
    input.addEventListener('input', function () {
        var q = norm(input.value.trim()), shown = 0;
        items.forEach(function (d, i) {
            var hit = q === '' || texts[i].indexOf(q) !== -1;
            d.hidden = !hit; if (hit) shown++;
            d.open = q.length >= 2 && hit;
        });
        document.querySelectorAll('.faq-section').forEach(function (s) { s.hidden = !s.querySelector('.faq-item:not([hidden])'); });
        empty.hidden = shown > 0;
    });
    // Une ancre vers une question ouvre celle-ci.
    if (location.hash) { var t = document.querySelector(location.hash); if (t && t.tagName === 'DETAILS') t.open = true; }
})();
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
