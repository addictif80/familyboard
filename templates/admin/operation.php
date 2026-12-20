<?php
require BASE_PATH . '/templates/admin/shell_start.php';
$report = json_decode($run['report'] ?? 'null', true);
?>
<p><span class="admin-badge"><?= htmlspecialchars($run['mode']) ?></span> <?= htmlspecialchars($run['summary']) ?></p>
<pre class="viz" style="white-space:pre-wrap;font-size:.8rem;max-height:70vh;overflow:auto"><?= htmlspecialchars(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></pre>
<?php require BASE_PATH . '/templates/admin/shell_end.php'; ?>
