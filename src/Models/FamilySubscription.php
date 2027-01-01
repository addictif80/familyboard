<?php
namespace App\Models;

use App\Core\Database;

class FamilySubscription
{
    public static function getByFamily(int $familyId): ?array
    {
        return Database::fetch(
            'SELECT fs.*, p.code as plan_code, p.name as plan_name, p.member_limit
             FROM family_subscriptions fs LEFT JOIN plans p ON p.id=fs.plan_id
             WHERE fs.family_id=?',
            [$familyId]
        );
    }

    public static function getByStripeCustomerId(string $customerId): ?array
    {
        return Database::fetch('SELECT * FROM family_subscriptions WHERE stripe_customer_id=?', [$customerId]);
    }

    public static function getByStripeSubscriptionId(string $subscriptionId): ?array
    {
        return Database::fetch('SELECT * FROM family_subscriptions WHERE stripe_subscription_id=?', [$subscriptionId]);
    }

    /** Crée la ligne au premier contact avec Stripe (checkout démarré) — avant cela une famille
     *  n'a simplement aucune ligne, ce qui équivaut à status='none' (offre gratuite). */
    public static function ensureRow(int $familyId): array
    {
        $existing = self::getByFamily($familyId);
        if ($existing) return $existing;
        Database::execute('INSERT INTO family_subscriptions (family_id) VALUES (?)', [$familyId]);
        return self::getByFamily($familyId);
    }

    public static function setStripeCustomer(int $familyId, string $customerId): void
    {
        self::ensureRow($familyId);
        Database::execute('UPDATE family_subscriptions SET stripe_customer_id=? WHERE family_id=?', [$customerId, $familyId]);
    }

    /** Réglage « sub_trial_requires_card » (défaut 1 = comportement historique : l'essai passe par Stripe Checkout, carte exigée). À 0, une
     *  nouvelle famille démarre un essai local sans carte (startLocalTrial()). */
    public static function trialRequiresCard(): bool
    {
        return (bool)(int)(AppSetting::get('sub_trial_requires_card') ?? '1');
    }

    /**
     * Essai sans carte bancaire, géré localement (aucun abonnement Stripe). Au plus UN essai par famille : refusé si trial_used est déjà à 1
     * ou si la famille a un abonnement en cours ; trial_used est mis à 1 dans la même requête (atomique), donc deux appels simultanés n'en
     * accordent qu'un. Sa fin passe par expireUnconvertedTrials() (cron) puis le choix Premium / offre Gratuite, comme restartTrial().
     * @return bool true si l'essai a été accordé
     */
    public static function startLocalTrial(int $familyId, int $days): bool
    {
        if ($days < 1) return false;
        self::ensureRow($familyId);
        $trialEndsAt = (new \DateTime())->modify("+{$days} days")->format('Y-m-d H:i:s');
        return Database::execute(
            "UPDATE family_subscriptions SET status='trialing', trial_ends_at=?, trial_used=1, grace_started_at=NULL, grace_ends_at=NULL, lapsed_from_active=0
             WHERE family_id=? AND trial_used=0 AND status='none' AND stripe_subscription_id IS NULL",
            [$trialEndsAt, $familyId]
        ) === 1;
    }

    /** Jours d'essai restant à une famille en essai local (0 si aucun) : sert à ne pas lui faire perdre ses jours quand elle s'abonne en cours d'essai. */
    public static function remainingTrialDays(int $familyId): int
    {
        $sub = self::getByFamily($familyId);
        if (!$sub || $sub['status'] !== 'trialing' || empty($sub['trial_ends_at']) || !empty($sub['stripe_subscription_id'])) return 0;
        $secs = strtotime($sub['trial_ends_at']) - time();
        return $secs > 0 ? (int)ceil($secs / 86400) : 0;
    }

