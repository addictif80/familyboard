<?php
$pageTitle = 'Fiche urgence';
ob_start();
use App\Core\Ui;

if (!$card) {
    Ui::publicInvalid('Fiche introuvable', 'Ce lien est invalide ou la fiche a été supprimée.', '🚑');
} else {
    Ui::publicStart('Fiche urgence', '🚑', $subjectName, ['width' => 'sm', 'tone' => 'danger']);
    Ui::publicRows([
        ['label' => 'Allergies', 'icon' => '⚠️', 'value' => (string)$card['allergies'], 'tone' => 'warn'],
        ['label' => 'Groupe sanguin', 'icon' => '🩸', 'value' => (string)$card['blood_type']],
        ['label' => 'Traitements en cours', 'icon' => '💊', 'value' => (string)$card['medications']],
        ['label' => 'Conditions médicales', 'icon' => '🏥', 'value' => (string)$card['conditions']],
        ['label' => 'Médecin traitant', 'icon' => '🩺', 'value' => (string)($card['doctor_name'] ?? ''), 'tel' => (string)($card['doctor_phone'] ?? '')],
        ['label' => 'Contact d\'urgence', 'icon' => '📞', 'value' => (string)($card['emergency_contact_name'] ?? ''), 'tel' => (string)($card['emergency_contact_phone'] ?? '')],
        ['label' => 'Notes', 'icon' => '📝', 'value' => (string)$card['notes']],
    ]);
    Ui::publicEnd('Fiche consultable par toute personne ayant ce lien');
}
$content = ob_get_clean();
require __DIR__ . '/../layout.php';
