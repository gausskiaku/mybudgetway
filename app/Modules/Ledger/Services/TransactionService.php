<?php

namespace App\Modules\Ledger\Services;

use App\Modules\Household\Services\MonthSettlementService;
use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Models\MerchantRule;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\MonthClosure;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Shared\Support\Dec;
use App\Modules\Shared\Support\Format;
use App\Modules\Shared\Support\Installed;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Write path for actual transactions. Planned amounts are never touched
 * here, except the status of an income line marked as received.
 */
class TransactionService
{
    /**
     * Validation rules shared by the controller and the quick-add component.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'type' => ['required', Rule::in([Transaction::INCOME, Transaction::EXPENSE])],
            'amount' => ['required', 'string', 'max:60'],
            'occurred_on' => ['required', 'date'],
            'category' => ['nullable', 'string', 'size:26'],
            'member' => ['nullable', 'string', 'max:26'],
            'paid_by' => ['nullable', 'string', 'max:26'],
            'description' => ['nullable', 'string', 'max:140'],
            'merchant' => ['nullable', 'string', 'max:80'],
            'payment_method' => ['nullable', Rule::in(Transaction::PAYMENT_METHODS)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public const CLOSED_REOPEN = 'reopen';

    public const CLOSED_REVIEW = 'review';

    /**
     * A transaction dated in a closed month: warn first. The person can
     * reopen the month, or save anyway, which marks the month for review.
     */
    public function guardClosedMonth(Workspace $workspace, string $date, ?string $choice): void
    {
        $month = CarbonImmutable::parse($date)->startOfMonth();
        // A month settled between members is locked for good: neither
        // "reopen" (which would drop its closure) nor "save anyway" applies.
        if (Installed::settlement() && MonthSettlementService::isLocked($workspace->id, $month->toDateString())) {
            throw ValidationException::withMessages(['occurred_on' => __('household.settlement.locked', ['month' => Format::month($month)])]);
        }
        $closure = MonthClosure::query()->withoutGlobalScopes()
            ->where('workspace_id', $workspace->id)->whereDate('month', $month->toDateString())->first();
        if (! $closure) {
            return;
        }
        match ($choice) {
            self::CLOSED_REOPEN => $closure->delete(),
            self::CLOSED_REVIEW => $closure->forceFill(['needs_review' => true])->save(),
            default => throw ValidationException::withMessages([
                'closed_month' => __('ledger.closed_month_warning', ['month' => Format::month($month)]),
            ]),
        };
    }

