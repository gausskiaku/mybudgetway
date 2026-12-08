<?php

namespace App\Modules\Planning\Models;

use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Lang;

/**
 * Expense or income category. Subcategories use parent_id; plans are made
 * on top-level categories and subcategory spending rolls up to the parent.
 */
class Category extends Model
{
    use Auditable, BelongsToWorkspace, HasPublicId;

    public const ICONS = ['home', 'cart', 'utensils', 'car', 'bolt', 'wifi', 'heart', 'child', 'shirt', 'film', 'book', 'plane', 'shield', 'gift', 'wallet', 'piggy', 'phone', 'paw', 'tool', 'dots'];

    public const COLORS = ['#39B982', '#9FE3C4', '#5B9BD5', '#E8B04A', '#C678DD', '#E5534B', '#56B6C2', '#D19A66', '#8C969E', '#7CB342'];

    protected $fillable = [
        'parent_id', 'kind', 'name', 'description', 'icon', 'color', 'is_essential',
        'annual_target', 'warn_pct', 'exceed_pct', 'sort', 'archived_at', 'system_key', 'due_month', 'provision_from', 'provision_history', 'equal_parts',
    ];

    protected $hidden = ['id', 'workspace_id', 'parent_id'];

    protected function casts(): array
    {
        return [
            'description' => 'encrypted',
            'is_essential' => 'boolean',
            'equal_parts' => 'boolean',
            'annual_target' => 'decimal:2',
            'provision_from' => 'immutable_date',
            'provision_history' => 'array',
            'warn_pct' => 'integer',
            'exceed_pct' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * Default categories keep a translation key: they show in the viewer's
     * language until someone renames them (then the custom name is shown).
     */
    public static function displayName(?string $systemKey, ?string $stored): string
    {
        if ($systemKey && Lang::has('planning.default_categories.'.$systemKey)) {
            return __('planning.default_categories.'.$systemKey);
        }
        if ($systemKey && Lang::has('catalogue.items.'.$systemKey)) {
            return __('catalogue.items.'.$systemKey);
        }

        return (string) $stored;
    }

    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value, array $attributes) => self::displayName($attributes['system_key'] ?? null, $value),
        );
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort')->orderBy('name');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->whereNull('archived_at');
    }

    public function scopeTopLevel(Builder $q): Builder
    {
        return $q->whereNull('parent_id');
    }

    public function scopeExpense(Builder $q): Builder
    {
        return $q->where('kind', 'expense');
    }

    /**
     * The history of a yearly bill once its amount or month becomes $target /
     * $due: earlier months keep what they planned, the reserve carries on.
     *
     * @return array<string, array{0: string, 1: int}>|null
     */
    public function provisionHistoryWith(?string $target, ?int $due): ?array
    {
        if ($target === null || $due === null || $this->provision_from === null || $this->annual_target === null || $this->due_month === null) {
            return null;
        }
        $history = $this->provision_history ?? [$this->provision_from->format('Y-m') => [(string) $this->annual_target, (int) $this->due_month]];
        $history[max(now()->format('Y-m'), $this->provision_from->format('Y-m'))] = [$target, $due];

        return $history;
    }

    public function rootId(): int
    {
        return $this->parent_id ?? $this->id;
    }
}
