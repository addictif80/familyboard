<?php
$pageTitle = 'Bienvenue';
ob_start();
?>
<?php
use App\Core\Ui;
Ui::pageStart('Bienvenue sur votre espace « Garde partagée »', '🔒', 'Votre accès est volontairement restreint');
Ui::note('Vous ne voyez que ce qui concerne la garde de l\'enfant, <strong>jamais le reste de la vie privée de la famille</strong> (budget, autres membres, documents non liés…). Voici ce que vous pouvez faire ici.', '🔒', 'ok');
?>
    <ul class="mod-features">
        <li class="mod-feature"><span class="mod-feature-icon" aria-hidden="true">📅</span><div><strong>Calendrier de garde</strong><p>Consultez le planning de garde et ses échéances, et proposez un échange ou un ajustement de jour à l'autre parent.</p></div></li>
        <li class="mod-feature"><span class="mod-feature-icon" aria-hidden="true">📝</span><div><strong>Journal parental</strong><p>Échangez des messages courts (texte ou vocal) avec l'autre parent sur le quotidien de l'enfant — santé, humeur, événements notables.</p></div></li>
        <li class="mod-feature"><span class="mod-feature-icon" aria-hidden="true">📜</span><div><strong>Journal d'activité</strong><p>Un historique horodaté de ce qui se passe autour de la garde, pour garder une trace claire et partagée.</p></div></li>
        <li class="mod-feature"><span class="mod-feature-icon" aria-hidden="true">🗂️</span><div><strong>Documents liés</strong><p>Consultez les documents que l'autre parent a explicitement rattachés à ce planning de garde (jamais les autres documents de la famille).</p></div></li>
        <li class="mod-feature"><span class="mod-feature-icon" aria-hidden="true">🖼️</span><div><strong>Albums photo</strong><p>Voyez les photos de l'enfant et ajoutez les vôtres aux albums partagés.</p></div></li>
        <li class="mod-feature"><span class="mod-feature-icon" aria-hidden="true">🧾</span><div><strong>Additions</strong><p>Si l'autre parent l'a activé, suivez et réglez votre part des dépenses communes liées à l'enfant.</p></div></li>
        <li class="mod-feature"><span class="mod-feature-icon" aria-hidden="true">🏠</span><div><strong>Votre propre espace FamilyBoard</strong><p>Vous pouvez aussi créer votre propre famille complète (calendrier, tâches, budget…) depuis <a href="<?= BASE_URL ?>/coparent">votre tableau de bord</a> — vous garderez cet accès « Garde partagée » en plus, pas à sa place.</p></div></li>
    </ul>
    <?php Ui::note('Un doute sur ce que vous voyez ou ne voyez pas ? Le <a href="' . BASE_URL . '/aide">guide</a> et la <a href="' . BASE_URL . '/faq">FAQ</a> restent accessibles à tout moment depuis le bandeau du haut.', '💡'); ?>
    <div class="u-row-end"><button class="btn btn-primary btn-lg" data-on-click="dismissCoparentWelcome()">Accéder à mon espace →</button></div>
<?php Ui::pageEnd(); ?>

<script nonce="<?= \App\Core\Csp::nonce() ?>">
async function dismissCoparentWelcome() {
    await apiFetch(`${<?= json_encode(BASE_URL) ?>}/api/coparent/welcome/dismiss`, { method: 'POST' });
    window.location.href = `${<?= json_encode(BASE_URL) ?>}/coparent`;
}
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
