<?php
namespace App\Core;

/**
 * Composants d'interface partagés par les pages des modules (templates/<module>/index.php) : en-tête de page, état
 * vide, fenêtre modale. Ils produisent le balisage et les classes CSS déjà utilisés par l'application (page-head,
 * empty-state-card, modal-overlay / modal / modal-header / modal-body / modal-footer) : l'apparence ne change pas, mais
 * une page ne répète plus ce HTML ni ne le décore de style="" — un changement de présentation se fait en un seul endroit.
 *
 * Tout texte passé en paramètre est échappé ; les paramètres nommés « …Html » sont du HTML déjà sûr (boutons, liens…).
 * Les fenêtres modales sont masquées au chargement (style="display:none") parce que openModal()/closeModal() de app.js
 * (et les scripts des modules) les affichent et les masquent en écrivant style.display.
 */
final class Ui
{
    /** En-tête de page : titre (icône facultative), sous-titre, actions à droite. */
    public static function pageHead(string $title, string $icon = '', string $sub = '', string $actionsHtml = '', string $eyebrow = ''): void
    {
        echo '<header class="page-head"><div class="page-head-main">';
        if ($eyebrow !== '') echo '<span class="page-head-eyebrow">' . self::e($eyebrow) . '</span>';
        echo '<h2 class="page-head-title">' . ($icon !== '' ? '<span aria-hidden="true">' . self::e($icon) . '</span> ' : '') . self::e($title) . '</h2>';
        if ($sub !== '') echo '<span class="page-head-sub">' . self::e($sub) . '</span>';
        echo '</div>';
        if ($actionsHtml !== '') echo '<div class="page-head-actions">' . $actionsHtml . '</div>';
        echo '</header>';
    }

    /**
     * État vide : icône, titre, texte, et une action (bouton ou lien) — jamais une phrase seule. $id : pour qu'un script
     * puisse l'afficher ou le masquer ; $hidden : masqué au chargement (affiché par le script de la page) ;
     * $extraClass : classes ajoutées (ex. « empty-state-wide » dans une grille) ; $tag : « li » dans une liste.
     */
    public static function emptyState(string $icon, string $title, string $text = '', string $actionHtml = '', string $id = '',
                                      bool $hidden = false, string $extraClass = '', string $tag = 'div'): void
    {
        $tag = $tag === 'li' ? 'li' : 'div';
        echo '<' . $tag . ' class="' . self::e(trim('empty-state-card ' . $extraClass)) . '"' . ($id !== '' ? ' id="' . self::e($id) . '"' : '') . ($hidden ? ' style="display:none"' : '') . '>';
        if ($icon !== '') echo '<div class="empty-state-icon" aria-hidden="true">' . self::e($icon) . '</div>';
        echo '<h4>' . self::e($title) . '</h4>';
        if ($text !== '') echo '<p>' . self::e($text) . '</p>';
        if ($actionHtml !== '') echo $actionHtml;
        echo '</' . $tag . '>';
    }

    /**
     * Début d'une fenêtre modale : recouvrement + boîte + en-tête (titre, bouton fermer) + ouverture du corps.
     * $opts : size (sm | md | lg | xl, défaut md), extraClass (classes ajoutées à la boîte), titleId (id du <h3>, pour un
     * titre modifié par script : « Nouvel événement » / « Modifier l'événement »), bodyClass (classes du corps).
     * À refermer avec modalFooter() puis modalEnd(), ou directement modalEnd() pour une fenêtre sans pied.
     */
    public static function modalStart(string $id, string $title, array $opts = []): void
    {
        $size = $opts['size'] ?? 'md';
        $sizeClass = ['sm' => 'modal-sm', 'lg' => 'modal-lg', 'xl' => 'modal-xl'][$size] ?? '';
        $class = trim('modal ' . $sizeClass . ' ' . ($opts['extraClass'] ?? ''));
        $titleId = $opts['titleId'] ?? ($id . '-title');
        echo '<div class="modal-overlay" id="' . self::e($id) . '" style="display:none">';
        echo '<div class="' . self::e($class) . '" role="dialog" aria-modal="true" aria-labelledby="' . self::e($titleId) . '">';
        echo '<div class="modal-header"><h3 id="' . self::e($titleId) . '">' . self::e($title) . '</h3>';
        echo '<button type="button" data-on-click="closeModal(\'' . self::e($id) . '\')" aria-label="Fermer">✕</button></div>';
        echo '<div class="modal-body' . (isset($opts['bodyClass']) ? ' ' . self::e($opts['bodyClass']) : '') . '">';
    }

