<?php
$h = fn($v) => htmlspecialchars((string)$v);
$active = $seasonState['theme'] ?? null;
?>
<?php if ($active): ?>
<div class="admin-banner admin-banner-info" role="status">
    <?= \App\Core\AdminUi::icon('alert', 16) ?>
    <span><strong>Thème « <?= $h($seasonThemes[$active][0]) ?> » actif</strong> depuis le <?= \App\Core\DateHelper::fromUtc($seasonState['since'], 'd/m/Y H:i') ?> (<?= $h($seasonState['by']) ?>).
    Tous les utilisateurs et visiteurs le voient, sans pouvoir le désactiver.</span>
</div>
<?php endif; ?>
<form method="POST" action="<?= BASE_URL ?>/admin/season-theme">
    <?= \App\Core\Csrf::field() ?>
    <div class="viz-grid">
        <?php foreach ($seasonThemes as $key => [$label, $emoji, $desc, $colors]): ?>
        <section class="card">
            <div style="display:flex;align-items:center;gap:.6rem;margin-bottom:.4rem">
                <span style="font-size:1.6rem" aria-hidden="true"><?= $emoji ?></span>
                <h3 style="margin:0"><?= $h($label) ?><?= $active === $key ? ' <span class="badge badge-ok">actif</span>' : '' ?></h3>
            </div>
            <p style="font-size:.86rem;margin:.2rem 0 .7rem"><?= $h($desc) ?></p>
            <div style="display:flex;gap:.3rem;margin-bottom:.8rem" aria-hidden="true">
                <?php foreach ($colors as $c): ?><span style="width:1.6rem;height:1.6rem;border-radius:50%;background:<?= $h($c) ?>;border:1px solid rgba(0,0,0,.15)"></span><?php endforeach; ?>
            </div>
            <button type="submit" name="theme" value="<?= $h($key) ?>" class="btn btn-sm <?= $active === $key ? 'btn-secondary' : 'btn-primary' ?>" <?= $active === $key ? 'disabled' : '' ?>><?= $active === $key ? 'Thème actif' : 'Activer' ?></button>
        </section>
        <?php endforeach; ?>
        <section class="card">
            <h3>Comment ça marche</h3>
            <ul style="margin:0 0 .8rem;padding-left:1.1rem;font-size:.86rem;line-height:1.6">
                <li>Le thème s'applique <strong>immédiatement à tout le monde</strong> : application, connexion, landing, écrans publics, page de maintenance et kiosque. <code>/admin</code> garde son design sobre.</li>
                <li>Il change les couleurs (mode clair <em>et</em> sombre), l'emoji du logo, et ajoute une décoration animée plein écran. Le mouvement est coupé pour les utilisateurs qui ont activé « réduire les animations » dans leur système.</li>
                <li>Les utilisateurs ne peuvent pas le désactiver.</li>
                <li>L'état est le fichier <code>storage/season-theme.json</code> ; <code>rm storage/season-theme.json</code> rétablit le design habituel si l'accès admin est cassé.</li>
            </ul>
            <button type="submit" name="theme" value="none" class="btn btn-secondary btn-sm" <?= $active ? '' : 'disabled' ?>>Revenir au design habituel</button>
        </section>
    </div>
</form>
