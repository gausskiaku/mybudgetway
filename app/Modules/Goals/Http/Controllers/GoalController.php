<?php

namespace App\Modules\Goals\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Goals\Models\Goal;
use App\Modules\Goals\Models\GoalMovement;
use App\Modules\Goals\Services\GoalService;
use App\Modules\Identity\Models\User;
use App\Modules\Insights\Services\LedgerReader;
use App\Modules\Insights\Services\PlannerInsights;
use App\Modules\Shared\Support\Dec;
use App\Modules\Shared\Tenancy\CurrentWorkspace;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Brick\Math\BigDecimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GoalController extends Controller
{
    public function __construct(private GoalService $goals) {}

    public function index(Request $request, Workspace $workspace): View
    {
        $this->authorize('view', $workspace);

        $all = $this->goals->summaries($workspace, activeOnly: false);

        return view('goals.index', [
            'workspace' => $workspace,
            'active' => $all->filter(fn ($g) => $g['goal']->status === 'active')->values(),
            'paused' => $all->filter(fn ($g) => $g['goal']->status === 'paused')->values(),
            'completed' => $all->filter(fn ($g) => $g['goal']->status === 'completed')->values(),
            'archived' => $all->filter(fn ($g) => $g['goal']->status === 'archived')->values(),
            'monthly' => $all->filter(fn ($g) => $g['goal']->status === 'active' && $g['goal']->monthly_amount)->values(),
            'canEdit' => $request->user()->can('editPlan', $workspace),
            // Planned essential spending this month, for the emergency fund suggestion.
            'essentialMonthly' => app(PlannerInsights::class)->essentialMonthly(app(LedgerReader::class)->result($workspace), now()->format('Y-m')),
        ]);
    }

    public function show(Request $request, Workspace $workspace, Goal $goal): View
    {
        $this->authorize('view', $workspace);

        return view('goals.show', [
            'workspace' => $workspace,
            'summary' => $this->goals->summary($goal, $workspace),
            'byMember' => $this->goals->byMember($goal),
            'initial' => $this->goals->initial($goal),
            'deletable' => $this->goals->deletable($goal),
            'movements' => $goal->movements()->with('member:id,name')->orderByDesc('occurred_on')->orderByDesc('id')->get(),
            'items' => $goal->items()->with('paidBy:id,name')->orderBy('id')->get(),
            'funding' => $goal->fundingSources()->orderBy('status')->orderBy('id')->get(),
            'members' => $this->members($workspace),
            'canEdit' => $request->user()->can('editPlan', $workspace),
            // Planned essential spending this month, for the emergency fund suggestion.
            'essentialMonthly' => app(PlannerInsights::class)->essentialMonthly(app(LedgerReader::class)->result($workspace), now()->format('Y-m')),
        ]);
    }

    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);

        $goal = $this->goals->create($workspace, $request->user(), $this->validated($request, creating: true));

        return redirect()->route('workspace.goals.show', [$workspace, $goal])->with('toast', __('goals.created'));
    }

    public function update(Request $request, Workspace $workspace, Goal $goal): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);

        $this->goals->update($workspace, $goal, $request->user(), $this->validated($request, creating: false));

        return back()->with('toast', __('common.saved'));
    }

    public function status(Request $request, Workspace $workspace, Goal $goal): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $data = $request->validate(['status' => ['required', Rule::in(Goal::STATUSES)]]);

        $this->goals->setStatus($workspace, $goal, $request->user(), $data['status']);

        return back()->with('toast', __('goals.status_changed.'.$data['status']));
    }

    /**
     * Corrects what was already saved before using the app. The available
     * balance does not move.
     */
    public function updateInitial(Request $request, Workspace $workspace, Goal $goal): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $data = $request->validate(['initial_amount' => ['required', 'string', 'max:60']]);

        $this->goals->setInitial($workspace, $goal, $request->user(), Dec::parseUserAmount($data['initial_amount'], 'initial_amount', allowZero: true));

        return back()->with('toast', __('goals.initial_saved'));
    }

    /**
     * Delete a goal created by mistake. Once money has moved through it, its
     * history is part of past balances: it can be archived instead.
     */
    public function destroy(Request $request, Workspace $workspace, Goal $goal): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $this->goals->delete($goal);

        return redirect()->route('workspace.goals', $workspace)->with('toast', __('goals.deleted', ['name' => $goal->name]));
    }

    /**
     * Contribution (money set aside, lowers the available balance) or
     * withdrawal (money taken back from the goal).
     */
    public function storeMovement(Request $request, Workspace $workspace, Goal $goal): RedirectResponse
    {
        $this->authorize('createTransaction', $workspace);

        $data = $request->validate([
            'type' => ['required', Rule::in([GoalMovement::CONTRIBUTION, GoalMovement::WITHDRAWAL])],
            'amount' => ['required', 'string', 'max:60'],
            'occurred_on' => ['required', 'date', 'before_or_equal:'.now()->addYear()->toDateString()],
            'note' => ['nullable', 'string', 'max:300'],
            'member' => ['nullable', 'string', 'max:26'],
        ]);

        $memberId = $workspace->type === 'personal' ? $workspace->owner_id : null;
        if ($memberId === null && ! empty($data['member']) && $data['member'] !== 'shared') {
            $memberId = WorkspaceMember::query()->where('workspace_id', $workspace->id)
                ->whereHas('user', fn ($q) => $q->where('public_id', $data['member']))->value('user_id');
        }

        $movement = $this->goals->movement($workspace, $goal, $request->user(), $data['type'], Dec::parseUserAmount($data['amount']), $data['occurred_on'], $data['note'] ?? null, $memberId);

        return back()->with([
            'toast' => __('goals.movement_added.'.$data['type']),
            'undo_url' => route('workspace.goals.movements.destroy', [$workspace, $goal, $movement]),
            'undo_method' => 'DELETE',
        ]);
    }

    public function destroyMovement(Request $request, Workspace $workspace, Goal $goal, GoalMovement $movement): RedirectResponse
    {
        abort_unless($request->user()->can('editPlan', $workspace) || $movement->created_by === $request->user()->id, 403);
        $this->goals->deleteMovement($workspace, $goal, $movement);

        return back()->with('toast', __('common.deleted'));
    }

    /**
     * Optional picture. Stored on the private disk, served only to members.
     */
    public function uploadImage(Request $request, Workspace $workspace, Goal $goal): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);

        $request->validate(['image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=6000,max_height=6000']]);

        if ($goal->image_path) {
            Storage::disk('local')->delete($goal->image_path);
        }
        // Random file name, extension from the detected MIME type (never the client name).
        $path = $request->file('image')->store('goals/'.$workspace->public_id, 'local');
        $goal->update(['image_path' => $path]);

        return back()->with('toast', __('goals.image_saved'));
    }

    public function image(Workspace $workspace, Goal $goal): StreamedResponse
    {
        $this->authorize('view', $workspace);
        abort_unless($goal->image_path && Storage::disk('local')->exists($goal->image_path), 404);

        return Storage::disk('local')->response($goal->image_path, null, [
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $creating): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:1000'],
            'target_amount' => [$request->input('type') === 'emergency' ? 'nullable' : 'required', 'string', 'max:60'],
            'type' => ['nullable', 'in:standard,emergency'],
            'cover_months' => ['nullable', 'integer', 'between:1,24'],
            'target_date' => ['nullable', 'date', 'after:today'],
            'priority' => ['nullable', 'integer', 'between:1,3'],
            'monthly_amount' => ['nullable', 'string', 'max:60'],
            'initial_amount' => [$creating ? 'nullable' : 'prohibited', 'string', 'max:60'],
        ]);

        // Emergency fund: target = essential monthly spending × N months, unless typed.
        if (($data['type'] ?? null) === 'emergency' && empty($data['target_amount'])) {
            $workspace = app(CurrentWorkspace::class)->get();
            $month = now()->format('Y-m');
            $result = app(LedgerReader::class)->result($workspace);
            $monthly = app(PlannerInsights::class)->essentialMonthly($result, $month);
            $data['target_amount'] = PlannerInsights::emergencyTarget($monthly, (int) ($data['cover_months'] ?? 3));
            // Nothing essential planned yet: a goal of 0 would look "reached"; ask for a target.
            if (BigDecimal::of($data['target_amount'])->isZero()) {
                throw ValidationException::withMessages(['target_amount' => __('planner.emergency_needs_target')]);
            }
        }
        // A goal always has a positive target (a target of 0 would show "reached 100 %").
        $data['target_amount'] = Dec::parseUserAmount($data['target_amount'], 'target_amount');
        $data['monthly_amount'] = ! empty($data['monthly_amount']) ? Dec::parseUserAmount($data['monthly_amount'], 'monthly_amount', allowZero: true) : null;
        if ($data['monthly_amount'] === '0.00') {
            $data['monthly_amount'] = null;
        }
        if (! empty($data['initial_amount'])) {
            $data['initial_amount'] = Dec::parseUserAmount($data['initial_amount'], 'initial_amount', allowZero: true);
        }

        return $data;
    }

    /**
     * @return array<string, string>
     */
    private function members(Workspace $workspace): array
    {
        return User::query()->whereIn('id', WorkspaceMember::query()->where('workspace_id', $workspace->id)->select('user_id'))
            ->orderBy('name')->pluck('name', 'public_id')->all();
    }
}