    /** Ferme le corps de la fenêtre et ouvre son pied (boutons d'action). $class : classes ajoutées au pied. */
    public static function modalFooter(string $class = ''): void
    {
        echo '</div><div class="' . self::e(trim('modal-footer ' . $class)) . '">';
    }

    /** Fin de la fenêtre (ferme le pied, ou le corps si modalFooter() n'a pas été appelé, puis la boîte et le recouvrement). */
    public static function modalEnd(): void
    {
        echo '</div></div></div>';
    }

    // ── Modèles de page de module (refonte « intérieur des modules ») ──────────────────────────────────────────────
    // Une page de module = pageStart() (conteneur + en-tête) · [stats()] · [tabs() + tabPanelStart()/End()] · panelStart()/End()
    // (cartes de contenu) · pageEnd(). Les scripts de page gardent leurs identifiants et leurs classes d'état
    // (settings-tab-btn / settings-tab-panel + .active) : seule la présentation est centralisée.

    /** Ouvre la page d'un module : conteneur .mod-page + en-tête. À refermer avec pageEnd(). */
    public static function pageStart(string $title, string $icon = '', string $sub = '', string $actionsHtml = '', string $extraClass = ''): void
    {
        echo '<div class="' . self::e(trim('mod-page ' . $extraClass)) . '">';
        self::pageHead($title, $icon, $sub, $actionsHtml);
    }

    public static function pageEnd(): void
    {
        echo '</div>';
    }

    /**
     * Chiffres clés : $items = [['label' => '…', 'value' => '…', 'hint' => '…', 'icon' => '…', 'tone' => ''|'ok'|'warn'|'danger'], …].
     * Les textes sont échappés.
     */
    public static function stats(array $items): void
    {
        if (!$items) return;
        echo '<div class="mod-stats">';
        foreach ($items as $it) {
            $tone = in_array($it['tone'] ?? '', ['ok', 'warn', 'danger'], true) ? ' mod-stat-' . $it['tone'] : '';
            echo '<div class="mod-stat' . $tone . '">';
            if (!empty($it['icon'])) echo '<span class="mod-stat-icon" aria-hidden="true">' . self::e((string)$it['icon']) . '</span>';
            $val = (string)($it['value'] ?? '');
            echo '<div class="mod-stat-body"><span class="mod-stat-value' . (is_numeric($val) ? '' : ' is-text') . '">' . self::e($val) . '</span>';
            echo '<span class="mod-stat-label">' . self::e((string)($it['label'] ?? '')) . '</span>';
            if (!empty($it['hint'])) echo '<span class="mod-stat-hint">' . self::e((string)$it['hint']) . '</span>';
            echo '</div></div>';
        }
        echo '</div>';
    }

