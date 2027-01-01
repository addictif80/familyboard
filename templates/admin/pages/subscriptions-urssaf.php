        <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:1rem">
            Chiffre d'affaires de <strong>la plateforme elle-même</strong> (paiements Stripe encaissés auprès des
            familles abonnées) — sans rapport avec le module Budget d'une famille. Chaque mois, au jour choisi
            ci-dessous, un PDF détaillant les transactions du mois civil précédent et le total à déclarer est envoyé
            par e-mail à l'adresse admin (<?= $urssafAdminEmail ? htmlspecialchars($urssafAdminEmail) : 'non configurée — Mon profil' ?>),
            avec un rappel d'effectuer la déclaration URSSAF.
        </p>
        <?php if (!$stripeSecretKey): ?>
        <p style="color:var(--danger);font-size:.85rem">Configurez d'abord une clé secrète Stripe (Intégrations › Stripe) — sans elle, aucun paiement ne peut être récupéré.</p>
        <?php endif; ?>
        <form method="POST" action="<?= BASE_URL ?>/admin/subscriptions/urssaf" class="card" style="padding:1.25rem;max-width:520px"><?= \App\Core\Csrf::field() ?>
            <div class="form-group">
                <label><input type="checkbox" name="urssaf_report_enabled" value="1" <?= $urssafReportEnabled ? 'checked' : '' ?>> Envoyer automatiquement le rapport mensuel</label>
            </div>
            <div class="form-group">
                <label>Jour du mois d'envoi</label>
                <input type="number" name="urssaf_report_day" min="1" max="28" value="<?= $urssafReportDay ?>">
                <small style="color:var(--text-muted)">Le rapport envoyé ce jour-là couvre le mois civil précédent (le seul complet à cette date).</small>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
        </form>
        <div class="card" style="padding:1.25rem;max-width:520px;margin-top:1rem">
            <p style="margin-top:0">
                Dernier envoi : <?= $urssafReportLastSent ? htmlspecialchars($urssafReportLastSent) : 'jamais' ?>
            </p>
            <form method="POST" action="<?= BASE_URL ?>/admin/subscriptions/urssaf/send-now" data-on-submit="return confirmSubmit(this, 'Générer et envoyer maintenant le rapport du mois précédent ?')"><?= \App\Core\Csrf::field() ?>
                <button type="submit" class="btn btn-secondary btn-sm">📧 Envoyer maintenant (mois précédent)</button>
            </form>
        </div>
