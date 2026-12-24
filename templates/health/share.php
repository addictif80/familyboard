<?php
$pageTitle = 'Carnet de santé partagé';
ob_start();
?>
<?php
use App\Core\Ui;
if (!$active) {
    Ui::publicInvalid('Lien invalide ou expiré', 'Ce lien de partage n\'est plus valable. Demandez-en un nouveau à la famille.');
} else {
    Ui::publicStart('Carnet de santé — ' . $subjectName, '🏥',
        'Partagé par ' . ($family['name'] ?? 'une famille') . ' · valable jusqu\'au ' . (new \DateTime($link['expires_at']))->format('d/m/Y à H:i'), ['width' => 'lg']);
    Ui::note('Lecture seule : ce lien ne permet aucune modification et expirera automatiquement à la date indiquée.', '👁', 'info');

    if (!empty($doctors)) {
        Ui::publicSection('Médecin(s) suivi(s)', '🩺');
        Ui::publicRows(array_map(fn($d) => ['label' => $d['name'], 'value' => (string)($d['specialty'] ?? ''), 'tel' => (string)($d['phone'] ?? '')], $doctors));
    }
    if ($link['subject_type'] === 'child') {
        Ui::publicSection('Croissance', '📈');
        if (empty($growth)) { echo '<p class="pub-text">Aucune mesure enregistrée.</p>'; } else { ?>
        <div class="mod-table-wrap"><table class="admin-table mod-table">
            <thead><tr><th>Date</th><th>Taille</th><th>Poids</th></tr></thead>
            <tbody>
            <?php foreach ($growth as $g): ?>
                <tr>
                    <td data-label="Date"><?= (new \DateTime($g['measured_at']))->format('d/m/Y') ?></td>
                    <td data-label="Taille"><?= $g['height_cm'] !== null ? number_format((float)$g['height_cm'], 1, ',', ' ') . ' cm' : '—' ?></td>
                    <td data-label="Poids"><?= $g['weight_kg'] !== null ? number_format((float)$g['weight_kg'], 2, ',', ' ') . ' kg' : '—' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php }
    }
    Ui::publicSection('Carnet de santé', '📋');
    if (empty($entries)) { echo '<p class="pub-text">Aucune entrée enregistrée.</p>'; } else { ?>
        <ul class="pub-list">
        <?php foreach ($entries as $e): $t = \App\Models\Health::ENTRY_TYPES[$e['entry_type']] ?? ['icon' => '🏥', 'label' => $e['entry_type']]; ?>
            <li class="pub-item">
                <strong><?= $t['icon'] ?> <?= htmlspecialchars($e['title']) ?></strong>
                <small> — <?= htmlspecialchars($t['label']) ?><?= $e['entry_date'] ? ' · ' . (new \DateTime($e['entry_date']))->format('d/m/Y') : '' ?></small>
                <?php if ($e['description']): ?><div class="u-mt-sm"><?= nl2br(htmlspecialchars($e['description'])) ?></div><?php endif; ?>
            </li>
        <?php endforeach; ?>
        </ul>
    <?php }
    Ui::publicEnd('Carnet partagé temporairement — données confidentielles');
}
?>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