    /**
     * Onglets d'une page : $tabs = [['key' => 'carnet', 'label' => 'Carnet', 'icon' => '📋', 'count' => 3], …] ;
     * $jsFn : fonction du script de page appelée avec la clé (ex. « switchHealthTab ») ; $active : clé active.
     */
    public static function tabs(array $tabs, string $jsFn, string $active = ''): void
    {
        if ($active === '' && $tabs) $active = (string)$tabs[0]['key'];
        echo '<div class="mod-tabs settings-tabs" role="tablist">';
        foreach ($tabs as $t) {
            $key = (string)$t['key'];
            echo '<button type="button" role="tab" class="mod-tab settings-tab-btn' . ($key === $active ? ' active' : '') . '" data-tab="' . self::e($key) . '"'
                . ' data-on-click="' . self::e($jsFn) . '(\'' . self::e($key) . '\')">';
            if (!empty($t['icon'])) echo '<span aria-hidden="true">' . self::e((string)$t['icon']) . '</span> ';
            echo self::e((string)$t['label']);
            if (isset($t['count']) && $t['count'] !== null && $t['count'] !== '') echo ' <span class="mod-tab-count">' . self::e((string)$t['count']) . '</span>';
            echo '</button>';
        }
        echo '</div>';
    }

    /** Début d'un panneau d'onglet (affiché si $active). */
    public static function tabPanelStart(string $key, bool $active = false): void
    {
        echo '<div class="mod-panel settings-tab-panel' . ($active ? ' active' : '') . '" data-tab="' . self::e($key) . '" role="tabpanel">';
    }

    public static function tabPanelEnd(): void
    {
        echo '</div>';
    }

    /**
     * Début d'une carte de contenu avec titre (+ sous-titre et actions à droite). À refermer avec panelEnd().
     * $opts : id, extraClass, hidden (masquée au chargement).
     */
    public static function panelStart(string $title = '', string $sub = '', string $actionsHtml = '', array $opts = []): void
    {
        echo '<section class="' . self::e(trim('card mod-panel-card ' . ($opts['extraClass'] ?? ''))) . '"'
            . (!empty($opts['id']) ? ' id="' . self::e($opts['id']) . '"' : '') . (!empty($opts['hidden']) ? ' style="display:none"' : '') . '>';
        if ($title !== '' || $actionsHtml !== '') {
            echo '<header class="mod-panel-head"><div class="mod-panel-head-main">';
            if ($title !== '') echo '<h3>' . self::e($title) . '</h3>';
            if ($sub !== '') echo '<p>' . self::e($sub) . '</p>';
            echo '</div>';
            if ($actionsHtml !== '') echo '<div class="mod-panel-actions">' . $actionsHtml . '</div>';
            echo '</header>';
        }
    }

    public static function panelEnd(): void
    {
        echo '</section>';
    }

    /** Bandeau d'information (confidentialité, aide) : $tone = info | warn | ok. $html : HTML déjà sûr. */
    public static function note(string $html, string $icon = 'ℹ️', string $tone = 'info'): void
    {
        $tone = in_array($tone, ['info', 'warn', 'ok'], true) ? $tone : 'info';
        echo '<div class="mod-note mod-note-' . $tone . '"><span class="mod-note-icon" aria-hidden="true">' . self::e($icon) . '</span><div>' . $html . '</div></div>';
    }

    /**
     * Sélecteur d'élément (animal, véhicule, enfant…) en pastilles, avec « + Nouveau » : remplace la colonne latérale
     * des modules liste+détail. $items = [['label' => '…', 'href' => '…', 'active' => bool, 'icon' => '…'], …].
     */
    public static function chips(array $items, string $addJs = '', string $addLabel = '+ Nouveau'): void
    {
        echo '<nav class="mod-chips" aria-label="Sélection">';
        foreach ($items as $it) {
            echo '<a class="mod-chip' . (!empty($it['active']) ? ' active' : '') . '" href="' . self::e((string)$it['href']) . '"'
                . (!empty($it['active']) ? ' aria-current="page"' : '') . '>'
                . (!empty($it['icon']) ? '<span aria-hidden="true">' . self::e((string)$it['icon']) . '</span> ' : '') . self::e((string)$it['label']) . '</a>';
        }
        if ($addJs !== '') echo '<button type="button" class="mod-chip mod-chip-add" data-quick-add data-on-click="' . self::e($addJs) . '">' . self::e($addLabel) . '</button>';
        echo '</nav>';
    }