    /** Geste commercial/support : fait repasser une famille actuellement en offre gratuite dans
     *  une nouvelle période d'essai (accès premium complet pendant $days jours) — par ex. pour
     *  lui laisser une seconde chance de se décider. Ne touche pas trial_used (déjà à 1 après le
     *  tout premier essai Stripe, qui reste le seul moyen d'obtenir un essai normalement — ceci
     *  est un geste admin manuel, hors Stripe). Comme aucun abonnement Stripe n'est créé pour ce
     *  second essai, expireUnconvertedTrials() est ce qui le fera sortir de "trialing" tout seul
     *  si la famille ne se décide pas. Les données déjà purgées (si la famille avait dépassé le
     *  délai de grâce) restent perdues — irréversible, seul l'accès futur est restauré. */
    public static function restartTrial(int $familyId, int $days): void
    {
        self::ensureRow($familyId);
        $trialEndsAt = (new \DateTime())->modify("+{$days} days")->format('Y-m-d H:i:s');
        Database::execute(
            'UPDATE family_subscriptions SET status="trialing", trial_ends_at=?, grace_started_at=NULL, grace_ends_at=NULL,
             lapsed_from_active=0, data_purged_at=NULL, free_tier_confirmed_at=NULL, reminder_payment_failed_sent_at=NULL,
             reminder_downgrade_sent_at=NULL, reminder_midpoint_sent_at=NULL, reminder_final_sent_at=NULL, manual=0
             WHERE family_id=?',
            [$trialEndsAt, $familyId]
        );
    }

    /** Essais restés "trialing" sans qu'aucun webhook Stripe ne vienne jamais les en sortir —
     *  le cas normal (essai via checkout()) a toujours un abonnement Stripe actif derrière, donc
     *  ce cas ne concerne en pratique que les essais relancés manuellement par un admin
     *  (restartTrial(), hors Stripe). Les fait entrer dans le même pipeline de relances/
     *  suppression que les abonnements Stripe en défaut de paiement (voir getLapsed(),
     *  cron.php::processSubscriptionLapses()), en calculant grace_started_at/grace_ends_at comme
     *  le ferait syncFromStripe() pour un vrai webhook. Idempotent (grace_ends_at IS NULL dans le
     *  WHERE) : safe à rappeler à chaque passage cron. */
    public static function expireUnconvertedTrials(): void
    {
        $graceDays = (int)(AppSetting::get('sub_grace_days') ?? '30');
        Database::execute(
            "UPDATE family_subscriptions
             SET status='canceled', grace_started_at=trial_ends_at, grace_ends_at=DATE_ADD(trial_ends_at, INTERVAL ? DAY), lapsed_from_active=0, free_tier_confirmed_at=NULL
             WHERE status='trialing' AND trial_ends_at IS NOT NULL AND trial_ends_at < NOW() AND grace_ends_at IS NULL",
            [$graceDays]
        );
    }

    /** Vrai tant que l'administrateur de cette famille n'a pas encore tranché, à la fin d'un
     *  essai non converti, entre payer (Premium) ou rester en offre Gratuite — voir
     *  DashboardController::index() (redirige vers /abonnement/choix) et
     *  SubscriptionController::choice()/confirmFree(). Distinct d'un échec de renouvellement sur
     *  un abonnement qui ÉTAIT actif (lapsed_from_active=1, traité par les bandeaux existants,
     *  pas ce parcours) : ici la carte enregistrée pendant l'essai n'a jamais été débitée. */
    public static function needsTrialChoice(int $familyId): bool
    {
        if (!self::billingEnabled()) return false;
        $sub = self::getByFamily($familyId);
        if (!$sub) return false;
        return $sub['status'] === 'canceled'
            && !$sub['lapsed_from_active']
            && !$sub['data_purged_at']
            && !$sub['free_tier_confirmed_at'];
    }

    /** L'administrateur choisit explicitement l'offre Gratuite plutôt que de payer — n'efface
     *  rien (les données premium restent soumises au même délai de grâce qu'avant, voir
     *  getLapsed()/cron.php), seulement de quoi ne plus réafficher /abonnement/choix. */
    public static function confirmFreeTier(int $familyId): void
    {
        Database::execute('UPDATE family_subscriptions SET free_tier_confirmed_at=NOW() WHERE family_id=?', [$familyId]);
    }

