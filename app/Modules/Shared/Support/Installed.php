<?php

namespace App\Modules\Shared\Support;

use Closure;
use Illuminate\Support\Facades\Cache;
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
        return self::check('net_worth', fn () => Schema::hasTable('assets') && Schema::hasTable('asset_values'));
    }

    /** Bank reconciliations. */
    public static function reconciliation(): bool
    {
        return self::check('reconciliation', fn () => self::netWorth() && Schema::hasTable('reconciliations'));
    }

    /** Household split rule, "paid by" on transactions, settlements. */
    public static function split(): bool
    {
        return self::check('split', fn () => Schema::hasTable('split_shares') && Schema::hasTable('household_settlements')
            && Schema::hasColumn('transactions', 'paid_by') && Schema::hasColumn('workspaces', 'split_mode'));
    }

    /** Month-end settlement: closed months, family cash box, equal-parts lines, usual payer. */
    public static function settlement(): bool
    {
        return self::check('settlement', fn () => self::split() && Schema::hasTable('month_settlements') && Schema::hasColumn('categories', 'equal_parts'));
    }

    /** Debt types, rates, minimums, planned repayments, interest of repayments. */
    public static function debtPlans(): bool
    {
        return self::check('debt_plans', fn () => Schema::hasTable('debts') && Schema::hasTable('debt_schedules')
            && Schema::hasColumn('debts', 'interest_rate') && Schema::hasColumn('debt_payments', 'interest'));
    }

    /** Manual exchange rate of a workspace (currencies without an ECB rate). */
    public static function manualRate(): bool
    {
        return self::check('manual_rate', fn () => Schema::hasColumn('workspaces', 'manual_rate'));
    }

    /** Savings circles (tontine, ristourne). */
    public static function circles(): bool
    {
        return self::check('circles', fn () => Schema::hasTable('circles') && Schema::hasTable('circle_movements'));
    }

    /** Recurring items to confirm in one tap. */
    public static function askConfirm(): bool
    {
        return self::check('ask_confirm', fn () => Schema::hasColumn('recurring_rules', 'ask_confirm'));
    }

    /** Fixed expenses marked "not paid". */
    public static function unpaid(): bool
    {
        return self::check('unpaid', fn () => Schema::hasColumn('plan_entries', 'unpaid_at') && Schema::hasColumn('plan_entries', 'settled_by'));
    }

    /** Who was in a shared space, and when. */
    public static function memberPeriods(): bool
    {
        return self::check('member_periods', fn () => Schema::hasTable('member_periods'));
    }

    /** Versions put online. */
    public static function deployments(): bool
    {
        return self::check('deployments', fn () => Schema::hasTable('deployments'));
    }

    /** Offline mode: transactions remember the id the device gave them. */
    public static function offlineSync(): bool
    {
        return self::check('offline_sync', fn () => Schema::hasColumn('transactions', 'client_uuid'));
    }

    /** Deleted accounts kept 30 days. */
    public static function accountRestore(): bool
    {
        return self::check('account_restore', fn () => Schema::hasColumn('users', 'deletion_requested_at'));
    }

    /**
     * Once installed a feature stays installed: in production the "yes" is kept
     * in a file, so pages do not inspect the database structure every time.
     */
    private static function check(string $key, Closure $test): bool
    {
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }
        $remember = app()->isProduction();
        if ($remember && Cache::store('file')->get('installed.'.$key) === true) {
            return self::$cache[$key] = true;
        }
        $installed = (bool) $test();
        if ($remember && $installed) {
            Cache::store('file')->forever('installed.'.$key, true);
        }

        return self::$cache[$key] = $installed;
    }

    public static function forget(): void
    {
        self::$cache = [];
    }
}
