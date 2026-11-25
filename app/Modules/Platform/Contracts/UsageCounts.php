<?php

namespace App\Modules\Platform\Contracts;

use Carbon\CarbonImmutable;

/**
 * Usage of the financial features for the admin statistics, as plain counts.
 * Implemented by the financial side (Insights), so the admin module never
 * reads a financial table: it only receives integers. No amount, name,
 * description or per-user detail ever crosses this boundary.
 */
interface UsageCounts
{
    /**
     * Records created since $from (and, for states, reached since $from).
     *
     * @return array<string, int> keys: transactions, auto_payments, plan_lines, recurring_rules,
     *                            goals_created, goals_completed, projects, scenarios_created,
     *                            scenarios_applied, imports, allowance_proposed, allowance_accepted
     */
    public function usage(CarbonImmutable $from): array;

    /**
     * Among the people active since $since, how many belong to a space that
     * uses each feature.
     *
     * @return array<string, int> keys: goals, whatif, import, recurring, auto_payment
     */
    public function adoption(CarbonImmutable $since): array;
}
