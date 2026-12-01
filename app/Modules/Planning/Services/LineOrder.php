<?php

namespace App\Modules\Planning\Services;

use App\Modules\Planning\Models\Category;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Order and nesting of the budget lines (drag and drop). Amounts never move:
 * a sub-line keeps its own plan and transactions, which roll up to its main
 * line, and it takes them back when it is moved out again.
 */
class LineOrder
{
    /**
     * Moves a line under $parent (null: main level), placed before $before
     * (null: at the end).
     */
    public function move(Category $line, ?Category $parent, ?Category $before = null): void
    {
        if ($parent) {
            $this->assertCanNest($line, $parent);
        }

        DB::transaction(function () use ($line, $parent, $before) {
            if ($parent && $line->parent_id !== $parent->id) {
                // Two levels only: the line's own sub-lines follow it under the new main line.
                Category::query()->where('parent_id', $line->id)->update(['parent_id' => $parent->id]);
            }
            $line->update(['parent_id' => $parent?->id]);

            $ids = Category::query()->where('kind', $line->kind)->where('parent_id', $parent?->id)
                ->where('id', '!=', $line->id)->orderBy('sort')->orderBy('name')->pluck('id')->all();
            $position = $before ? array_search($before->id, $ids, true) : false;
            array_splice($ids, $position === false ? count($ids) : $position, 0, [$line->id]);

            foreach ($ids as $i => $id) {
                Category::query()->whereKey($id)->update(['sort' => $i + 1]);
            }
        });
    }

    private function assertCanNest(Category $line, Category $parent): void
    {
        $children = Category::query()->where('parent_id', $line->id)->get();
        $error = match (true) {
            $parent->id === $line->id, $parent->kind !== $line->kind, $parent->archived_at !== null => 'nest_invalid',
            $parent->parent_id !== null => 'nest_two_levels',
            // A yearly bill has its own monthly provision: it stays a main line.
            $this->isYearlyBill($line), $children->contains(fn (Category $c) => $this->isYearlyBill($c)) => 'nest_yearly',
            $this->isYearlyBill($parent) && $line->parent_id !== $parent->id => 'nest_yearly_parent',
            default => null,
        };
        if ($error) {
            throw ValidationException::withMessages(['line' => __('planning.errors.'.$error, ['line' => $line->name, 'parent' => $parent->name])]);
        }
    }

    private function isYearlyBill(Category $c): bool
    {
        return $c->due_month !== null && $c->annual_target !== null && BigDecimal::of($c->annual_target)->isPositive();
    }
}
