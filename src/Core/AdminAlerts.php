<?php
namespace App\Core;

use App\Models\AppSetting;
use App\Models\CommercialDispute;
use App\Models\ProvisioningJob;
use App\Models\SupportTicket;

/**
 * Centre d'alertes de /admin : agrège ce qui demande une action de l'administrateur, trié par
 * gravité. Utilisé par la barre supérieure (pastille de comptage, sur chaque page), le tableau de
 * bord et la page « Centre d'alertes ». Uniquement des requêtes légères (COUNT / lecture de
 * réglage) : pas de `du`, pas de information_schema.
 */
class AdminAlerts
{
    public const CRITICAL = 'critical';
    public const WARNING = 'warning';
    public const INFO = 'info';

    private static ?array $cache = null;

    /** @return list<array{level:string,title:string,detail:string,url:string}> */
    public static function all(): array
    {
        if (self::$cache !== null) return self::$cache;
        $a = [];
        // Une alerte n'est montrée qu'aux comptes qui ont le droit d'ouvrir la page vers laquelle elle pointe.
        $add = function (string $level, string $title, string $detail, string $id) use (&$a) {
            $page = AdminPages::find($id);
            if ($page && !AdminAuth::can(AdminPages::permFor($page))) return;
            $a[] = ['level' => $level, 'title' => $title, 'detail' => $detail, 'url' => AdminPages::url($id)];
        };

        if (AdminAuth::can('accounts')) {
            $pending = (int)(Database::fetch('SELECT COUNT(*) c FROM admin_accounts WHERE active = 1 AND must_change_password = 1')['c'] ?? 0);
            if ($pending > 0) {
                $add(self::WARNING, "$pending compte(s) administrateur(s) doivent changer leur mot de passe", "Mot de passe temporaire ou par défaut jamais remplacé.", 'securite/comptes-admin');
            }
        }

        $cron = PlatformHealth::cronStatus();
        if ($cron['stale']) {
            $since = $cron['last_run'] ? $cron['minutes_ago'] . ' minutes' : "que l'on sache";
            $add(self::CRITICAL, 'Le cron ne tourne plus', "Aucun passage depuis $since — rappels, synchronisations et tâches planifiées sont à l'arrêt.", 'plateforme/sante');
        }

        $stripeFailed = StripeEventLog::failedSummary();
        if ($stripeFailed['count'] > 0) {
            $add(self::CRITICAL, $stripeFailed['count'] . ' événement(s) Stripe non traité(s) sur 7 jours', 'Le plus ancien reçu le ' . $stripeFailed['oldest'] . ' (UTC). Stripe les relivre ; si cela dure, un abonnement peut être faux : voir le journal d\'erreurs (« Stripe webhook handling error »).', 'plateforme/sante');
        }

        $migrations = PlatformHealth::migrationStatus();
        if (!empty($migrations['pending'])) {
            $detail = [];
            foreach (array_slice($migrations['pending'], 0, 3) as $f) {
                $fail = $migrations['failed'][$f] ?? null;
                $detail[] = $f . ($fail ? ' (' . $fail['attempts'] . ' essai(s) : ' . mb_substr($fail['error'], 0, 140) . ')' : ' (jamais appliquée)');
            }
            $more = count($migrations['pending']) > 3 ? ' … et ' . (count($migrations['pending']) - 3) . ' autre(s)' : '';
            $add(self::CRITICAL, count($migrations['pending']) . ' migration(s) SQL non appliquée(s)', implode(' ; ', $detail) . $more . '. Voir tools/migrate.php --status.', 'plateforme/sante');
        }

        // Une sauvegarde absente ou en échec ne se voit qu'au jour où l'on en a besoin : alerte dès qu'un contrôle échoue.
        foreach (BackupStatus::evaluate(BackupStatus::read()) as $b) {
            if ($b['status'] === BackupStatus::FAIL) $add(self::CRITICAL, 'Sauvegarde : ' . $b['label'], $b['detail'], 'plateforme/sante');
        }

        if (!Url::isPinned()) {
            $add(self::WARNING, 'APP_URL n\'est pas définie', 'Les liens des e-mails (réinitialisation de mot de passe, invitations) reprennent l\'hôte envoyé par le visiteur : un attaquant peut falsifier cet en-tête pour détourner un lien. Définir APP_URL dans config.local.php.', 'plateforme/verification');
        }

        if (MaintenanceMode::state() !== null) {
            $add(self::WARNING, 'Le mode maintenance est actif', 'Les visiteurs voient la page de maintenance.', 'plateforme/mode-maintenance');
        }

        foreach (IntegrationChecks::failing() as $i) {
            $add(self::WARNING, 'Intégration en échec : ' . $i['label'], (string)($i['last']['detail'] ?? 'Le dernier test a échoué.'), 'integrations/apercu');
        }

        $badJobs = array_filter(CronJobs::overview(), fn($j) => in_array($j['state'], ['error', 'late'], true));
        if ($badJobs) {
            $names = implode(', ', array_map(fn($j) => $j['label'], array_slice($badJobs, 0, 3)));
            $add(self::WARNING, count($badJobs) . ' tâche(s) planifiée(s) en erreur ou en retard', $names . (count($badJobs) > 3 ? '…' : ''), 'plateforme/taches-planifiees');
        }

        if (AdminAuth::can('gdpr')) {
            $over = (int)(Database::fetch('SELECT COUNT(*) c FROM gdpr_requests WHERE handled_at IS NULL AND due_at < UTC_DATE()')['c'] ?? 0);
            $soon = (int)(Database::fetch('SELECT COUNT(*) c FROM gdpr_requests WHERE handled_at IS NULL AND due_at >= UTC_DATE() AND due_at <= UTC_DATE() + INTERVAL 7 DAY')['c'] ?? 0);
            if ($over > 0) $add(self::CRITICAL, "$over demande(s) RGPD en retard", 'Le délai légal de réponse (un mois) est dépassé.', 'clients/demandes-rgpd');
            elseif ($soon > 0) $add(self::WARNING, "$soon demande(s) RGPD à traiter sous 7 jours", 'Échéance légale proche.', 'clients/demandes-rgpd');
        }

        $jobs = ProvisioningJob::countPermanentlyFailed();
        if ($jobs > 0) {
            $add(self::CRITICAL, "$jobs job(s) de provisioning bloqué(s)", 'Les tentatives sont épuisées : intervention manuelle nécessaire (LDAP / Synology / Nextcloud).', 'plateforme/maintenance');
        }

        $disputes = CommercialDispute::countOpen();
        if ($disputes > 0) {
            $add(self::WARNING, "$disputes litige(s) commercial(aux) ouvert(s)", 'Contestations de paiement en attente de traitement.', 'facturation/litiges');
        }

        $autoErrors = (int)(Database::fetch("SELECT COUNT(*) c FROM support_tickets WHERE source='auto' AND created_at >= NOW() - INTERVAL 1 DAY")['c'] ?? 0);
        if ($autoErrors > 0) {
            $add(self::WARNING, "$autoErrors erreur(s) technique(s) sur 24 h", 'Erreurs auto-détectées par la plateforme.', 'support/erreurs');
        }

        $mail = Database::fetch("SELECT SUM(status='failed') f FROM email_logs WHERE created_at >= NOW() - INTERVAL 1 DAY");
        if ((int)($mail['f'] ?? 0) > 0) {
            $add(self::WARNING, (int)$mail['f'] . ' e-mail(s) en échec sur 24 h', 'Vérifiez la configuration SMTP et l\'historique des envois.', 'communication/historique');
        }

        $open = SupportTicket::countOpen();
        if ($open > 0) {
            $add(self::INFO, "$open ticket(s) de support ouvert(s)", 'Demandes des utilisateurs en attente de réponse ou de clôture.', 'support/tickets');
        }

        $order = [self::CRITICAL => 0, self::WARNING => 1, self::INFO => 2];
        usort($a, fn($x, $y) => $order[$x['level']] <=> $order[$y['level']]);
        return self::$cache = $a;
    }

    /** Nombre d'alertes qui demandent vraiment une action (critiques + avertissements). */
    public static function actionableCount(): int
    {
        return count(array_filter(self::all(), fn($x) => $x['level'] !== self::INFO));
    }
}