    /** Reflète l'état d'un abonnement Stripe (appelé depuis les webhooks). $periodEnd/$trialEnd
     *  au format DATETIME SQL ou null. */
    public static function syncFromStripe(
        string $stripeCustomerId,
        ?string $stripeSubscriptionId,
        string $status,
        ?int $planId,
        ?string $billingInterval,
        ?string $trialEndsAt,
        ?string $currentPeriodEnd
    ): void {
        $row = self::getByStripeCustomerId($stripeCustomerId);
        if (!$row) return; // client Stripe inconnu (jamais rattaché à une famille) : événement ignoré

        $wasLapsed = in_array($row['status'], ['past_due', 'canceled'], true);
        $isLapsed  = in_array($status, ['past_due', 'canceled'], true);

        $graceStartedAt = $row['grace_started_at'];
        $graceEndsAt = null;
        $lapsedFromActive = (int)($row['lapsed_from_active'] ?? 0);
        if ($isLapsed) {
            $graceDays = (int)(AppSetting::get('sub_grace_days') ?? '30');
            // Ne redémarre pas le compte à rebours si on était déjà en défaut de paiement (ex.
            // Stripe repasse plusieurs fois par 'past_due' pendant ses relances automatiques) —
            // seul le tout premier basculement fixe grace_started_at/grace_ends_at.
            if (!$wasLapsed) {
                // Échec d'un renouvellement sur un abonnement qui était ACTIF (pas un essai qui se
                // termine normalement) : délai supplémentaire avant la bascule en offre Gratuite,
                // le temps de régulariser le paiement — voir isPremium()/getBillingAlert(). Pour
                // un essai, lapsedFromActive reste à 0, donc ce délai est nul (bascule immédiate,
                // comportement déjà en place).
                $lapsedFromActive = $row['status'] === 'active' ? 1 : 0;
                $renewalGraceDays = $lapsedFromActive ? (int)(AppSetting::get('sub_renewal_grace_days') ?? '14') : 0;
                $graceStartedAt = (new \DateTime())->format('Y-m-d H:i:s');
                $graceEndsAt = (new \DateTime())->modify('+' . ($renewalGraceDays + $graceDays) . ' days')->format('Y-m-d H:i:s');
            } else {
                $graceEndsAt = $row['grace_ends_at'];
            }
        } else {
            $graceStartedAt = null;
            $lapsedFromActive = 0;
        }

        $trialUsed = $status === 'trialing' ? 1 : (int)$row['trial_used'];

        // Retour à un statut valide (paiement régularisé) : on efface les compteurs de purge et
        // de relances, la famille repart sur une base saine si elle repasse en défaut plus tard.
        $resetPurgeTracking = !$isLapsed;

        Database::execute(
            'UPDATE family_subscriptions SET stripe_subscription_id=?, status=?, plan_id=?, billing_interval=?, trial_ends_at=?, current_period_end=?, grace_started_at=?, grace_ends_at=?, trial_used=?, lapsed_from_active=?, manual=0'
            . ($resetPurgeTracking ? ', data_purged_at=NULL, reminder_payment_failed_sent_at=NULL, reminder_downgrade_sent_at=NULL, reminder_midpoint_sent_at=NULL, reminder_final_sent_at=NULL' : '')
            . ' WHERE stripe_customer_id=?',
            [$stripeSubscriptionId, $status, $planId, $billingInterval, $trialEndsAt, $currentPeriodEnd, $graceStartedAt, $graceEndsAt, $trialUsed, $lapsedFromActive, $stripeCustomerId]
        );

        // Abonnement payant réellement actif (manual=0 forcé ci-dessus) : si cette famille est
        // parrain d'un filleul dont la récompense attendait qu'elle le devienne (voir
        // isEligibleReferrer()/Referral::getUnrewarded()), c'est le moment de l'offrir.
        if ($status === 'active') {
            self::grantPendingReferralRewards((int)$row['family_id']);
        }
    }

    /** Date à partir de laquelle une famille en échec de renouvellement bascule réellement en
     *  offre Gratuite (grace_started_at + sub_renewal_grace_days si lapsedFromActive, sinon
     *  immédiat) — voir isPremium()/getBillingAlert()/cron.php::processSubscriptionLapses(). */
    public static function accessCutoff(array $sub): \DateTime
    {
        $start = new \DateTime($sub['grace_started_at']);
        if (!$sub['lapsed_from_active']) return $start;
        $days = (int)(AppSetting::get('sub_renewal_grace_days') ?? '14');
        return $start->modify("+{$days} days");
    }

    public static function hasUsedTrial(int $familyId): bool
    {
        $sub = self::getByFamily($familyId);
        return (bool)($sub['trial_used'] ?? false);
    }

    /** Geste commercial / support : attribue un palier sans passer par Stripe. */
    public static function grantManual(int $familyId, int $planId, ?string $untilDate): void
    {
        self::ensureRow($familyId);
        Database::execute(
            'UPDATE family_subscriptions SET plan_id=?, status="active", billing_interval=NULL, current_period_end=?, grace_started_at=NULL, grace_ends_at=NULL,
             data_purged_at=NULL, reminder_downgrade_sent_at=NULL, reminder_midpoint_sent_at=NULL, reminder_final_sent_at=NULL, manual=1 WHERE family_id=?',
            [$planId, $untilDate, $familyId]
        );
    }