    /**
     * Fiche de faits clés : $facts = [['label' => '…', 'value' => '…', 'tone' => ''|'warn'|'danger', 'sub' => '…'], …].
     * Une valeur vide s'affiche « — ». Tout est échappé.
     */
    public static function facts(array $facts, string $notes = ''): void
    {
        echo '<section class="card mod-facts"><dl>';
        foreach ($facts as $f) {
            $tone = in_array($f['tone'] ?? '', ['warn', 'danger'], true) ? ' mod-fact-' . $f['tone'] : '';
            $v = trim((string)($f['value'] ?? ''));
            echo '<div class="mod-fact' . $tone . '"><dt>' . self::e((string)$f['label']) . '</dt><dd>' . ($v === '' ? '—' : self::e($v)) . '</dd>';
            if (!empty($f['sub'])) echo '<dd class="mod-fact-sub">' . self::e((string)$f['sub']) . '</dd>';
            echo '</div>';
        }
        echo '</dl>';
        if (trim($notes) !== '') echo '<p class="mod-facts-notes">' . nl2br(self::e($notes)) . '</p>';
        echo '</section>';
    }

    // ── Pages publiques (liens partagés, baby-sitter, urgence…) ────────────────────────────────────────────────────
    // publicStart() · contenu · publicEnd() : même carte, même en-tête et même pied sur toutes les pages sans connexion.

    /** $opts : width (sm | md | lg), tone (''|'danger'|'ok'), meta (ligne discrète sous le titre). */
    public static function publicStart(string $title, string $icon = '', string $sub = '', array $opts = []): void
    {
        $w = in_array($opts['width'] ?? 'md', ['sm', 'md', 'lg'], true) ? $opts['width'] ?? 'md' : 'md';
        $tone = in_array($opts['tone'] ?? '', ['danger', 'ok'], true) ? ' pub-' . $opts['tone'] : '';
        echo '<div class="pub-page"><article class="pub-card pub-' . $w . $tone . '"><header class="pub-hero">';
        if ($icon !== '') echo '<span class="pub-hero-icon" aria-hidden="true">' . self::e($icon) . '</span>';
        echo '<div><h1 class="pub-title">' . self::e($title) . '</h1>';
        if ($sub !== '') echo '<p class="pub-sub">' . self::e($sub) . '</p>';
        echo '</div></header><div class="pub-body">';
    }

    public static function publicEnd(string $footer = 'Page partagée avec FamilyBoard'): void
    {
        echo '</div><footer class="pub-foot">🔒 ' . self::e($footer) . '</footer></article></div>';
    }

    /** Lien invalide / expiré / révoqué : une page entière, sobre et rassurante. */
    public static function publicInvalid(string $title, string $text, string $icon = '⛔'): void
    {
        self::publicStart($title, $icon, '', ['width' => 'sm', 'tone' => 'danger']);
        echo '<p class="pub-text">' . self::e($text) . '</p>';
        self::publicEnd();
    }

    /** Titre de rubrique d'une page publique. */
    public static function publicSection(string $title, string $icon = ''): void
    {
        echo '<h2 class="pub-section">' . ($icon !== '' ? '<span aria-hidden="true">' . self::e($icon) . '</span> ' : '') . self::e($title) . '</h2>';
    }

