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

    /** Savings circles (tontine, ristourne). */
    public static function circles(): bool
    {
        return self::$cache['circles'] ??= Schema::hasTable('circles') && Schema::hasTable('circle_movements');
    }

    /** Recurring items to confirm in one tap. */
    public static function askConfirm(): bool
    {
        return self::$cache['ask_confirm'] ??= Schema::hasColumn('recurring_rules', 'ask_confirm');
    }

    /** Deleted accounts kept 30 days. */
    public static function accountRestore(): bool
    {
        return self::$cache['account_restore'] ??= Schema::hasColumn('users', 'deletion_requested_at');
    }

    public static function forget(): void
    {
        self::$cache = [];
    }
}