    /** Éligibilité à agir comme parrain récompensé (voir Referral) : abonnement payant actif
     *  précisément — pas un essai (lapserait sans jamais avoir payé), pas l'offre gratuite, pas
     *  un palier offert à la main par l'admin (manual=1, aucun paiement réel derrière), pas un
     *  défaut de paiement. */
    public static function isEligibleReferrer(int $familyId): bool
    {
        $sub = self::getByFamily($familyId);
        return (bool)$sub && $sub['status'] === 'active' && !$sub['manual'];
    }

    /** Récompense de parrainage (voir Referral) : accorde $days jours d'accès Premium GARANTI,
     *  cumulables à chaque nouveau filleul, stockés à part (bonus_access_until) plutôt que de
     *  modifier status/plan_id/current_period_end — ces derniers restent entièrement pilotés par
     *  Stripe (voir syncFromStripe()) et écraseraient silencieusement toute récompense qui y
     *  serait mélangée au webhook suivant (renouvellement, fin d'essai…). Voir isPremium(). */
    public static function grantReferralBonusDays(int $familyId, int $days): void
    {
        self::ensureRow($familyId);
        Database::execute(
            'UPDATE family_subscriptions
             SET bonus_access_until = DATE_ADD(GREATEST(COALESCE(bonus_access_until, NOW()), NOW()), INTERVAL ? DAY)
             WHERE family_id=?',
            [$days, $familyId]
        );
    }

    /** Accorde toutes les récompenses de parrainage encore en attente pour cette famille,
     *  maintenant qu'elle est (re)devenue éligible — voir isEligibleReferrer(), appelé depuis
     *  syncFromStripe() dès qu'un webhook Stripe la fait passer en abonnement payant actif. */
    private static function grantPendingReferralRewards(int $familyId): void
    {
        foreach (\App\Models\Referral::getUnrewarded($familyId) as $referral) {
            self::grantReferralBonusDays($familyId, (int)$referral['reward_days']);
            \App\Models\Referral::markRewarded((int)$referral['id']);
        }
    }

    public static function revokeManual(int $familyId): void
    {
        Database::execute(
            'UPDATE family_subscriptions SET plan_id=NULL, status="none", current_period_end=NULL, manual=0 WHERE family_id=? AND manual=1',
            [$familyId]
        );
    }

