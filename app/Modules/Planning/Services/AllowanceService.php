<?php

namespace App\Modules\Planning\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Planning\Models\AllowanceLink;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Planning\Notifications\AllowanceProposed;
use App\Modules\Shared\Tenancy\CurrentWorkspace;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Household allowance ↔ personal income.
 *
 * A household expense line "personal allowance" for one member (category +
 * member) can be mirrored in that member's personal workspace as an income
 * source. Consent first: a link starts as a *proposal*; nothing is written
 * in a personal workspace until the member accepts it from their own
 * account, choosing which personal space receives it and, when the
 * currencies differ, the exchange rate. The member can decline or unlink
 * at any time. Amounts are converted with the stored rate (half-up cents).
 */
class AllowanceService
{
    private static bool $syncing = false;

    public function __construct(private PlanningService $planning) {}

    /**
     * Proposes a link. Only the member themself, or an owner/admin of the
     * household, may propose. No row is written in any personal workspace.
     */
    public function propose(Workspace $household, Category $category, User $member, User $by): AllowanceLink
    {
        if ($household->type === 'personal' || $category->workspace_id !== $household->id || $category->kind !== 'expense' || ! $member->isMemberOf($household)) {
            throw ValidationException::withMessages(['member' => __('allowance.errors.invalid')]);
        }
        if ($by->id !== $member->id && ! in_array($by->roleIn($household), [WorkspaceMember::OWNER, WorkspaceMember::ADMIN], true)) {
            throw new AuthorizationException(__('allowance.errors.not_allowed'));
        }

        $link = AllowanceLink::query()->where('workspace_id', $household->id)
            ->where('category_id', $category->id)->where('member_id', $member->id)->first();
        if ($link && $link->status !== AllowanceLink::DECLINED) {
            return $link;
        }

        $link ??= new AllowanceLink(['workspace_id' => $household->id, 'category_id' => $category->id, 'member_id' => $member->id]);
        $link->fill(['status' => AllowanceLink::PENDING, 'proposed_by' => $by->id, 'accepted_at' => null, 'exchange_rate' => '1.000000'])->save();

        if ($by->id !== $member->id) {
            $member->notify(new AllowanceProposed($link, $household, $by));
        }

        return $link;
    }

    /**
     * The member accepts, from their own account, into one of their own
     * personal workspaces. A rate is required when the currencies differ.
     */
    public function accept(AllowanceLink $link, User $member, Workspace $personal, ?string $rate): AllowanceLink
    {
        if ($link->member_id !== $member->id) {
            throw new AuthorizationException;
        }
        if ($link->status !== AllowanceLink::PENDING) {
            throw ValidationException::withMessages(['link' => __('allowance.errors.not_pending')]);
        }
        if ($personal->type !== 'personal' || $personal->owner_id !== $member->id) {
            throw ValidationException::withMessages(['personal' => __('allowance.errors.personal_only')]);
        }
        $household = Workspace::query()->findOrFail($link->workspace_id);
        $rate = $this->validRate($household, $personal, $rate);

        return DB::transaction(function () use ($link, $household, $personal, $member, $rate) {
            $source = app(CurrentWorkspace::class)->runAs($personal, fn () => IncomeSource::create([
                'name' => __('allowance.source_name', ['household' => $household->name], $member->preferredLocale()),
                'member_id' => $member->id,
                'frequency' => 'monthly',
                'active' => true,
            ]));

            $link->forceFill([
                'status' => AllowanceLink::ACTIVE,
                'accepted_at' => now(),
                'personal_workspace_id' => $personal->id,
                'income_source_id' => $source->id,
                'exchange_rate' => $rate,
            ])->save();

            // Existing allowance entries and payments from this month on are mirrored now.
            $this->resyncFrom($link, CarbonImmutable::now()->startOfMonth(), withPayments: true);

            return $link;
        });
    }

