<?php

namespace App\Modules\Shared\Support;

use Illuminate\Support\Facades\Schema;

/**
 * A deployment can put the code online before the database is migrated
 * (the SQL file is run by hand in phpMyAdmin). Each feature added by a
 * later migration checks here first and stays hidden until its tables and
 * columns exist, so nothing breaks in between. Checked once per process.
 */
final class Installed
{
    /** @var array<string, bool> */
    private static array $cache = [];

    /** Net worth (assets and their monthly values). */
    public static function netWorth(): bool
    {
        return self::$cache['net_worth'] ??= Schema::hasTable('assets') && Schema::hasTable('asset_values');
    }

    /** Bank reconciliations. */
    public static function reconciliation(): bool
    {
        return self::$cache['reconciliation'] ??= self::netWorth() && Schema::hasTable('reconciliations');
    }

    /** Household split rule, "paid by" on transactions, settlements. */
    public static function split(): bool
    {
        return self::$cache['split'] ??= Schema::hasTable('split_shares') && Schema::hasTable('household_settlements')
            && Schema::hasColumn('transactions', 'paid_by') && Schema::hasColumn('workspaces', 'split_mode');
    }

    /** Debt types, rates, minimums, planned repayments, interest of repayments. */
    public static function debtPlans(): bool
    {
        return self::$cache['debt_plans'] ??= Schema::hasTable('debts') && Schema::hasTable('debt_schedules')
            && Schema::hasColumn('debts', 'interest_rate') && Schema::hasColumn('debt_payments', 'interest');
    }

    /** Manual exchange rate of a workspace (currencies without an ECB rate). */
    public static function manualRate(): bool
    {
        return self::$cache['manual_rate'] ??= Schema::hasColumn('workspaces', 'manual_rate');
    }

    public static function forget(): void
    {
        self::$cache = [];
    }
}