    /** slugs des modules toujours accessibles, abonnement ou non. */
    public static function freeModules(): array
    {
        $raw = AppSetting::get('sub_free_modules') ?? '';
        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    public static function billingEnabled(): bool
    {
        return (bool)(int)(AppSetting::get('sub_billing_enabled') ?? '0');
    }

    /** Bascule IMMÉDIATE en offre Gratuite dès que l'essai se termine sans paiement ou qu'un
     *  paiement échoue (status devient 'past_due'/'canceled', voir syncFromStripe()) — aucun
     *  accès maintenu "le temps de payer". Les données des modules premium, elles, restent en
     *  base jusqu'à grace_ends_at (voir PremiumDataPurge et cron.php) : une famille qui se
     *  réabonne avant cette date retrouve tout tel quel. */
    public static function isEntitled(int $familyId, string $moduleSlug): bool
    {
        if (!self::billingEnabled()) return true;
        if (in_array($moduleSlug, self::freeModulesForFamily($familyId), true)) return true;
        if (self::isPremium($familyId)) return true;
        // Packs thématiques : ne débloquent que leurs modules, jamais le reste de Premium (isPremium() reste faux : stockage, webhooks…).
        return in_array($moduleSlug, \App\Models\FamilyPack::coveredModules($familyId), true);
    }

    /** Modules premium non inclus dans l'offre de cette famille (voir isEntitled()) — sert à
     *  ModuleRegistry::navigation() pour griser ces entrées dans le menu (cadenas, lien vers
     *  /abonnement) plutôt que les masquer : l'utilisateur voit ce qu'il débloquerait en passant
     *  Premium, au lieu d'ignorer que le module existe. */
    public static function lockedModulesForFamily(int $familyId): array
    {
        if (!self::billingEnabled() || self::isPremium($familyId)) return [];
        $free = array_merge(self::freeModulesForFamily($familyId), \App\Models\FamilyPack::coveredModules($familyId));
        $allModules = array_values(array_unique(array_filter(array_column(\App\Core\ModuleRegistry::ITEMS, 'module'))));
        return array_values(array_diff($allModules, $free));
    }

    /** Modules accessibles en offre gratuite pour CETTE famille précisément : la liste globale
     *  (sub_free_modules) + les modules spécifiquement autorisés pour elle (geste commercial/
     *  support ponctuel, voir families.free_tier_extra_modules et AdminController). */
    public static function freeModulesForFamily(int $familyId): array
    {
        $row = Database::fetch('SELECT free_tier_extra_modules FROM families WHERE id=?', [$familyId]);
        $extra = array_values(array_filter(array_map('trim', explode(',', $row['free_tier_extra_modules'] ?? ''))));
        return array_values(array_unique(array_merge(self::freeModules(), $extra)));
    }

    /** Remplace la liste des modules "offre gratuite" propres à cette famille (en plus de la
     *  liste globale) — voir AdminController::updateFamilyFreeTierOverrides(). */
    public static function setFreeTierExtraModules(int $familyId, array $modules): void
    {
        Database::execute('UPDATE families SET free_tier_extra_modules=? WHERE id=?', [implode(',', $modules) ?: null, $familyId]);
    }

    /** Quotas de stockage "offre gratuite" propres à cette famille (NULL = pas d'override, les
     *  réglages globaux storage_family_quota_free_gb/storage_personal_quota_free_gb
     *  s'appliquent — voir App\Core\StorageQuota). */
    public static function setFreeTierStorageOverrides(int $familyId, ?int $familyGb, ?int $personalGb): void
    {
        Database::execute(
            'UPDATE families SET free_tier_family_storage_gb=?, free_tier_personal_storage_gb=? WHERE id=?',
            [$familyGb, $personalGb, $familyId]
        );
    }

    /** Même logique que isEntitled() mais sans dépendre d'un module précis — utilisé partout où
     *  il faut juste savoir "cette famille est-elle en essai/abonnement actif ?" (ex. quota de
     *  stockage réduit en offre gratuite, voir App\Core\StorageQuota). */
    public static function isPremium(int $familyId): bool
    {
        if (!self::billingEnabled()) return true;

        $sub = self::getByFamily($familyId);
        if (!$sub) return false;

        $now = new \DateTime();
        if ($sub['status'] === 'trialing' && $sub['trial_ends_at'] && new \DateTime($sub['trial_ends_at']) > $now) return true;
        if ($sub['status'] === 'active') return true;

        // Échec de renouvellement sur un abonnement qui était actif : accès premium maintenu
        // jusqu'à accessCutoff() (sub_renewal_grace_days après l'échec), le temps de régulariser
        // le paiement — jamais pour un essai qui se termine normalement (lapsed_from_active=0,
        // accessCutoff() renvoie alors immédiatement grace_started_at, donc toujours dépassé).
        if (in_array($sub['status'], ['past_due', 'canceled'], true) && $sub['grace_started_at'] && $now < self::accessCutoff($sub)) {
            return true;
        }

        // Jours offerts par parrainage (voir grantReferralBonusDays()) : un accès garanti qui
        // s'ajoute à l'accès normal plutôt que de s'y substituer, donc vérifié en dernier,
        // quel que soit le statut réel de l'abonnement (actif, en essai, gratuit, en défaut...).
        if ($sub['bonus_access_until'] && $now < new \DateTime($sub['bonus_access_until'])) {
            return true;
        }

        return false;
    }

    /** Familles actuellement en défaut de paiement (essai non converti ou paiement échoué),
     *  données pas encore purgées — traitées par cron.php pour les relances puis la purge
     *  définitive une fois grace_ends_at dépassé. */
    public static function getLapsed(): array
    {
        return Database::fetchAll(
            "SELECT fs.*, f.name as family_name FROM family_subscriptions fs JOIN families f ON f.id=fs.family_id
             WHERE fs.status IN ('past_due','canceled') AND fs.grace_ends_at IS NOT NULL AND fs.data_purged_at IS NULL"
        );
    }

    /** Essais dont la fin approche (sub_trial_ending_soon_days avant trial_ends_at), pas encore
     *  prévenus — alimente l'email + la notification push + le bandeau "votre essai se termine
     *  bientôt" (voir cron.php::processTrialEndingSoon()). */
    public static function getTrialEndingSoon(): array
    {
        $days = (int)(AppSetting::get('sub_trial_ending_soon_days') ?? '3');
        return Database::fetchAll(
            "SELECT fs.*, f.name as family_name FROM family_subscriptions fs JOIN families f ON f.id=fs.family_id
             WHERE fs.status='trialing' AND fs.trial_ends_at IS NOT NULL
               AND fs.trial_ends_at BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL ? DAY)
               AND fs.reminder_trial_ending_sent_at IS NULL",
            [$days]
        );
    }

