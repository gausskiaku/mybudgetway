<?php

namespace App\Modules\Planning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Services\LineOrder;
use App\Modules\Shared\Support\Dec;
use App\Modules\Shared\Support\Installed;
use App\Modules\Workspaces\Models\Workspace;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function index(Request $request, Workspace $workspace): View
    {
        $this->authorize('view', $workspace);

        $categories = Category::query()->topLevel()->with(['children' => fn ($q) => $q->orderBy('sort')])
            ->orderByRaw('archived_at IS NOT NULL')->orderBy('kind')->orderBy('sort')->orderBy('name')->get();

        return view('planning.categories', [
            'workspace' => $workspace,
            'categories' => $categories,
            'canEdit' => $request->user()->can('editPlan', $workspace),
        ]);
    }

    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);

        $data = $this->validated($request);
        $parent = null;
        if (! empty($data['parent'])) {
            $parent = Category::query()->topLevel()->where('public_id', $data['parent'])->firstOrFail();
        }

        Category::create([
            'parent_id' => $parent?->id,
            'kind' => $parent?->kind ?? $data['kind'],
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'icon' => $data['icon'],
            'color' => $data['color'],
            'is_essential' => $request->boolean('is_essential'),
            'annual_target' => $this->annualTarget($data),
            'due_month' => $data['due_month'] ?? null,
            'provision_from' => $this->provisionFrom($data, null),
            'warn_pct' => $data['warn_pct'] ?? null,
            'exceed_pct' => $data['exceed_pct'] ?? null,
            'sort' => (int) Category::query()->max('sort') + 1,
        ] + $this->equalParts($request, $workspace));

        return back()->with('toast', __('planning.category_created'));
    }

    /** The edit form alone, fetched when its sheet opens. */
    public function edit(Workspace $workspace, Category $category): View
    {
        $this->authorize('editPlan', $workspace);

        return view('planning.partials.category-form', [
            'category' => $category,
            'action' => route('workspace.categories.update', [$workspace, $category]),
            'method' => 'PUT',
        ]);
    }

    public function update(Request $request, Workspace $workspace, Category $category): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);

        $data = $this->validated($request, $category);
        $target = $this->annualTarget($data);
        $due = isset($data['due_month']) ? (int) $data['due_month'] : null;
        $changed = (string) $category->annual_target !== (string) $target || (int) $category->due_month !== (int) $due;
        $category->update([
            'provision_history' => $changed ? $category->provisionHistoryWith($target, $due) : $category->provision_history,
            'name' => $data['name'],
            // A renamed default category keeps its custom name in every language.
            'system_key' => $data['name'] === $category->name ? $category->system_key : null,
            'description' => $data['description'] ?? null,
            'icon' => $data['icon'],
            'color' => $data['color'],
            'is_essential' => $request->boolean('is_essential'),
            'annual_target' => $this->annualTarget($data),
            'due_month' => $data['due_month'] ?? null,
            'provision_from' => $this->provisionFrom($data, $category),
            'warn_pct' => $data['warn_pct'] ?? null,
            'exceed_pct' => $data['exceed_pct'] ?? null,
        ] + $this->equalParts($request, $workspace));

        return back()->with('toast', __('common.saved'));
    }

    /**
     * Drag and drop (JSON) or the "Move" sheet (form): the line's new place
     * and, when it changes level, its new main line.
     */
    public function move(Request $request, Workspace $workspace, Category $category, LineOrder $order): JsonResponse|RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $data = $request->validate([
            'parent' => ['nullable', 'string', 'size:26'],
            'before' => ['nullable', 'string', 'size:26'],
        ]);
        $find = fn (?string $id) => $id ? Category::query()->where('public_id', $id)->firstOrFail() : null;
        $parent = $find($data['parent'] ?? null);
        $was = $category->parent_id;
        $newLevel = $was !== $parent?->id;

        // The sheet only changes the level; saving it unchanged keeps the order.
        if ($newLevel || $request->expectsJson()) {
            $order->move($category, $parent, $find($data['before'] ?? null));
        }

        $toast = match (true) {
            $newLevel && $parent !== null => __('planning.line_nested', ['line' => $category->name, 'parent' => $parent->name]),
            $newLevel => __('planning.line_unnested', ['line' => $category->name]),
            default => __('planning.line_moved'),
        };
        if ($request->expectsJson()) {
            if ($newLevel) {
                $request->session()->flash('toast', $toast); // shown after the reload
            }

            return response()->json(['ok' => true]);
        }

        return back()->with('toast', $toast);
    }

    /**
     * Archiving hides the category from pickers; history is kept intact.
     */
    public function archive(Workspace $workspace, Category $category): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        // Its sub-lines are hidden with it (and come back with it).
        Category::query()->where('parent_id', $category->id)->whereNull('archived_at')->update(['archived_at' => now()]);
        $category->update(['archived_at' => now()]);

        return back()->with('toast', __('planning.category_archived'));
    }

    /**
     * Delete only a category without transactions; otherwise archive it.
     */
    public function destroy(Workspace $workspace, Category $category): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $ids = Category::query()->where('parent_id', $category->id)->pluck('id')->push($category->id);
        if (DB::table('transactions')->whereNull('deleted_at')->whereIn('category_id', $ids)->exists()) {
            return back()->withErrors(['category' => __('planning.errors.category_has_transactions')]);
        }
        // Sub-lines are kept: they become main lines again.
        Category::query()->where('parent_id', $category->id)->update(['parent_id' => null]);
        $category->delete();

        return back()->with('toast', __('planning.category_deleted'));
    }

    public function restore(Workspace $workspace, Category $category): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        Category::query()->where('parent_id', $category->id)->update(['archived_at' => null]);
        $category->update(['archived_at' => null]);

        return back()->with('toast', __('planning.category_restored'));
    }

    private function validated(Request $request, ?Category $category = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'kind' => [$category ? 'nullable' : 'required', Rule::in(['expense', 'income'])],
            'parent' => ['nullable', 'string', 'size:26'],
            'description' => ['nullable', 'string', 'max:500'],
            'icon' => ['required', Rule::in(Category::ICONS)],
            'color' => ['required', Rule::in(Category::COLORS)],
            'annual_target' => ['nullable', 'string', 'max:60'],
            'due_month' => ['nullable', 'integer', 'between:1,12'],
            'warn_pct' => ['nullable', 'integer', 'between:1,99'],
            'exceed_pct' => ['nullable', 'integer', 'between:50,200'],
        ]);

        $warn = $data['warn_pct'] ?? null;
        $exceed = $data['exceed_pct'] ?? null;
        if ($warn !== null && $exceed !== null && (int) $exceed <= (int) $warn) {
            $request->validate(['exceed_pct' => ['gt:warn_pct']]);
        }

        return $data;
    }

    /**
     * A yearly bill is provisioned from the month it is set up (or its amount or
     * due month changes), never retroactively.
     */
    private function provisionFrom(array $data, ?Category $category): ?string
    {
        $target = $this->annualTarget($data);
        $due = $data['due_month'] ?? null;
        if ($target === null || $due === null || ! BigDecimal::of($target)->isPositive()) {
            return null;
        }

        // A bill that changes keeps its start (and the reserve already built).
        return $category?->provision_from ? $category->provision_from->toDateString() : now()->startOfMonth()->toDateString();
    }

    private function annualTarget(array $data): ?string
    {
        $raw = $data['annual_target'] ?? null;

        return $raw === null || trim($raw) === '' ? null : Dec::parseUserAmount($raw, 'annual_target', allowZero: true);
    }

    /**
     * "Shared in equal parts" (month-end settlement of a shared space).
     *
     * @return array<string, bool>
     */
    private function equalParts(Request $request, Workspace $workspace): array
    {
        return $workspace->type !== 'personal' && Installed::settlement() ? ['equal_parts' => $request->boolean('equal_parts')] : [];
    }
}
