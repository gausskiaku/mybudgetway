<?php

namespace App\Modules\Circles\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Circles\Models\Circle;
use App\Modules\Circles\Models\CircleMovement;
use App\Modules\Circles\Services\CircleService;
use App\Modules\Ledger\Services\TransactionService;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Shared\Support\Dec;
use App\Modules\Workspaces\Models\Workspace;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CircleController extends Controller
{
    public function __construct(private CircleService $circles) {}

    public function index(Request $request, Workspace $workspace): View
    {
        $this->authorize('view', $workspace);

        return view('circles.index', [
            'workspace' => $workspace,
            'circles' => $this->circles->summaries($workspace),
            'alreadyPlanned' => $this->alreadyPlanned(),
            'canEdit' => $request->user()->can('editPlan', $workspace),
        ]);
    }

    /**
     * Lines that look like a circle planned as spending or income: they would
     * count it twice.
     *
     * @return list<string>
     */
    private function alreadyPlanned(): array
    {
        return Category::query()->active()->get()->pluck('name')
            ->merge(IncomeSource::query()->where('active', true)->pluck('name'))
            ->filter(fn ($name) => preg_match('/ristourne|tontine|susu|likelemba|savings circle/i', (string) $name) === 1)->unique()->values()->all();
    }

    public function show(Request $request, Workspace $workspace, Circle $circle): View
    {
        $this->authorize('view', $workspace);

        return view('circles.show', [
            'workspace' => $workspace,
            's' => $this->circles->summary($circle, $workspace),
            'canEdit' => $request->user()->can('editPlan', $workspace),
            'canConfirm' => $request->user()->can('createTransaction', $workspace),
        ]);
    }

    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'contribution' => ['required', 'string', 'max:60'],
            'payout' => ['nullable', 'string', 'max:60'],
            'frequency' => ['required', Rule::in(Circle::FREQUENCIES)],
            'start_date' => ['required', 'date', 'after:'.now()->subYears(5)->toDateString(), 'before:'.now()->addYears(2)->toDateString()],
            'rounds' => ['required', 'integer', 'between:2,60'],
            'my_round' => ['required', 'integer', 'min:1', 'lte:rounds'],
            'rounds_done' => ['nullable', 'integer', 'min:0', 'lte:rounds'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        // Turns already behind cannot be in the future.
        $done = (int) ($data['rounds_done'] ?? 0);
        $step = fn (int $n) => (new Circle(['frequency' => $data['frequency'], 'start_date' => $data['start_date']]))->dateOf($n);
        if ($done > 0 && $step($done)->isFuture()) {
            throw ValidationException::withMessages(['rounds_done' => __('circles.errors.rounds_done')]);
        }
        $contribution = Dec::parseUserAmount($data['contribution'], 'contribution');
        $paysOwn = $request->boolean('pays_own_round');
        // The pot: one contribution per paying person, unless typed.
        $payout = filled($data['payout'] ?? null)
            ? Dec::parseUserAmount($data['payout'], 'payout')
            : (string) BigDecimal::of($contribution)->multipliedBy((int) $data['rounds'] - ($paysOwn ? 0 : 1))->toScale(2);

        $circle = $this->circles->create($workspace, $request->user(), [
            'name' => $data['name'],
            'contribution' => $contribution,
            'payout' => $payout,
            'frequency' => $data['frequency'],
            'start_date' => $data['start_date'],
            'rounds' => (int) $data['rounds'],
            'my_round' => (int) $data['my_round'],
            'pays_own_round' => $paysOwn,
            'note' => $data['note'] ?? null,
            'rounds_done' => (int) ($data['rounds_done'] ?? 0),
        ]);

        return redirect()->route('workspace.circles.show', [$workspace, $circle])->with('toast', __('circles.created'));
    }

    public function update(Request $request, Workspace $workspace, Circle $circle): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'my_round' => ['required', 'integer', 'between:1,'.$circle->rounds],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        if ((int) $data['my_round'] !== $circle->my_round) {
            if ($circle->movements()->where('type', CircleMovement::PAYOUT)->exists()) {
                throw ValidationException::withMessages(['my_round' => __('circles.errors.already_received')]);
            }
            $ownTurnPaid = $circle->movements()->where('type', CircleMovement::CONTRIBUTION)->where('round', (int) $data['my_round'])->exists();
            if (! $circle->pays_own_round && $ownTurnPaid) {
                throw ValidationException::withMessages(['my_round' => __('circles.errors.turn_paid')]);
            }
        }
        $circle->update($data);

        return back()->with('toast', __('common.saved'));
    }

    public function status(Request $request, Workspace $workspace, Circle $circle): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $data = $request->validate(['status' => ['required', Rule::in([Circle::ACTIVE, Circle::ENDED, Circle::LOST])]]);
        if ($data['status'] === Circle::LOST && $circle->movements()->where('type', CircleMovement::PAYOUT)->exists()) {
            return back()->withErrors(['circle' => __('circles.errors.already_received')]);
        }
        $circle->update($data);

        return back()->with('toast', __('circles.status_changed.'.$data['status']));
    }

    public function destroy(Workspace $workspace, Circle $circle): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        if ($circle->movements()->where('counts', true)->exists()) {
            return back()->withErrors(['circle' => __('circles.errors.has_movements')]);
        }
        $circle->delete();

        return redirect()->route('workspace.circles', $workspace)->with('toast', __('circles.deleted'));
    }

    public function confirm(Request $request, Workspace $workspace, Circle $circle, string $round, string $type, TransactionService $transactions): RedirectResponse
    {
        $this->authorize('createTransaction', $workspace);
        $data = $request->validate([
            'amount' => ['nullable', 'string', 'max:60'],
            'occurred_on' => ['nullable', 'date', 'before_or_equal:'.now()->addYear()->toDateString()],
        ]);
        $turnDate = $circle->dateOf(max(1, (int) $round));
        $date = $data['occurred_on'] ?? $turnDate->min(CarbonImmutable::today())->toDateString();
        // A closed month that changes is marked to review.
        $transactions->guardClosedMonth($workspace, $date, TransactionService::CLOSED_REVIEW);
        $movement = $this->circles->confirm($workspace, $circle, $request->user(), (int) $round, $type,
            filled($data['amount'] ?? null) ? Dec::parseUserAmount($data['amount']) : null, $date);

        return back()->with([
            'toast' => __('circles.confirmed.'.$type),
            'undo_url' => route('workspace.circles.undo', [$workspace, $circle, $movement]),
            'undo_method' => 'DELETE',
        ]);
    }

    public function undo(Request $request, Workspace $workspace, Circle $circle, CircleMovement $movement): RedirectResponse
    {
        abort_unless($request->user()->can('editPlan', $workspace) || $movement->created_by === $request->user()->id, 403);
        if (! $movement->counts) {
            return back()->withErrors(['circle' => __('circles.errors.before_app')]);
        }
        TransactionService::markReview($workspace, $movement->occurred_on->toDateString());
        $movement->delete();

        return back()->with('toast', __('common.deleted'));
    }
}
