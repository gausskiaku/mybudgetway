<?php

namespace App\Modules\Planning\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Planning\Models\AllowanceLink;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Shared\Tenancy\CurrentWorkspace;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Services\WorkspaceService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Household allowance ↔ personal income.
 *
 * A household expense line "personal allowance" for one member (category +
 * member) is mirrored in that member's personal workspace as an income
 * source: planned amounts and actual payments are kept in sync both ways.
 * Only the member (the only member of their personal space) sees the mirror.
 */
class AllowanceService
{
    private static bool $syncing = false;

    public function __construct(private PlanningService $planning, private WorkspaceService $workspaces) {}

    public function link(Workspace $household, Category $category, User $member): AllowanceLink
    {
        if ($household->type === 'personal' || $category->workspace_id !== $household->id || $category->kind !== 'expense' || ! $member->isMemberOf($household)) {
            throw ValidationException::withMessages(['member' => __('allowance.errors.invalid')]);
        }

        $existing = AllowanceLink::query()->where('workspace_id', $household->id)
            ->where('category_id', $category->id)->where('member_id', $member->id)->first();
        if ($existing) {
            return $existing;
        }

        $personal = $this->workspaces->ensurePersonalWorkspace($member);

        return DB::transaction(function () use ($household, $category, $member, $personal) {
            $source = app(CurrentWorkspace::class)->runAs($personal, fn () => IncomeSource::create([
                'name' => __('allowance.source_name', ['household' => $household->name], $member->preferredLocale()),
                'member_id' => $member->id,
                'frequency' => 'monthly',
                'active' => true,
            ]));

            $link = AllowanceLink::create([
                'workspace_id' => $household->id,
                'category_id' => $category->id,
                'member_id' => $member->id,
                'personal_workspace_id' => $personal->id,
                'income_source_id' => $source->id,
            ]);

            // Existing allowance entries and payments from this month on are mirrored now.
            $from = CarbonImmutable::now()->startOfMonth()->toDateString();
            PlanEntry::query()->withoutGlobalScope('workspace')->where('workspace_id', $household->id)
                ->where('category_id', $category->id)->where('member_id', $member->id)->whereDate('month', '>=', $from)
                ->get()->each(fn ($e) => $this->entrySaved($e));
            Transaction::query()->withoutGlobalScope('workspace')->where('workspace_id', $household->id)
                ->where('type', 'expense')->where('category_id', $category->id)->where('member_id', $member->id)
                ->whereDate('occurred_on', '>=', $from)->get()->each(fn ($t) => $this->transactionSaved($t));

            return $link;
        });
    }

    public function unlink(AllowanceLink $link): void
    {
        $link->delete();
    }

    /**
     * Planned allowance for a member for the months covered by $scope.
     */
    public function setPlanned(AllowanceLink $link, CarbonImmutable $month, string $amount, string $scope, ?User $by = null): void
    {
        $household = Workspace::query()->findOrFail($link->workspace_id);
        $category = Category::query()->withoutGlobalScope('workspace')->findOrFail($link->category_id);

        DB::transaction(function () use ($household, $category, $link, $month, $amount, $scope, $by) {
            foreach ($this->planning->monthsForScope($month, $scope) as $m) {
                $this->planning->assertWithinTimeline($household, $m);
                app(CurrentWorkspace::class)->runAs($household, fn () => $this->planning->writeManual($household, PlanEntry::EXPENSE, $category, $m, $amount, $by, 'manual', memberId: $link->member_id));
            }
        });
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
            $this->guarded(function () use ($personal, $source, $entry) {
                $mirror = app(CurrentWorkspace::class)->runAs($personal, fn () => $this->planning->writeManual($personal, PlanEntry::INCOME, $source, $entry->month, (string) $entry->amount, null, 'manual'));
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
            $this->guarded(function () use ($household, $category, $link, $entry) {
                $mirror = app(CurrentWorkspace::class)->runAs($household, fn () => $this->planning->writeManual($household, PlanEntry::EXPENSE, $category, $entry->month, (string) $entry->amount, null, 'manual', memberId: $link->member_id));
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
                        'amount' => (string) $tx->amount,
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
        if ($tx->type === Transaction::INCOME && $tx->linked_transaction_id && $this->isPersonalMirror($tx)) {
            $this->guarded(function () use ($tx) {
                $source = Transaction::withTrashed()->withoutGlobalScope('workspace')->find($tx->linked_transaction_id);
                if ($source) {
                    $ws = Workspace::query()->find($source->workspace_id);
                    app(CurrentWorkspace::class)->runAs($ws, function () use ($source, $tx) {
                        $source->forceFill(['amount' => (string) $tx->amount, 'occurred_on' => $tx->occurred_on->toDateString()])->save();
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

    private function linkForHouseholdEntry(PlanEntry $entry): ?AllowanceLink
    {
        if ($entry->kind !== PlanEntry::EXPENSE || ! $entry->member_id || ! $entry->category_id) {
            return null;
        }

        return AllowanceLink::query()->where('workspace_id', $entry->workspace_id)
            ->where('category_id', $entry->category_id)->where('member_id', $entry->member_id)->first();
    }

    private function linkForPersonalEntry(PlanEntry $entry): ?AllowanceLink
    {
        if ($entry->kind !== PlanEntry::INCOME || ! $entry->income_source_id) {
            return null;
        }

        return AllowanceLink::query()->where('personal_workspace_id', $entry->workspace_id)
            ->where('income_source_id', $entry->income_source_id)->first();
    }

    private function linkForHouseholdTransaction(Transaction $tx): ?AllowanceLink
    {
        if (! $tx->member_id || ! $tx->category_id) {
            return null;
        }
        $root = Category::query()->withoutGlobalScope('workspace')->whereKey($tx->category_id)->value('parent_id') ?? $tx->category_id;

        return AllowanceLink::query()->where('workspace_id', $tx->workspace_id)
            ->where('category_id', $root)->where('member_id', $tx->member_id)->first();
    }

    private function isPersonalMirror(Transaction $tx): bool
    {
        return AllowanceLink::query()->where('personal_workspace_id', $tx->workspace_id)->exists();
    }

    private function personalEntryId(AllowanceLink $link, CarbonImmutable $date): ?int
    {
        return PlanEntry::query()->withoutGlobalScope('workspace')->where('workspace_id', $link->personal_workspace_id)
            ->where('income_source_id', $link->income_source_id)->whereDate('month', $date->startOfMonth()->toDateString())->value('id');
    }
}
