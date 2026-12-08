<?php

namespace App\Modules\Household\Services;

use App\Modules\Ledger\Models\Transaction;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Shared\Support\Format;
use App\Modules\Shared\Support\Installed;
use App\Modules\Shared\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transaction hooks of the month-end settlement:
 *  - who paid, by default, in a space where each member pays from their own
 *    money ("payer_default" = member): the usual payer of the recurring
 *    expense, or else the person who records it ("joint account" stays a
 *    choice);
 *  - a closed month is locked: none of its transactions can be added,
 *    changed, deleted or restored until the month is reopened.
 */
class SettlementGuard
{
    /** @var array<int, string> workspace id => default payer */
    private static array $payers = [];

    public static function creating(Transaction $tx): void
    {
        if (! Installed::settlement() || $tx->type !== Transaction::EXPENSE || array_key_exists('paid_by', $tx->getAttributes())) {
            return;
        }
        // The usual payer of a recurring expense applies whatever the default
        // (auto-pay and confirmed bills would otherwise have no payer).
        $usual = $tx->recurring_rule_id
            ? RecurringRule::query()->withoutGlobalScopes()->whereKey($tx->recurring_rule_id)->value('paid_by')
            : null;
        if ($usual === null && self::payerDefault((int) $tx->workspace_id) !== 'member') {
            return;
        }
        $payer = $usual ?? $tx->created_by;
        if ($payer !== null && DB::table('workspace_members')->where('workspace_id', $tx->workspace_id)->where('user_id', $payer)->exists()) {
            $tx->paid_by = $payer;
        }
    }

    public static function saving(Transaction $tx): void
    {
        $dates = [$tx->occurred_on?->toDateString()];
        if ($tx->exists) {
            $dates[] = substr((string) $tx->getRawOriginal('occurred_on'), 0, 10);
        }
        self::assertOpen($tx, $dates);
    }

    public static function deleting(Transaction $tx): void
    {
        self::assertOpen($tx, [substr((string) $tx->getRawOriginal('occurred_on'), 0, 10)]);
    }

    public static function restoring(Transaction $tx): void
    {
        self::assertOpen($tx, [$tx->occurred_on?->toDateString()]);
    }

    /** @param  list<?string>  $dates */
    private static function assertOpen(Transaction $tx, array $dates): void
    {
        $workspaceId = $tx->workspace_id ?: (app(CurrentWorkspace::class)->has() ? app(CurrentWorkspace::class)->id() : null);
        if (! $workspaceId || ! Installed::settlement()) {
            return;
        }
        foreach (array_unique(array_filter($dates)) as $date) {
            if (MonthSettlementService::isLocked((int) $workspaceId, $date)) {
                throw ValidationException::withMessages(['occurred_on' => __('household.settlement.locked', ['month' => Format::month(substr($date, 0, 7).'-01')])]);
            }
        }
    }

    private static function payerDefault(int $workspaceId): string
    {
        $row = DB::table('workspaces')->where('id', $workspaceId)->first(['type', 'payer_default']);

        return $row && $row->type !== 'personal' ? (string) $row->payer_default : 'joint';
    }
}
