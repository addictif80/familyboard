<?php
use App\Core\AdminPages;
$h = fn($v) => htmlspecialchars((string)$v);
$badge = [
    'ok'       => ['admin-badge-ok', 'Fonctionne'],
    'stale'    => ['admin-badge-warn', 'À retester'],
    'fail'     => ['admin-badge-danger', 'En échec'],
    'untested' => ['admin-badge-warn', 'Jamais testée'],
    'off'      => ['', 'Non configurée'],
];
$testable = count(array_filter($integrationsOverview, fn($i) => $i['configured']));
?>
<div class="viz-toolbar">
    <button type="button" class="btn btn-primary btn-sm" id="check-all"<?= $testable ? '' : ' disabled' ?>>Tester toutes les intégrations configurées (<?= $testable ?>)</button>
    <span class="viz-range">Un test réel est effectué (appel du service), pas seulement la lecture des réglages. Le cron les relance chaque jour.</span>
</div>
<table class="admin-table" id="checks-table">
    <thead><tr><th>Intégration</th><th>État</th><th>Dernier test</th><th>Détail</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($integrationsOverview as $i): [$cls, $txt] = $badge[$i['state']]; ?>
        <tr data-key="<?= $h($i['key']) ?>" data-configured="<?= $i['configured'] ? 1 : 0 ?>">
            <td><strong><?= $h($i['label']) ?></strong><br><small><?= $h($i['desc']) ?></small></td>
            <td><span class="admin-badge <?= $cls ?> check-state"><?= $txt ?></span></td>
            <td class="check-when"><?= $i['last'] ? \App\Core\DateHelper::fromUtc($i['last']['checked_at'], 'd/m/Y H:i') . '<br><small>par ' . $h($i['last']['checked_by']) . ' · ' . (int)$i['last']['duration_ms'] . ' ms</small>' : '—' ?></td>
            <td class="check-detail"><?= $i['last'] ? $h($i['last']['detail']) : '' ?></td>
            <td style="white-space:nowrap">
                <?php if ($i['configured']): ?><button type="button" class="btn btn-secondary btn-sm check-one">Tester</button><?php endif; ?>
                <a class="btn btn-secondary btn-sm" href="<?= AdminPages::url($i['page']) ?>">Configurer</a>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
(function () {
    var table = document.getElementById('checks-table');
    var labels = { ok: ['admin-badge-ok', 'Fonctionne'], fail: ['admin-badge-danger', 'En échec'] };
    function setRow(tr, d) {
        var st = tr.querySelector('.check-state');
        var l = labels[d.ok ? 'ok' : 'fail'];
        st.className = 'admin-badge check-state ' + l[0]; st.textContent = l[1];
        tr.querySelector('.check-detail').textContent = d.detail || '';
        if (d.checked_at) {
            var when = tr.querySelector('.check-when'); when.textContent = '';
            when.appendChild(document.createTextNode(new Date(d.checked_at.replace(' ', 'T') + 'Z').toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' })));
            var sm = document.createElement('small'); sm.textContent = ' · ' + d.duration_ms + ' ms'; when.appendChild(sm);
        }
    }
    function check(tr) {
        var btn = tr.querySelector('.check-one'); if (btn) { btn.disabled = true; btn.textContent = 'Test…'; }
        var st = tr.querySelector('.check-state'); st.className = 'admin-badge check-state'; st.textContent = 'Test en cours…';
        return fetch(BASE_URL + '/admin/integrations/check/' + encodeURIComponent(tr.dataset.key), { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (d) { setRow(tr, d); })
            .catch(function () { setRow(tr, { ok: false, detail: 'Erreur réseau ou session expirée.' }); })
            .then(function () { if (btn) { btn.disabled = false; btn.textContent = 'Tester'; } });
    }
    table.addEventListener('click', function (e) {
        var b = e.target.closest('.check-one'); if (b) check(b.closest('tr'));
    });
    var all = document.getElementById('check-all');
    all.addEventListener('click', function () {
        all.disabled = true;
        var rows = Array.prototype.filter.call(table.querySelectorAll('tbody tr'), function (tr) { return tr.dataset.configured === '1'; });
        // Séquentiel : un test lent ne doit pas masquer les autres, et on ne martèle pas les services.
        rows.reduce(function (p, tr) { return p.then(function () { return check(tr); }); }, Promise.resolve()).then(function () { all.disabled = false; });
    });
})();
</script>
