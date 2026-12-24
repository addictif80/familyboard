<?php
$pageTitle = 'Accès baby-sitter';
ob_start();

/** "il y a 2h" / "il y a 20 min" à partir d'un datetime UTC — au jour près, suffisant ici. */
function sitterAgo(?string $utcDatetime): ?string
{
    if (!$utcDatetime) return null;
    $diffMin = (int)round((time() - strtotime($utcDatetime . ' UTC')) / 60);
    if ($diffMin < 1) return "à l'instant";
    if ($diffMin < 60) return "il y a {$diffMin} min";
    $h = intdiv($diffMin, 60);
    $m = $diffMin % 60;
    return $m > 0 ? "il y a {$h}h{$m}" : "il y a {$h}h";
}
?>
<?php
use App\Core\Ui;
if (!$link) {
    Ui::publicInvalid('Lien invalide ou expiré', 'Ce lien d\'accès n\'est plus valable. Demandez-en un nouveau à la famille.');
} else {
    Ui::publicStart(($family['name'] ?? 'Famille') . ' — ' . $link['label'], '👶',
        'Accès baby-sitter valable jusqu\'au ' . \App\Core\DateHelper::fromUtc($link['expires_at'], 'd/m/Y à H:i'));
    if (!empty($link['instructions'])) {
        Ui::note('<strong>📋 Consignes</strong><br>' . nl2br(htmlspecialchars($link['instructions'])), '📋', 'warn');
    }
    Ui::publicSection('Contacts des parents', '📞');
    if (empty($parents)) { echo '<p class="pub-text">Aucun contact renseigné.</p>'; }
    else Ui::publicRows(array_map(fn($p) => ['label' => $p['name'], 'value' => empty($p['phone']) ? '(téléphone non renseigné)' : '', 'tel' => $p['phone'] ?? ''], $parents));

    Ui::publicSection('Numéros de secours', '🚑');
    if (empty($emergencyContacts)) { echo '<p class="pub-text">Aucun numéro d\'urgence enregistré.</p>'; }
    else Ui::publicRows(array_map(fn($c) => ['label' => $c['first_name'], 'value' => '', 'tel' => $c['phone']], $emergencyContacts));

    if (!empty($babies)) {
        Ui::publicSection('Suivi bébé', '🍼');
        foreach ($babies as $b) {
            $le = $b['last_events'];
            $feeding = sitterAgo($le['feeding'] ?? null);
            $diaper  = sitterAgo(max($le['diaper'] ?? '', $le['stool'] ?? '', $le['urine'] ?? '') ?: null);
            $bath    = sitterAgo($le['bath'] ?? null);
            if ($b['active_sleep']) $sleep = 'en cours depuis ' . sitterAgo($b['active_sleep']['start_at']);
            elseif ($b['last_sleep']) $sleep = 'terminé ' . sitterAgo($b['last_sleep']['end_at'] ?? $b['last_sleep']['start_at']);
            else $sleep = 'aucun enregistré';
            echo '<div class="pub-item"><strong>' . htmlspecialchars($b['baby']['name']) . '</strong><div class="pub-status-grid u-mt-sm">';
            foreach ([['🍼 Dernier repas', $feeding], ['🧷 Dernier change', $diaper], ['🛁 Dernier bain', $bath], ['😴 Sommeil', $sleep]] as [$k, $v]) {
                echo '<div class="pub-status"><span>' . $k . '</span><strong>' . htmlspecialchars($v ?: 'aucun enregistré') . '</strong></div>';
            }
            echo '</div></div>';
        }
    }
    Ui::publicEnd('Accès temporaire réservé à la garde — ne pas partager ce lien');
}
?>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