    public function decline(AllowanceLink $link, User $member): void
    {
        if ($link->member_id !== $member->id) {
            throw new AuthorizationException;
        }
        $link->forceFill(['status' => AllowanceLink::DECLINED])->save();
    }

    /**
     * New rate: planned entries from the current month on are re-synced.
     * Past months and recorded payments keep their converted amounts.
     */
    public function updateRate(AllowanceLink $link, string $rate): void
    {
        $household = Workspace::query()->findOrFail($link->workspace_id);
        $personal = Workspace::query()->findOrFail($link->personal_workspace_id);
        $link->forceFill(['exchange_rate' => $this->validRate($household, $personal, $rate)])->save();
        $this->resyncFrom($link, CarbonImmutable::now()->startOfMonth(), withPayments: false);
    }

    public function unlink(AllowanceLink $link): void
    {
        $link->delete();
    }

    /** Every month from the chosen month on (a recurring item): the default for an allowance. */
    public const SCOPE_RECURRING = 'recurring';

    /**
     * Planned allowance for a member for the months covered by $scope, or every
     * month from $month on (recurring).
     */
    public function setPlanned(AllowanceLink $link, CarbonImmutable $month, string $amount, string $scope, ?User $by = null): void
    {
        if ($scope === self::SCOPE_RECURRING) {
            $this->planRecurring($link, $month, $amount, $by);

            return;
        }
        $household = Workspace::query()->findOrFail($link->workspace_id);
        $category = Category::query()->withoutGlobalScope('workspace')->findOrFail($link->category_id);

        DB::transaction(function () use ($household, $category, $link, $month, $amount, $scope, $by) {
            foreach ($this->planning->monthsForScope($month, $scope) as $m) {
                $this->planning->assertWithinTimeline($household, $m);
                app(CurrentWorkspace::class)->runAs($household, fn () => $this->planning->writeManual($household, PlanEntry::EXPENSE, $category, $m, $amount, $by, 'manual', memberId: $link->member_id));
            }
        });
    }

    /**
     * The allowance repeats every month from $month on: a recurring item on the
     * household line (category + member); its entries are mirrored into the
     * member's linked income like any other planned amount. An existing item
     * changes its amount from $month on (earlier months unchanged).
     */
    public function planRecurring(AllowanceLink $link, CarbonImmutable $month, string $amount, ?User $by = null): ?RecurringRule
    {
        $household = Workspace::query()->findOrFail($link->workspace_id);
        $month = $month->startOfMonth()->max($household->startMonth());
        $generator = app(RecurringGenerator::class);

        return DB::transaction(fn () => app(CurrentWorkspace::class)->runAs($household, function () use ($link, $household, $month, $amount, $by, $generator) {
            $existing = $this->recurringRule($link, $month);
            if ($existing) {
                if (BigDecimal::of($amount)->isZero()) {
                    // 0 from this month: the item stops.
                    $existing->update(['end_date' => $month->subDay()->max($existing->anchor_date)->toDateString()]);
                    $generator->deleteFuture($existing, $month);

                    return null;
                }

                return $generator->changeFrom($existing, $month, $amount);
            }
            if (BigDecimal::of($amount)->isZero()) {
                return null;
            }
            $rule = new RecurringRule([
                'kind' => PlanEntry::EXPENSE,
                'category_id' => $link->category_id,
                'member_id' => $link->member_id,
                'amount' => $amount,
                'frequency' => 'monthly',
                'interval' => 1,
                'anchor_date' => $month->toDateString(),
                'created_by' => $by?->id,
            ]);
            $rule->workspace_id = $household->id;
            // The amounts planned by hand on that line are replaced (no double counting).
            $conflicts = $generator->manualConflicts($rule);
            $rule->save();
            $generator->replaceManual($rule, $conflicts, $by);
            $generator->generate($rule);

            return $rule;
        }));
    }

