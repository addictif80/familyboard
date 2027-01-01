<?php
// Régénère public/js/actions-allowed.js (liste blanche des actions data-on-*). Usage : php tools/gen-actions-allowed.php
require __DIR__ . '/../src/Core/ActionsAllowed.php';
$root = dirname(__DIR__);
$names = \App\Core\ActionsAllowed::collect($root);
file_put_contents($root . '/public/js/actions-allowed.js', \App\Core\ActionsAllowed::render($names));
echo count($names), " action(s) autorisée(s)\n";
