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
        echo '<button type="button" onclick="closeModal(\'' . self::e($id) . '\')" aria-label="Fermer">✕</button></div>';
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

    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }
}
