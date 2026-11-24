<?php

namespace Database\Seeders;

use App\Modules\Goals\Models\Goal;
use App\Modules\Goals\Models\GoalMovement;
use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Planning\Services\PlanningService;
use App\Modules\Planning\Services\RecurringGenerator;
use App\Modules\Scenarios\Models\Scenario;
use App\Modules\Scenarios\Models\ScenarioChange;
use App\Modules\Workspaces\Models\Workspace;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Invented household figures for local demos (no real data).
 * Fixed pseudo-random sequence so the demo looks the same every time.
 */
class DemoFinanceSeeder extends Seeder
{
    private int $seed = 7;

    public function run(Workspace $household, Workspace $alexPersonal, Workspace $samPersonal, User $alex, User $sam): void
    {
        $planning = app(PlanningService::class);
        $generator = app(RecurringGenerator::class);
        $start = $household->startMonth();
        $now = CarbonImmutable::now()->startOfMonth();

        $cats = Category::query()->withoutGlobalScopes()->where('workspace_id', $household->id)->get()->keyBy('name');
        $byKey = fn (string $fr) => $cats[$fr] ?? $cats->first();

        // Income: two biweekly salaries (invented amounts).
        foreach ([[$alex, 'Salaire Alex', '1650.00', 2], [$sam, 'Salaire Sam', '1400.00', 9]] as [$member, $name, $amount, $day]) {
            $source = $this->make($household, IncomeSource::class, ['name' => $name, 'member_id' => $member->id, 'frequency' => 'biweekly', 'active' => true]);
            $rule = $this->make($household, RecurringRule::class, [
                'kind' => 'income', 'income_source_id' => $source->id, 'member_id' => $member->id, 'amount' => $amount,
                'frequency' => 'biweekly', 'interval' => 1, 'anchor_date' => $start->setDay($day)->toDateString(),
            ]);
            $generator->generate($rule);
        }

        // Monthly plan from the start month to December, plus a fixed rent rule.
        $plan = [
            'Logement' => '1650', 'Électricité et eau' => '140', 'Internet et téléphone' => '115', 'Épicerie' => '900',
            'Transport' => '320', 'Assurances' => '210', 'Santé' => '80', 'Restaurants' => '250', 'Loisirs' => '150',
            'Vêtements' => '120', 'Montant personnel' => '300', 'Réserve pour imprévus' => '150', 'Divers' => '100',
        ];
        foreach ($plan as $name => $amount) {
            if (! isset($cats[$name])) {
                continue;
            }
            $planning->setLineTotal($household, $cats[$name], $start, $amount, PlanningService::SCOPE_FORWARD);
        }
        $planning->setLineTotal($household, $byKey('Assurances'), $start->setMonth(min(12, $start->month + 2)), '1200');

        // Actual transactions for past months and the current month so far.
        $merchants = ['Épicerie' => ['Marché du coin', 'Épicerie Verte'], 'Restaurants' => ['Café Lune', 'Resto 21'], 'Transport' => ['Station Nord', 'Transit'], 'Loisirs' => ['Ciné Plus'], 'Vêtements' => ['Mode & Co']];
        for ($m = $start; $m->lte($now); $m = $m->addMonth()) {
            $lastDay = $m->eq($now) ? min(CarbonImmutable::now()->day, $m->daysInMonth) : $m->daysInMonth;
            $this->tx($household, $alex, $byKey('Logement'), '1650.00', $m->setDay(1), 'Loyer');
            $this->tx($household, $sam, $byKey('Électricité et eau'), $this->amount(110, 160), $m->setDay(min(12, $lastDay)), 'Hydro');
            $this->tx($household, $alex, $byKey('Internet et téléphone'), '115.00', $m->setDay(min(5, $lastDay)), 'Forfait');
            $this->tx($household, null, $byKey('Assurances'), '210.00', $m->setDay(min(8, $lastDay)), 'Assurance habitation');
            $this->tx($household, $alex, $byKey('Montant personnel'), '150.00', $m->setDay(min(2, $lastDay)), 'Montant personnel');
            $this->tx($household, $sam, $byKey('Montant personnel'), '150.00', $m->setDay(min(9, $lastDay)), 'Montant personnel');
            $this->tx($household, null, $byKey('Santé'), $this->amount(20, 120), $m->setDay(min(17, $lastDay)), 'Pharmacie');
            $this->tx($household, null, $byKey('Divers'), $this->amount(30, 110), $m->setDay(min(22, $lastDay)), null, 'Quincaillerie');
            foreach ($merchants as $catName => $names) {
                $count = $catName === 'Épicerie' ? 7 : 2;
                for ($i = 0; $i < $count; $i++) {
                    $day = 1 + $this->next() % $lastDay;
                    $member = $this->next() % 3 === 0 ? null : ($this->next() % 2 ? $alex : $sam);
                    $range = $catName === 'Épicerie' ? [70, 160] : [20, 90];
                    $this->tx($household, $member, $byKey($catName), $this->amount(...$range), $m->setDay($day), null, $names[$i % count($names)]);
                }
            }

            // Mark past paychecks as received (one of them slightly lower, as in Scenario F).
            foreach (PlanEntry::query()->withoutGlobalScopes()->where('workspace_id', $household->id)->where('kind', 'income')
                ->whereDate('month', $m->toDateString())->get() as $entry) {
                if ($entry->expected_date && $entry->expected_date->lte(CarbonImmutable::today())) {
                    $amount = $m->eq($start) && $entry->occurrence === 0 ? (string) BigDecimal::of($entry->amount)->minus('150')->toScale(2) : (string) $entry->amount;
                    $t = $this->make($household, Transaction::class, [
                        'type' => 'income', 'amount' => $amount, 'occurred_on' => $entry->expected_date->toDateString(),
                        'member_id' => $entry->member_id, 'description' => 'Paie', 'plan_entry_id' => $entry->id, 'created_by' => $entry->member_id,
                    ]);
                    $entry->status = 'received';
                    $entry->saveQuietly();
                }
            }
        }

        // A goal with a monthly plan and some history.
        $goal = $this->make($household, Goal::class, ['name' => 'Fonds d’urgence', 'target_amount' => '10000.00', 'status' => 'active', 'priority' => 1, 'monthly_amount' => '400.00']);
        $this->make($household, GoalMovement::class, ['goal_id' => $goal->id, 'type' => 'initial', 'amount' => '2500.00', 'occurred_on' => $start->toDateString(), 'created_by' => $alex->id]);
        for ($m = $start; $m->lt($now); $m = $m->addMonth()) {
            $this->make($household, GoalMovement::class, ['goal_id' => $goal->id, 'type' => 'contribution', 'amount' => '400.00', 'occurred_on' => $m->setDay(15)->toDateString(), 'created_by' => $sam->id]);
        }
        $rule = $this->make($household, RecurringRule::class, ['kind' => 'savings', 'goal_id' => $goal->id, 'amount' => '400.00', 'frequency' => 'monthly', 'interval' => 1, 'anchor_date' => $start->setDay(15)->toDateString()]);
        $generator->generate($rule);

        // A what-if scenario.
        $scenario = $this->make($household, Scenario::class, ['name' => 'Nouvelle voiture', 'start_month' => $now->toDateString(), 'horizon_months' => 12, 'status' => 'draft', 'created_by' => $alex->id]);
        $this->make($household, ScenarioChange::class, ['scenario_id' => $scenario->id, 'target_type' => 'new_expense', 'new_line_name' => 'Paiement auto', 'mode' => 'set', 'amount' => '425.00', 'start_month' => $now->addMonth()->toDateString(), 'one_time' => false]);

        // Personal spaces: a little plan each.
        foreach ([[$alexPersonal, $alex], [$samPersonal, $sam]] as [$ws, $user]) {
            $c = Category::query()->withoutGlobalScopes()->where('workspace_id', $ws->id)->orderBy('sort')->get();
            if ($c->isEmpty()) {
                continue;
            }
            $personal = $c->firstWhere('name', 'Loisirs') ?? $c->firstWhere('name', 'Entertainment') ?? $c->first();
            $planning->setLineTotal($ws, $personal, $now, '200', PlanningService::SCOPE_FORWARD);
            $this->tx($ws, $user, $personal, '34.50', $now->setDay(min(3, CarbonImmutable::now()->day)), null, 'Librairie');
        }
    }

    private function make(Workspace $ws, string $class, array $attrs)
    {
        $model = new $class($attrs);
        $model->workspace_id = $ws->id;
        $model->save();

        return $model;
    }

    private function tx(Workspace $ws, ?User $member, Category $category, string $amount, CarbonImmutable $date, ?string $description = null, ?string $merchant = null): void
    {
        if ($date->gt(CarbonImmutable::today())) {
            return;
        }
        $this->make($ws, Transaction::class, [
            'type' => 'expense', 'amount' => $amount, 'occurred_on' => $date->toDateString(), 'category_id' => $category->id,
            'member_id' => $member?->id, 'description' => $description, 'merchant' => $merchant, 'created_by' => $member?->id,
            'payment_method' => 'card',
        ]);
    }

    private function next(): int
    {
        $this->seed = ($this->seed * 1103515245 + 12345) % 2147483648;

        return intdiv($this->seed, 65536);
    }

    /**
     * Invented amount between two whole numbers, with cents (exact string).
     */
    private function amount(int $min, int $max): string
    {
        $cents = $min * 100 + $this->next() % (($max - $min) * 100);

        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
