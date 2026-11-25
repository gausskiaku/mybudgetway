<?php

namespace App\Modules\Insights\Services;

use App\Modules\Goals\Models\Goal;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Shared\Audit\AuditLog;
use App\Modules\Shared\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Turns audit rows (field names only, never amounts) into plain sentences
 * in the viewer's language — "Lea changed the December 2026 plan for
 * Groceries" — in the viewer's time zone, grouped by day, with repeated
 * consecutive changes merged ("×3").
 */
class ActivityFeed
{
    /** Filter groups => action prefixes. */
    public const TYPES = [
        'plan' => ['planentry.', 'recurringrule.', 'balanceadjustment.', 'monthclosure.', 'allowancelink.', 'import'],
        'transactions' => ['transaction.'],
        'goals' => ['goal'],
        'categories' => ['category.', 'incomesource.'],
        'members' => ['workspacemember.', 'invitation.'],
        'settings' => ['workspace.', 'scenario.', 'export.'],
    ];

    /**
     * @param  iterable<AuditLog>  $logs
     * @return array<string, list<array{time: string, user: string, text: string, count: int}>> day label => items
     */
    public function group(iterable $logs, string $timezone): array
    {
        $days = [];
        $previous = null;
        foreach ($logs as $log) {
            $at = CarbonImmutable::parse($log->created_at)->setTimezone($timezone);
            $day = $this->dayLabel($at, $timezone);
            $user = $log->user?->name ?? __('account.activity.system');
            $text = $this->sentence($log, $user);

            // Consecutive identical changes (same person, same sentence, same day) are merged.
            if ($previous && $previous['day'] === $day && $previous['text'] === $text) {
                $days[$day][array_key_last($days[$day])]['count']++;

                continue;
            }
            $days[$day][] = ['time' => $at->format('H:i'), 'user' => $user, 'text' => $text, 'count' => 1];
            $previous = ['day' => $day, 'text' => $text];
        }

        return $days;
    }

    public function sentence(AuditLog $log, string $user): string
    {
        [$entity, $event] = array_pad(explode('.', $log->action, 2), 2, '');
        $params = ['name' => $user];

        if ($entity === 'planentry') {
            $entry = $log->subject_id ? PlanEntry::query()->withoutGlobalScopes()->find($log->subject_id) : null;
            if ($entry) {
                $params['month'] = Format::month($entry->month);
                $params['line'] = $this->lineName($entry);

                return __('activity.planentry.'.($event === 'deleted' ? 'deleted' : 'changed'), $params);
            }

            return __('activity.planentry.removed', $params);
        }

        if ($entity === 'transaction') {
            $tx = $log->subject_id ? Transaction::withTrashed()->withoutGlobalScopes()->find($log->subject_id) : null;
            $params['type'] = $tx ? __('activity.tx_types.'.$tx->type) : __('activity.tx_types.expense');
            $params['line'] = $tx?->category_id ? (string) Category::query()->withoutGlobalScopes()->find($tx->category_id)?->name : '';
            $key = 'activity.transaction.'.($event ?: 'created').($params['line'] !== '' ? '_in' : '');

            return \Illuminate\Support\Facades\Lang::has($key) ? __($key, $params) : __('activity.generic', $params + ['what' => $log->action]);
        }

        if (in_array($entity, ['category', 'goal', 'incomesource'], true)) {
            $model = match ($entity) {
                'category' => Category::query()->withoutGlobalScopes()->find($log->subject_id),
                'goal' => Goal::query()->withoutGlobalScopes()->find($log->subject_id),
                default => IncomeSource::query()->withoutGlobalScopes()->find($log->subject_id),
            };
            $params['line'] = $model?->name ?? '…';
        }

        $key = 'activity.'.$entity.'.'.$event;
        if (\Illuminate\Support\Facades\Lang::has($key)) {
            return __($key, $params);
        }
        if (\Illuminate\Support\Facades\Lang::has('activity.'.$entity.'.any')) {
            return __('activity.'.$entity.'.any', $params);
        }

        return __('activity.generic', $params + ['what' => __('activity.entities.'.$entity) === 'activity.entities.'.$entity ? $entity : __('activity.entities.'.$entity)]);
    }

    /**
     * Prefixes of the actions in a filter group.
     *
     * @return list<string>
     */
    public static function prefixes(string $type): array
    {
        return self::TYPES[$type] ?? [];
    }

    private function lineName(PlanEntry $entry): string
    {
        return (string) match ($entry->kind) {
            PlanEntry::INCOME => IncomeSource::query()->withoutGlobalScopes()->find($entry->income_source_id)?->name,
            PlanEntry::SAVINGS => Goal::query()->withoutGlobalScopes()->find($entry->goal_id)?->name,
            default => Category::query()->withoutGlobalScopes()->find($entry->category_id)?->name,
        };
    }

    private function dayLabel(CarbonImmutable $at, string $timezone): string
    {
        $today = CarbonImmutable::now($timezone)->startOfDay();

        return match (true) {
            $at->isSameDay($today) => __('activity.today'),
            $at->isSameDay($today->subDay()) => __('activity.yesterday'),
            default => Format::date($at),
        };
    }

    /**
     * @return Collection<int, string>
     */
    public static function typeOptions(): Collection
    {
        return collect(array_keys(self::TYPES))->mapWithKeys(fn ($t) => [$t => __('activity.types.'.$t)]);
    }
}