    /**
     * Lignes « libellé — valeur » (contacts, fiche d'urgence) : $rows = [['label' => '', 'value' => '', 'tel' => '0612…', 'icon' => '', 'tone' => ''|'warn'], …].
     * Une valeur vide est ignorée ; « tel » transforme la valeur en lien d'appel.
     */
    public static function publicRows(array $rows): void
    {
        $rows = array_filter($rows, fn($r) => trim((string)($r['value'] ?? '')) !== '' || trim((string)($r['tel'] ?? '')) !== '');
        if (!$rows) return;
        echo '<dl class="pub-rows">';
        foreach ($rows as $r) {
            $tone = ($r['tone'] ?? '') === 'warn' ? ' pub-row-warn' : '';
            echo '<div class="pub-row' . $tone . '"><dt>' . (!empty($r['icon']) ? '<span aria-hidden="true">' . self::e((string)$r['icon']) . '</span> ' : '') . self::e((string)$r['label']) . '</dt><dd>';
            $v = self::e((string)($r['value'] ?? ''));
            if (!empty($r['tel'])) {
                $tel = preg_replace('/[^+\d]/', '', (string)$r['tel']);
                echo ($v !== '' ? $v . ' — ' : '') . '<a class="pub-tel" href="tel:' . self::e($tel) . '">' . self::e((string)$r['tel']) . '</a>';
            } else {
                echo nl2br($v);
            }
            echo '</dd></div>';
        }
        echo '</dl>';
    }

    // ── Assistant de saisie (formulaire conversationnel en étapes) ─────────────────────────────────────────────────
    // wizardStart() · wizardStep(question, aide) … · wizardEnd(). Les champs gardent leurs id : le script de la page lit
    // et envoie les valeurs comme avant ($submitJs, ex. « addHealthEntry() »). public/js/wizard.js gère étapes,
    // validation des champs [required], progression et récapitulatif (champs marqués data-recap="Libellé").

    private static bool $wizStepOpen = false;

    /** $opts : submitLabel (défaut « Enregistrer »), icon (emoji d'en-tête). */
    public static function wizardStart(string $id, string $title, string $submitJs, array $opts = []): void
    {
        self::$wizStepOpen = false;
        echo '<div class="modal-overlay" id="' . self::e($id) . '" style="display:none">';
        $tid = $opts['titleId'] ?? ($id . '-title');
        echo '<div class="modal modal-lg wiz" role="dialog" aria-modal="true" aria-labelledby="' . self::e($tid) . '" data-submit="' . self::e($submitJs) . '" data-submit-label="' . self::e($opts['submitLabel'] ?? 'Enregistrer') . '">';
        echo '<div class="wiz-top"><div class="wiz-top-row"><h3 id="' . self::e($tid) . '">'
            . (!empty($opts['icon']) ? '<span aria-hidden="true">' . self::e($opts['icon']) . '</span> ' : '') . self::e($title) . '</h3>';
        echo '<button type="button" class="wiz-close" data-on-click="closeModal(\'' . self::e($id) . '\')" aria-label="Fermer">✕</button></div>';
        echo '<div class="wiz-progress" role="progressbar" aria-valuemin="1"><div class="wiz-progress-bar"></div></div>';
        echo '<div class="wiz-count" aria-live="polite"></div></div>';
        echo '<div class="wiz-body">';
    }

    /** Une étape = une question (+ phrase d'aide). Ferme l'étape précédente. */
    public static function wizardStep(string $question, string $hint = '', string $label = ''): void
    {
        if (self::$wizStepOpen) echo '</div></section>';
        self::$wizStepOpen = true;
        echo '<section class="wiz-step" data-label="' . self::e($label !== '' ? $label : $question) . '"><h4 class="wiz-q">' . self::e($question) . '</h4>';
        if ($hint !== '') echo '<p class="wiz-hint">' . self::e($hint) . '</p>';
        echo '<div class="wiz-fields">';
    }

    /** Zone de récapitulatif remplie par le script à partir des champs data-recap. */
    public static function wizardRecap(string $title = 'Récapitulatif'): void
    {
        echo '</div><div class="wiz-recap-wrap"><h5>' . self::e($title) . '</h5><dl class="wiz-recap"></dl></div><div class="wiz-fields">';
    }

    public static function wizardEnd(): void
    {
        if (self::$wizStepOpen) echo '</div></section>';
        self::$wizStepOpen = false;
        echo '</div><div class="wiz-foot"><button type="button" class="btn btn-ghost wiz-prev">← Retour</button>'
            . '<button type="button" class="btn btn-primary wiz-next">Continuer →</button></div></div></div>';
    }

    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }
}
