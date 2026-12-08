<?php

namespace App\Modules\Workspaces\Models;

use App\Modules\Circles\Models\Circle;
use App\Modules\Debts\Models\Debt;
use App\Modules\Goals\Models\Goal;
use App\Modules\Household\Models\CashWithdrawal;
use App\Modules\Household\Models\HouseholdSettlement;
use App\Modules\Household\Models\MonthSettlement;
use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Planning\Models\BalanceAdjustment;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\ImportBatch;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Scenarios\Models\Scenario;
use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\HasPublicId;
use App\Modules\Wealth\Models\Asset;
use App\Modules\Wealth\Models\Reconciliation;
use Carbon\CarbonImmutable;
use Database\Factories\WorkspaceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Workspace extends Model
{
    /** @use HasFactory<WorkspaceFactory> */
    use Auditable, HasFactory, HasPublicId, SoftDeletes;

    public const TYPES = ['personal', 'household', 'trip', 'property', 'other'];

    public const COLORS = ['#39B982', '#9FE3C4', '#5B9BD5', '#E8B04A', '#C678DD', '#E5534B', '#56B6C2', '#D19A66'];

    public const CURRENCIES = ['CAD', 'USD', 'EUR', 'GBP', 'CHF', 'XOF', 'XAF', 'MAD', 'TND', 'DZD', 'AUD', 'MXN', 'BRL', 'SEK', 'NOK', 'DKK', 'PLN', 'CDF'];

    /** Days after which a manual exchange rate gets a reminder. */
    public const MANUAL_RATE_DAYS = 30;

    /**
     * Select options: "CAD — Canadian dollar" in the viewer's language.
     *
     * @return array<string, string>
     */
    public static function currencyOptions(): array
    {
        return collect(self::CURRENCIES)->mapWithKeys(fn ($c) => [$c => $c.' — '.__('workspaces.currencies.'.$c)])->all();
    }

    /** True once the space has plan entries or transactions (amounts are never converted). */
    public function hasFinancialData(): bool
    {
        return DB::table('plan_entries')->where('workspace_id', $this->id)->exists()
            || DB::table('transactions')->where('workspace_id', $this->id)->exists();
    }

    protected $fillable = [
        'name', 'type', 'color', 'currency', 'start_month', 'opening_balance',
        'warn_pct', 'exceed_pct', 'members_can_edit_plan',
    ];

    protected $hidden = ['id', 'owner_id'];

    protected function casts(): array
    {
        return [
            'start_month' => 'immutable_date',
            'opening_balance' => 'decimal:2',
            'warn_pct' => 'integer',
            'exceed_pct' => 'integer',
            'members_can_edit_plan' => 'boolean',
            'settlement_strict' => 'boolean',
            'manual_rate' => 'decimal:6',
            'manual_rate_on' => 'immutable_date',
        ];
    }

    protected static function newFactory(): WorkspaceFactory
    {
        return WorkspaceFactory::new();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workspace_members')
            ->using(WorkspaceMember::class)
            ->withPivot(['role', 'joined_at'])
            ->withTimestamps();
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(WorkspaceMember::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }

    public function scopeForUser(Builder $query, User $user): Builder
    {
        return $query->whereIn('workspaces.id', WorkspaceMember::query()->select('workspace_id')->where('user_id', $user->id));
    }

    /**
     * The manual rate of this space against $other: 1 $other = rate units
     * of this space's currency. Null when none is entered for that currency.
     *
     * @return array{rate: string, date: ?string, stale: bool}|null
     */
    public function manualRateFor(string $other): ?array
    {
        if ($this->manual_rate === null || $this->manual_rate_currency !== $other) {
            return null;
        }
        $date = $this->manual_rate_on;

        return [
            'rate' => (string) $this->manual_rate,
            'date' => $date?->toDateString(),
            'stale' => $date === null || $date->lt(CarbonImmutable::today()->subDays(self::MANUAL_RATE_DAYS)),
        ];
    }

    public function startMonth(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->start_month)->startOfMonth();
    }

    // Financial relations used by scoped route bindings (child records must
    // belong to the workspace in the URL).
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    public function incomeSources(): HasMany
    {
        return $this->hasMany(IncomeSource::class);
    }

    public function planEntries(): HasMany
    {
        return $this->hasMany(PlanEntry::class);
    }

    public function recurringRules(): HasMany
    {
        return $this->hasMany(RecurringRule::class);
    }

    public function balanceAdjustments(): HasMany
    {
        return $this->hasMany(BalanceAdjustment::class);
    }

    public function imports(): HasMany
    {
        return $this->hasMany(ImportBatch::class);
    }

    public function batches(): HasMany
    {
        return $this->imports();
    }

    public function entries(): HasMany
    {
        return $this->hasMany(PlanEntry::class);
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(BalanceAdjustment::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function goals(): HasMany
    {
        return $this->hasMany(Goal::class);
    }

    public function debts(): HasMany
    {
        return $this->hasMany(Debt::class);
    }

    public function circles(): HasMany
    {
        return $this->hasMany(Circle::class);
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    public function reconciliations(): HasMany
    {
        return $this->hasMany(Reconciliation::class);
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(HouseholdSettlement::class);
    }

    public function monthSettlements(): HasMany
    {
        return $this->hasMany(MonthSettlement::class);
    }

    public function cashWithdrawals(): HasMany
    {
        return $this->hasMany(CashWithdrawal::class);
    }

    public function scenarios(): HasMany
    {
        return $this->hasMany(Scenario::class);
    }
}
