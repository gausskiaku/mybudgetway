<?php

namespace App\Modules\Planning\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Shared\Support\Dec;
use App\Modules\Shared\Support\Installed;
use App\Modules\Workspaces\Models\Workspace;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "This expense is the same every month": how its payment is recorded —
 * typed by hand, one tap to confirm, or by itself on its day.
 */
class FixedExpenses
{
    public const MANUAL = 'manual';

    public const ASK = 'ask';

    public const AUTO = 'auto';

    public function __construct(private RecurringGenerator $generator) {}

    /**
     * Current setting of every line, for the edit sheet.
     *
     * @return array<int, array{mode: string, day: int, several: bool}>
     */
    public function settings(): array
    {
        return $this->activeRules(RecurringRule::query()->where('kind', PlanEntry::EXPENSE))->get()->groupBy('category_id')
            ->map(fn (Collection $rules) => [
                'mode' => self::modeOf($rules->first()),
                'day' => (int) $rules->first()->anchor_date->day,
                'several' => $rules->count() > 1,
            ])->all();
    }

    public static function modeOf(RecurringRule $rule): string
    {
        return $rule->auto_pay ? self::AUTO : ($rule->ask_confirm ? self::ASK : self::MANUAL);
    }

    /**
     * @return array<string, bool> columns of the recurring item for a mode
     */
    public static function columns(string $mode): array
    {
        return ['auto_pay' => $mode === self::AUTO] + (Installed::askConfirm() ? ['ask_confirm' => $mode === self::ASK] : []);
    }

    public function set(Workspace $workspace, Category $line, User $by, string $mode, int $day, CarbonImmutable $month): void
    {
        $rules = $this->activeRules(RecurringRule::query()->where('category_id', $line->id))->get();
        if ($rules->count() > 1) {
            throw ValidationException::withMessages(['mode' => __('planning.fixed.several')]);
        }

        DB::transaction(function () use ($workspace, $line, $by, $mode, $day, $month, $rules) {
            if ($rule = $rules->first()) {
                $rule->update(self::columns($mode));
                $this->moveDay($rule, $day);
            } elseif ($mode !== self::MANUAL) {
                $this->createRule($workspace, $line, $by, $mode, $day, $month);
            }
        });
    }

    /**
     * The payment day of a monthly item: months to come move, what is paid stays.
     */
    private function moveDay(RecurringRule $rule, int $day): void
    {
        if (! in_array($rule->frequency, ['monthly', 'quarterly', 'annual'], true) || $rule->anchor_date->day === $day) {
            return;
        }
        $onDay = fn (CarbonImmutable $m) => $m->startOfMonth()->setDay(min($day, $m->daysInMonth));
        // The anchor keeps its month; a 31 asked in a shorter month starts on the next long enough one.
        $rule->update(['anchor_date' => $onDay($rule->anchor_date)->toDateString()]);
        PlanEntry::query()->where('recurring_rule_id', $rule->id)->where('status', PlanEntry::EXPECTED)->whereNull('auto_recorded_at')
            ->whereDate('month', '>=', now()->startOfMonth()->toDateString())->get()
            ->each(fn (PlanEntry $e) => $e->update(['expected_date' => $onDay($e->month)->toDateString()]));
    }

    private function createRule(Workspace $workspace, Category $line, User $by, string $mode, int $day, CarbonImmutable $month): void
    {
        $amount = Dec::sum(PlanEntry::query()->where('category_id', $line->id)->whereDate('month', $month->toDateString()));
        if (! BigDecimal::of($amount)->isPositive()) {
            throw ValidationException::withMessages(['mode' => __('planning.fixed.needs_amount')]);
        }
        $rule = new RecurringRule([
            'kind' => PlanEntry::EXPENSE,
            'category_id' => $line->id,
            'member_id' => $workspace->type === 'personal' ? $workspace->owner_id : null,
            'amount' => $amount,
            'frequency' => 'monthly',
            'interval' => 1,
            'anchor_date' => $month->setDay(min($day, $month->daysInMonth))->toDateString(),
            'created_by' => $by->id,
        ] + self::columns($mode));
        $rule->workspace_id = $workspace->id;
        $conflicts = $this->generator->manualConflicts($rule);
        $rule->save();
        $this->generator->replaceManual($rule, $conflicts, $by);
        $this->generator->generate($rule);
    }

    private function activeRules($query)
    {
        return $query->whereNull('paused_at')->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', now()->toDateString()))->orderBy('id');
    }
}
