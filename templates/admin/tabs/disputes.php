        <h2>⚠️ Litiges commerciaux (Stripe)</h2>
        <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:1rem">
            Chargebacks remontés automatiquement par Stripe (webhook). Répondre avec des preuves se fait
            toujours depuis le <a href="https://dashboard.stripe.com/disputes" target="_blank" rel="noopener">tableau de bord Stripe</a> —
            cet écran ne sert qu'au suivi et à l'alerte, jamais à répondre lui-même au litige.
        </p>
        <table class="admin-table">
            <thead><tr><th>Famille</th><th>Montant</th><th>Motif</th><th>Statut</th><th>Réponse avant</th><th>Ouvert le</th></tr></thead>
            <tbody>
            <?php foreach ($commercialDisputes as $d): ?>
                <tr>
                    <td><?= htmlspecialchars($d['family_name'] ?? ('#' . $d['family_id'])) ?></td>
                    <td><?= number_format($d['amount_cents'] / 100, 2, ',', ' ') ?> <?= strtoupper($d['currency']) ?></td>
                    <td><?= htmlspecialchars($d['reason'] ?? '—') ?></td>
                    <td>
                        <span class="badge <?= $d['resolved_at'] ? '' : 'badge-danger' ?>"><?= htmlspecialchars($d['status']) ?></span>
                    </td>
                    <td><?= $d['evidence_due_by'] ? (new DateTime($d['evidence_due_by']))->format('d/m/Y') : '—' ?></td>
                    <td><?= (new DateTime($d['created_at']))->format('d/m/Y') ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($commercialDisputes)): ?>
                <tr><td colspan="6" class="empty-state">Aucun litige commercial.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