    /**
     * "Extend monthly" for an allowance planned only up to some month (e.g. the
     * old "this month and the following months of the year"): from the month
     * after the last planned one, with its amount, every month.
     */
    public function extendMonthly(AllowanceLink $link, ?User $by = null): ?RecurringRule
    {
        $last = PlanEntry::query()->withoutGlobalScope('workspace')->where('workspace_id', $link->workspace_id)
            ->where('kind', PlanEntry::EXPENSE)->where('category_id', $link->category_id)->where('member_id', $link->member_id)
            ->where('amount', '>', 0)->orderByDesc('month')->first();
        if (! $last) {
            return null;
        }
        $from = $last->month->startOfMonth()->addMonth()->max(CarbonImmutable::now()->startOfMonth());

        return $this->planRecurring($link, $from, (string) $last->amount, $by);
    }

    /** The recurring item planning this allowance (still running at $month), if any. */
    public function recurringRule(AllowanceLink $link, ?CarbonImmutable $month = null): ?RecurringRule
    {
        $month ??= CarbonImmutable::now()->startOfMonth();

        return RecurringRule::query()->withoutGlobalScopes()->where('workspace_id', $link->workspace_id)
            ->where('kind', PlanEntry::EXPENSE)->where('category_id', $link->category_id)->where('member_id', $link->member_id)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $month->toDateString()))
            ->orderByDesc('anchor_date')->first();
    }

    // ---- Conversion ---------------------------------------------------------

    /** Household amount → personal currency. */
    public static function toPersonal(string $amount, string $rate): string
    {
        return (string) BigDecimal::of($amount)->multipliedBy($rate)->toScale(2, RoundingMode::HALF_UP);
    }

    /** Personal amount → household currency. */
    public static function toHousehold(string $amount, string $rate): string
    {
        return (string) BigDecimal::of($amount)->dividedBy($rate, 2, RoundingMode::HALF_UP);
    }

    private function validRate(Workspace $household, Workspace $personal, ?string $rate): string
    {
        if ($household->currency === $personal->currency) {
            return '1.000000';
        }
        $clean = str_replace([' ', "\u{00A0}", ','], ['', '', '.'], trim((string) $rate));
        if (! preg_match('/^\d{1,12}(\.\d{1,12})?$/', $clean) || BigDecimal::of($clean)->isZero()) {
            throw ValidationException::withMessages(['exchange_rate' => __('allowance.errors.rate')]);
        }

        // 10 decimals: a weak currency (1 CDF = 0.0003508772 USD) still converts to the exact cent.
        return (string) BigDecimal::of($clean)->toScale(10, RoundingMode::HALF_UP);
    }

    private function resyncFrom(AllowanceLink $link, CarbonImmutable $from, bool $withPayments): void
    {
        PlanEntry::query()->withoutGlobalScope('workspace')->where('workspace_id', $link->workspace_id)
            ->where('category_id', $link->category_id)->where('member_id', $link->member_id)->whereDate('month', '>=', $from->toDateString())
            ->get()->each(fn ($e) => $this->entrySaved($e));
        if ($withPayments) {
            Transaction::query()->withoutGlobalScope('workspace')->where('workspace_id', $link->workspace_id)
                ->where('type', 'expense')->where('category_id', $link->category_id)->where('member_id', $link->member_id)
                ->whereDate('occurred_on', '>=', $from->toDateString())->get()->each(fn ($t) => $this->transactionSaved($t));
        }
    }

    // ---- Synchronisation (called by model observers) ----------------------

    public function entrySaved(PlanEntry $entry): void
    {
        if (self::$syncing) {
            return;
        }

        if ($link = $this->linkForHouseholdEntry($entry)) {
            $personal = Workspace::query()->find($link->personal_workspace_id);
            $source = IncomeSource::query()->withoutGlobalScope('workspace')->find($link->income_source_id);
            if (! $personal || ! $source || $entry->month->lt($personal->startMonth())) {
                return;
            }
            $amount = self::toPersonal((string) $entry->amount, (string) $link->exchange_rate);
            $this->guarded(function () use ($personal, $source, $entry, $amount) {
                $mirror = app(CurrentWorkspace::class)->runAs($personal, fn () => $this->planning->writeManual($personal, PlanEntry::INCOME, $source, $entry->month, $amount, null, 'manual'));
                $this->crossLink($entry, $mirror);
            });

            return;
        }

        if ($link = $this->linkForPersonalEntry($entry)) {
            $household = Workspace::query()->find($link->workspace_id);
            $category = Category::query()->withoutGlobalScope('workspace')->find($link->category_id);
            if (! $household || ! $category || $entry->month->lt($household->startMonth())) {
                return;
            }
            $amount = self::toHousehold((string) $entry->amount, (string) $link->exchange_rate);
            $this->guarded(function () use ($household, $category, $link, $entry, $amount) {
                $mirror = app(CurrentWorkspace::class)->runAs($household, fn () => $this->planning->writeManual($household, PlanEntry::EXPENSE, $category, $entry->month, $amount, null, 'manual', memberId: $link->member_id));
                $this->crossLink($entry, $mirror);
            });
        }
    }

    public function entryDeleted(PlanEntry $entry): void
    {
        if (self::$syncing || ! $entry->linked_entry_id) {
            return;
        }
        $this->guarded(function () use ($entry) {
            $mirror = PlanEntry::query()->withoutGlobalScope('workspace')->find($entry->linked_entry_id);
            if ($mirror) {
                $ws = Workspace::query()->find($mirror->workspace_id);
                app(CurrentWorkspace::class)->runAs($ws, fn () => $mirror->delete());
            }
        });
    }

    public function transactionSaved(Transaction $tx): void
    {
        if (self::$syncing || $tx->trashed()) {
            return;
        }

        if ($tx->type === Transaction::EXPENSE && ($link = $this->linkForHouseholdTransaction($tx))) {
            $personal = Workspace::query()->find($link->personal_workspace_id);
            if (! $personal || $tx->occurred_on->lt($personal->startMonth())) {
                return;
            }
            $this->guarded(function () use ($tx, $personal, $link) {
                app(CurrentWorkspace::class)->runAs($personal, function () use ($tx, $personal, $link) {
                    $mirror = Transaction::withTrashed()->withoutGlobalScope('workspace')->where('workspace_id', $personal->id)
                        ->where('linked_transaction_id', $tx->id)->first() ?? new Transaction;
                    $mirror->fill([
                        'type' => Transaction::INCOME,
                        'amount' => self::toPersonal((string) $tx->amount, (string) $link->exchange_rate),
                        'occurred_on' => $tx->occurred_on->toDateString(),
                        'member_id' => $link->member_id,
                        'description' => IncomeSource::query()->withoutGlobalScope('workspace')->whereKey($link->income_source_id)->value('name'),
                        'plan_entry_id' => $this->personalEntryId($link, $tx->occurred_on),
                    ]);
                    $mirror->workspace_id = $personal->id;
                    $mirror->linked_transaction_id = $tx->id;
                    if ($mirror->trashed()) {
                        $mirror->restore();
                    }
                    $mirror->save();
                    $tx->forceFill(['linked_transaction_id' => $mirror->id])->saveQuietly();
                });
            });

            return;
        }

        // The mirror was edited in the personal space: update the household payment.
        if ($tx->type === Transaction::INCOME && $tx->linked_transaction_id && ($link = $this->linkForPersonalMirror($tx))) {
            $this->guarded(function () use ($tx, $link) {
                $source = Transaction::withTrashed()->withoutGlobalScope('workspace')->find($tx->linked_transaction_id);
                if ($source) {
                    $ws = Workspace::query()->find($source->workspace_id);
                    app(CurrentWorkspace::class)->runAs($ws, function () use ($source, $tx, $link) {
                        $source->forceFill([
                            'amount' => self::toHousehold((string) $tx->amount, (string) $link->exchange_rate),
                            'occurred_on' => $tx->occurred_on->toDateString(),
                        ])->save();
                    });
                }
            });

            return;
        }

        // A household payment that no longer matches a link loses its mirror.
        if ($tx->linked_transaction_id && $tx->type === Transaction::EXPENSE) {
            $this->transactionDeleted($tx, force: true);
            $tx->forceFill(['linked_transaction_id' => null])->saveQuietly();
        }
    }

    public function transactionDeleted(Transaction $tx, bool $force = false): void
    {
        if ((self::$syncing && ! $force) || ! $tx->linked_transaction_id) {
            return;
        }
        $this->guarded(function () use ($tx) {
            $other = Transaction::query()->withoutGlobalScope('workspace')->find($tx->linked_transaction_id);
            if ($other) {
                $ws = Workspace::query()->find($other->workspace_id);
                app(CurrentWorkspace::class)->runAs($ws, fn () => $other->delete());
            }
        });
    }

    public function transactionRestored(Transaction $tx): void
    {
        if (self::$syncing || ! $tx->linked_transaction_id) {
            return;
        }
        $this->guarded(function () use ($tx) {
            $other = Transaction::onlyTrashed()->withoutGlobalScope('workspace')->find($tx->linked_transaction_id);
            if ($other) {
                $ws = Workspace::query()->find($other->workspace_id);
                app(CurrentWorkspace::class)->runAs($ws, fn () => $other->restore());
            }
        });
    }

    // ---- Helpers -----------------------------------------------------------

    private function guarded(callable $callback): void
    {
        self::$syncing = true;
        try {
            $callback();
        } finally {
            self::$syncing = false;
        }
    }

    private function crossLink(PlanEntry $a, PlanEntry $b): void
    {
        $a->forceFill(['linked_entry_id' => $b->id])->saveQuietly();
        $b->forceFill(['linked_entry_id' => $a->id])->saveQuietly();
    }

    private function active()
    {
        return AllowanceLink::query()->where('status', AllowanceLink::ACTIVE);
    }

    private function linkForHouseholdEntry(PlanEntry $entry): ?AllowanceLink
    {
        if ($entry->kind !== PlanEntry::EXPENSE || ! $entry->member_id || ! $entry->category_id) {
            return null;
        }

        return $this->active()->where('workspace_id', $entry->workspace_id)
            ->where('category_id', $entry->category_id)->where('member_id', $entry->member_id)->first();
    }

    private function linkForPersonalEntry(PlanEntry $entry): ?AllowanceLink
    {
        if ($entry->kind !== PlanEntry::INCOME || ! $entry->income_source_id) {
            return null;
        }

        return $this->active()->where('personal_workspace_id', $entry->workspace_id)
            ->where('income_source_id', $entry->income_source_id)->first();
    }

    private function linkForHouseholdTransaction(Transaction $tx): ?AllowanceLink
    {
        if (! $tx->member_id || ! $tx->category_id) {
            return null;
        }
        $root = Category::query()->withoutGlobalScope('workspace')->whereKey($tx->category_id)->value('parent_id') ?? $tx->category_id;

        return $this->active()->where('workspace_id', $tx->workspace_id)
            ->where('category_id', $root)->where('member_id', $tx->member_id)->first();
    }

    private function linkForPersonalMirror(Transaction $tx): ?AllowanceLink
    {
        $source = Transaction::withTrashed()->withoutGlobalScope('workspace')->find($tx->linked_transaction_id);
        if (! $source) {
            return null;
        }

        return $this->active()->where('personal_workspace_id', $tx->workspace_id)->where('workspace_id', $source->workspace_id)->first();
    }

    private function personalEntryId(AllowanceLink $link, CarbonImmutable $date): ?int
    {
        return PlanEntry::query()->withoutGlobalScope('workspace')->where('workspace_id', $link->personal_workspace_id)
            ->where('income_source_id', $link->income_source_id)->whereDate('month', $date->startOfMonth()->toDateString())->value('id');
    }
}
