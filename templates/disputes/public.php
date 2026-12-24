<?php
$pageTitle = $dispute ? $dispute['title'] : 'Dossier introuvable';
ob_start();
use App\Core\DateHelper;
use App\Core\Ui;

if (!$dispute) {
    Ui::publicInvalid('Lien introuvable', 'Ce lien de partage est invalide ou a été révoqué.', '🔗');
} else {
    Ui::publicStart($dispute['title'], '⚖️', 'Dossier partagé en lecture seule');
    Ui::publicRows([
        ['label' => 'Partie adverse', 'icon' => '👤', 'value' => (string)$dispute['opposing_party']],
        ['label' => 'Début du litige', 'icon' => '📅', 'value' => DateHelper::format($dispute['start_date'], 'd/m/Y')],
        ['label' => 'Détails', 'icon' => '📝', 'value' => trim(strip_tags($dispute['details'] ?? '')) ? (string)$dispute['details'] : ''],
    ]);
    Ui::publicSection('Pièces jointes', '📎');
    if (empty($documents)) { echo '<p class="pub-text">Aucune pièce jointe.</p>'; } else { ?>
        <ul class="pub-list">
        <?php foreach ($documents as $doc): ?>
            <li class="pub-item mod-row">
                <span class="u-flex-1"><?= htmlspecialchars($doc['file_original']) ?></span>
                <a class="btn btn-secondary btn-sm" href="<?= BASE_URL ?>/share/dispute/<?= htmlspecialchars($token) ?>/documents/<?= $doc['id'] ?>" target="_blank">Télécharger</a>
            </li>
        <?php endforeach; ?>
        </ul>
    <?php }
    Ui::publicEnd('Dossier partagé avec FamilyBoard — confidentiel');
}
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
