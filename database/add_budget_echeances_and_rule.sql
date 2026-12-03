-- Échéance de fin de prélèvement pour une charge récurrente (ex. fin d'un crédit, d'un
-- abonnement à durée déterminée) : une fois passée, la charge arrête de compter dans les totaux
-- (voir Budget::getRecurringSummary()/getChartData()/getRecurringByAccount()/
-- getBudgetRuleExpenses(), toutes filtrées sur "end_date IS NULL OR end_date >= CURDATE()")
-- sans que personne ait besoin de penser à la désactiver manuellement.
ALTER TABLE budget_recurring ADD COLUMN IF NOT EXISTS end_date DATE NULL DEFAULT NULL;

-- Classification 50/30/20 (besoins/envies/épargne) par catégorie — voir
-- Budget::getBudgetRuleExpenses(). Défaut 'needs' : une catégorie non reclassée ne doit jamais
-- disparaître silencieusement du calcul, elle tombe dans le bucket le plus prudent.
ALTER TABLE budget_categories ADD COLUMN IF NOT EXISTS budget_type ENUM('needs','wants','savings') NOT NULL DEFAULT 'needs';
