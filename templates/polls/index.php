<?php
$pageTitle = 'Sondages familiaux';
$extraJs = ['wizard.js', 'polls.js'];
ob_start();

use App\Core\Ui;
?>
<?php
Ui::pageStart('Sondages familiaux', '🗳️', 'Proposez une question, chacun vote : idéal pour décider vite (« on mange où ce soir ? »)',
    '<button class="btn btn-primary" data-quick-add data-on-click="openPollModal()">+ Nouveau sondage</button>');
?>
<?php if (empty($polls)): ?>
    <?php Ui::emptyState('🗳️', 'Aucun sondage pour le moment', 'Lancez une question à la famille et suivez les votes en direct.', '<button class="btn btn-primary" data-on-click="openPollModal()">Créer le premier sondage</button>'); ?>
<?php else: foreach ($polls as $poll): ?>
<div class="poll-card mod-poll <?= $poll['is_closed'] ? 'wishlist-purchased' : '' ?>">
    <div class="mod-card-head">
        <div>
            <h3 class="u-m-0"><?= htmlspecialchars($poll['question']) ?></h3>
            <span class="u-muted-xs">
                Par <?= htmlspecialchars($poll['author_name']) ?> · <?= (int)$poll['vote_count'] ?> vote(s)
                <?= $poll['is_closed'] ? ' · Clos' : '' ?>
            </span>
        </div>
        <?php if ((int)$poll['user_id'] === (int)$user['id'] || $user['role'] === 'admin'): ?>
        <div class="mod-card-actions">
            <button class="btn btn-secondary btn-sm" data-on-click="togglePollClosed(<?= (int)$poll['id'] ?>)"><?= $poll['is_closed'] ? '🔓 Rouvrir' : '🔒 Clore' ?></button>
            <button class="btn btn-danger btn-sm" data-on-click="deletePoll(<?= (int)$poll['id'] ?>)">🗑️</button>
        </div>
        <?php endif; ?>
    </div>

    <div class="u-mt-md">
        <?php foreach ($poll['options'] as $opt):
            $pct = $poll['vote_count'] > 0 ? round($opt['votes'] / $poll['vote_count'] * 100) : 0;
            $voted = $poll['my_vote'] === (int)$opt['id'];
        ?>
        <div class="poll-option <?= $voted ? 'poll-option-voted' : '' ?>"
             <?= $poll['is_closed'] ? '' : 'data-on-click="votePoll(' . (int)$poll['id'] . ',' . (int)$opt['id'] . ')"' ?>>
            <div class="poll-option-bar" style="width:<?= $pct ?>%"></div>
            <div class="poll-option-content">
                <span><?= $voted ? '✓ ' : '' ?><?= htmlspecialchars($opt['label']) ?></span>
                <span class="u-muted-xs"><?= $pct ?>% (<?= (int)$opt['votes'] ?>)</span>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <?php if ($poll['is_closed']): ?>
        <?php $winner = \App\Models\Poll::getWinningOption((int)$poll['id']); ?>
        <?php if (!empty($poll['decided_as'])): ?>
        <div class="poll-decision poll-decision-done">
            ✅ Décision actée : <?= $poll['decided_as'] === 'event' ? 'créée dans le calendrier' : 'créée dans les tâches ("Décisions")' ?>.
        </div>
        <?php elseif ($winner): ?>
        <div class="poll-decision">
            <span>🏆 <strong><?= htmlspecialchars($winner['label']) ?></strong> gagne</span>
            <div class="u-row-wrap">
                <button class="btn btn-secondary btn-sm" data-on-click="actOnPoll(<?= (int)$poll['id'] ?>, 'event')">📅 Créer un événement</button>
                <button class="btn btn-secondary btn-sm" data-on-click="actOnPoll(<?= (int)$poll['id'] ?>, 'task')">✅ Créer une tâche</button>
            </div>
        </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php endforeach; endif; ?>
<?php Ui::pageEnd(); ?>

<!-- New poll modal -->
<?php Ui::wizardStart('poll-modal', 'Nouveau sondage', 'createPoll()', ['icon' => '🗳️', 'submitLabel' => 'Lancer le sondage']); ?>
<?php Ui::wizardStep('Quelle question posez-vous ?', 'Une décision à prendre en famille.', 'Question'); ?>
<div class="form-group">
                <label for="poll-question">Question</label>
                <input type="text" id="poll-question" placeholder="On mange où ce soir ?" data-recap="Question" required>
            </div>
<?php Ui::wizardStep('Quelles sont les options ?', 'Au moins deux choix possibles.', 'Options'); ?>
<div class="form-group">
                <label>Options (au moins 2)</label>
                <div id="poll-options-wrap" class="mod-stack">
                    <input type="text" class="poll-option-input" placeholder="Option 1">
                    <input type="text" class="poll-option-input" placeholder="Option 2">
                </div>
                <button type="button" class="btn btn-secondary btn-sm" data-on-click="addPollOptionField()">+ Ajouter une option</button>
            </div>
<?php Ui::wizardStep('On vérifie ?', 'Relisez avant d\'enregistrer.', 'Récapitulatif'); ?>
<?php Ui::wizardRecap(); ?>
<?php Ui::wizardEnd(); ?>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