    /**
     * Something in a closed month changed without asking (a deletion, a goal
     * movement, an automatic payment...): the month is marked to review.
     */
    public static function markReview(Workspace $workspace, string ...$dates): void
    {
        foreach ($dates as $date) {
            MonthClosure::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)
                ->whereDate('month', CarbonImmutable::parse($date)->startOfMonth()->toDateString())->update(['needs_review' => true]);
        }
    }

    /**
     * @param  array<string, mixed>  $data  validated input (public ids)
     * @param  string|null  $clientUuid  id given by the device (offline mode), unique per space
     */
    public function create(Workspace $workspace, User $by, array $data, ?string $clientUuid = null): Transaction
    {
        $attributes = $this->normalize($workspace, $data);

        return DB::transaction(function () use ($workspace, $by, $attributes, $clientUuid) {
            $tx = new Transaction($attributes + ['created_by' => $by->id]);
            $tx->workspace_id = $workspace->id;
            if ($clientUuid !== null) {
                $tx->client_uuid = $clientUuid;
            }
            $tx->save();

            $this->learnMerchant($workspace, $tx);

            return $tx;
        });
    }

    public function update(Workspace $workspace, Transaction $tx, array $data): Transaction
    {
        $attributes = $this->normalize($workspace, $data);

        self::markReview($workspace, ...array_diff([$tx->occurred_on->toDateString()], [$attributes['occurred_on']]));
        DB::transaction(function () use ($workspace, $tx, $attributes) {
            $tx->fill($attributes)->save();
            $this->learnMerchant($workspace, $tx);
        });

        return $tx;
    }

    public function duplicate(Transaction $tx, User $by): Transaction
    {
        $copy = $tx->replicate(['public_id', 'plan_entry_id', 'recurring_rule_id', 'import_batch_id']);
        $copy->occurred_on = CarbonImmutable::today()->toDateString();
        $copy->created_by = $by->id;
        $copy->save();
        $this->reviewOf($copy);

        return $copy;
    }

    /**
     * Soft delete (undo possible). An income line loses its "received"
     * status when its receipt is deleted.
     */
    public function delete(Transaction $tx): void
    {
        DB::transaction(function () use ($tx) {
            $tx->delete();
            $this->reviewOf($tx);
            $this->syncEntryStatus($tx->plan_entry_id);
        });
    }

    public function restore(Transaction $tx): void
    {
        DB::transaction(function () use ($tx) {
            $tx->restore();
            $this->reviewOf($tx);
            $this->syncEntryStatus($tx->plan_entry_id);
        });
    }

    /**
     * Records the money actually received for a planned income line
     * (Scenario F: 4,000 expected, 3,850 received). The plan keeps 4,000.
     */
    public function receiveIncome(Workspace $workspace, User $by, PlanEntry $entry, ?string $amount = null, ?string $date = null): Transaction
    {
        if ($entry->kind !== PlanEntry::INCOME) {
            abort(404);
        }

        $amount = $amount === null || trim($amount) === '' ? (string) $entry->amount : Dec::parseUserAmount($amount);
        $date ??= ($entry->expected_date && $entry->expected_date->lte(CarbonImmutable::today()))
            ? $entry->expected_date->toDateString()
            : CarbonImmutable::today()->toDateString();

        return DB::transaction(function () use ($workspace, $by, $entry, $amount, $date) {
            $entry->loadMissing('incomeSource');
            $tx = new Transaction([
                'type' => Transaction::INCOME,
                'amount' => $amount,
                'occurred_on' => $date,
                'member_id' => $entry->member_id,
                'description' => $entry->incomeSource?->name,
                'plan_entry_id' => $entry->id,
                'created_by' => $by->id,
            ]);
            $tx->workspace_id = $workspace->id;
            $tx->save();

            $entry->status = PlanEntry::RECEIVED;
            $entry->save();
            $this->reviewOf($tx);

            return $tx;
        });
    }

    public function cancelIncome(PlanEntry $entry): void
    {
        if ($entry->kind !== PlanEntry::INCOME) {
            abort(404);
        }
        $entry->status = PlanEntry::CANCELLED;
        $entry->save();
    }

    public function suggestCategory(Workspace $workspace, string $merchant): ?Category
    {
        $key = MerchantRule::keyFor($merchant);
        if ($key === '') {
            return null;
        }

        $rule = MerchantRule::query()->withoutGlobalScopes()
            ->where('workspace_id', $workspace->id)
            ->where('merchant_key', $key)
            ->first();

        return $rule ? Category::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->whereNull('archived_at')->find($rule->category_id) : null;
    }

    /**
     * Recent categories first (quick add chips).
     *
     * @return Collection<int, Category>
     */
    public function categoriesForPicker(Workspace $workspace, string $kind = 'expense')
    {
        $recent = Transaction::query()->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)->whereNotNull('category_id')
            ->where('created_at', '>=', now()->subDays(60))
            ->selectRaw('category_id, MAX(created_at) as last_used')
            ->groupBy('category_id')->orderByDesc('last_used')->limit(30)
            ->pluck('last_used', 'category_id');

        return Category::query()->withoutGlobalScopes()
            ->where('workspace_id', $workspace->id)->whereNull('archived_at')->where('kind', $kind)
            ->orderBy('sort')->orderBy('name')->get()
            ->sortByDesc(fn (Category $c) => $recent[$c->id] ?? '')
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function normalize(Workspace $workspace, array $data): array
    {
        $amount = Dec::parseUserAmount($data['amount'] ?? null);
        $date = CarbonImmutable::parse($data['occurred_on'])->startOfDay();

        if ($date->lt($workspace->startMonth())) {
            throw ValidationException::withMessages(['occurred_on' => __('ledger.errors.before_start', ['month' => Format::month($workspace->startMonth())])]);
        }
        if ($date->gt(CarbonImmutable::today()->addYear())) {
            throw ValidationException::withMessages(['occurred_on' => __('ledger.errors.too_far')]);
        }

        $categoryId = null;
        if (! empty($data['category'])) {
            $category = Category::query()->withoutGlobalScopes()
                ->where('workspace_id', $workspace->id)
                ->where('public_id', $data['category'])
                ->first();
            if (! $category) {
                throw ValidationException::withMessages(['category' => __('ledger.errors.category')]);
            }
            $categoryId = $category->id;
        } elseif (($data['type'] ?? null) === Transaction::EXPENSE) {
            throw ValidationException::withMessages(['category' => __('ledger.errors.category_required')]);
        }

        $memberId = null;
        if ($workspace->type === 'personal') {
            $memberId = $workspace->owner_id; // no "shared" in a personal space
        } elseif (! empty($data['member']) && $data['member'] !== 'shared') {
            $memberId = WorkspaceMember::query()->where('workspace_id', $workspace->id)
                ->whereHas('user', fn ($q) => $q->where('public_id', $data['member']))->value('user_id');
            if (! $memberId) {
                throw ValidationException::withMessages(['member' => __('ledger.errors.member')]);
            }
        }

        // Who really paid (shared spaces): a member, or the joint account.
        $paidBy = [];
        if ($workspace->type !== 'personal' && Installed::split() && array_key_exists('paid_by', $data)) {
            $paidBy['paid_by'] = null;
            if (! empty($data['paid_by']) && $data['paid_by'] !== 'joint') {
                $paidBy['paid_by'] = WorkspaceMember::query()->where('workspace_id', $workspace->id)
                    ->whereHas('user', fn ($q) => $q->where('public_id', $data['paid_by']))->value('user_id');
                if (! $paidBy['paid_by']) {
                    throw ValidationException::withMessages(['paid_by' => __('ledger.errors.member')]);
                }
            }
        }

        return $paidBy + [
            'type' => $data['type'],
            'amount' => $amount,
            'occurred_on' => $date->toDateString(),
            'category_id' => $categoryId,
            'member_id' => $memberId,
            'description' => isset($data['description']) ? trim((string) $data['description']) ?: null : null,
            'merchant' => isset($data['merchant']) ? trim((string) $data['merchant']) ?: null : null,
            'payment_method' => $data['payment_method'] ?? null,
            'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
        ];
    }

    private function learnMerchant(Workspace $workspace, Transaction $tx): void
    {
        if (! $tx->merchant || ! $tx->category_id || $tx->type !== Transaction::EXPENSE) {
            return;
        }

        $key = MerchantRule::keyFor($tx->merchant);
        if ($key === '') {
            return;
        }

        $rule = MerchantRule::query()->withoutGlobalScopes()
            ->where('workspace_id', $workspace->id)->where('merchant_key', $key)->first();

        if ($rule) {
            $rule->forceFill(['category_id' => $tx->category_id, 'hits' => $rule->hits + 1])->save();
        } else {
            $rule = new MerchantRule(['merchant_key' => $key, 'category_id' => $tx->category_id, 'hits' => 1]);
            $rule->workspace_id = $workspace->id;
            $rule->save();
        }
    }

    private function reviewOf(Transaction $tx): void
    {
        if ($workspace = Workspace::query()->find($tx->workspace_id)) {
            self::markReview($workspace, $tx->occurred_on->toDateString());
        }
    }

    private function syncEntryStatus(?int $entryId): void
    {
        if (! $entryId) {
            return;
        }

        $entry = PlanEntry::query()->withoutGlobalScopes()->find($entryId);
        if (! $entry || $entry->status === PlanEntry::CANCELLED) {
            return;
        }

        $hasReceipt = Transaction::query()->withoutGlobalScope('workspace')->where('plan_entry_id', $entryId)->exists();
        $entry->status = $hasReceipt ? PlanEntry::RECEIVED : PlanEntry::EXPECTED;
        $entry->save();
    }
}