    /** "midpoint" envoie en réalité une relance chaque semaine jusqu'à grace_ends_at (demandé :
     *  "un mail par semaine"), pas une seule fois à mi-parcours — reminder_midpoint_sent_at est
     *  réinterprété comme "dernier envoi de cette relance hebdomadaire" plutôt que comme un
     *  indicateur d'envoi unique, pour ne pas ajouter une colonne de plus pour la même donnée. */
    public static function markReminderSent(int $familyId, string $stage): void
    {
        $col = match ($stage) {
            'trial_ending'   => 'reminder_trial_ending_sent_at',
            'payment_failed' => 'reminder_payment_failed_sent_at',
            'downgrade'      => 'reminder_downgrade_sent_at',
            'midpoint'     => 'reminder_midpoint_sent_at',
            'final'        => 'reminder_final_sent_at',
            default        => null,
        };
        if (!$col) return;
        Database::execute("UPDATE family_subscriptions SET `$col`=NOW() WHERE family_id=?", [$familyId]);
    }

    /** Alerte de facturation à afficher pour CETTE famille (bandeau persistant, voir
     *  layout.php) — null si rien à signaler. Lecture seule, n'écrit jamais reminder_*_sent_at
     *  (ça reste le rôle du cron, pour que le bandeau n'influence jamais la cadence des emails). */
    public static function getBillingAlert(int $familyId): ?array
    {
        if (!self::billingEnabled()) return null;
        $sub = self::getByFamily($familyId);
        if (!$sub) return null;

        if ($sub['status'] === 'trialing' && $sub['trial_ends_at']) {
            $daysLeft = (int)ceil((strtotime($sub['trial_ends_at']) - time()) / 86400);
            $soonDays = (int)(AppSetting::get('sub_trial_ending_soon_days') ?? '3');
            if ($daysLeft >= 0 && $daysLeft <= $soonDays) {
                return [
                    'type' => 'trial_ending',
                    'message' => $daysLeft <= 0
                        ? "Votre essai gratuit se termine aujourd'hui — une carte enregistrée sera débitée sauf résiliation."
                        : "Votre essai gratuit se termine dans $daysLeft jour" . ($daysLeft > 1 ? 's' : '') . ".",
                ];
            }
            return null;
        }

        if (in_array($sub['status'], ['past_due', 'canceled'], true) && $sub['grace_ends_at'] && !$sub['data_purged_at']) {
            $cutoff = self::accessCutoff($sub);
            $now = new \DateTime();
            if ($now < $cutoff) {
                // Échec de renouvellement, accès premium encore maintenu — distinct du message
                // "modules bloqués" ci-dessous, qui ne s'applique qu'après accessCutoff().
                $daysLeft = max(0, (int)ceil(($cutoff->getTimestamp() - time()) / 86400));
                return [
                    'type' => 'payment_failed',
                    'message' => "Échec de votre dernier paiement — régularisez sous $daysLeft jour" . ($daysLeft > 1 ? 's' : '')
                        . " (avant le " . $cutoff->format('d/m/Y') . ") pour garder l'accès Premium sans interruption.",
                ];
            }
            $daysLeft = max(0, (int)ceil((strtotime($sub['grace_ends_at']) - time()) / 86400));
            return [
                'type' => 'grace',
                'message' => "Modules Premium bloqués : réabonnez-vous avant le "
                    . (new \DateTime($sub['grace_ends_at']))->format('d/m/Y')
                    . " ($daysLeft jour" . ($daysLeft > 1 ? 's' : '') . ") pour retrouver vos données telles quelles, sinon elles seront supprimées définitivement.",
            ];
        }

        return null;
    }

    public static function markDataPurged(int $familyId): void
    {
        Database::execute('UPDATE family_subscriptions SET data_purged_at=NOW() WHERE family_id=?', [$familyId]);
    }

    public static function status(int $familyId): array
    {
        $sub = self::getByFamily($familyId);
        return [
            'billing_enabled' => self::billingEnabled(),
            'subscription'    => $sub,
        ];
    }
}
