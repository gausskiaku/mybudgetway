<?php

namespace App\Modules\Ledger\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Goals\Models\Goal;
use App\Modules\Goals\Models\GoalMovement;
use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Services\TransactionService;
use App\Modules\Planning\Models\Category;
use App\Modules\Shared\Support\Dec;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TransactionController extends Controller
{
    public function __construct(private TransactionService $service) {}

    public function index(Request $request, Workspace $workspace): View
    {
        $this->authorize('view', $workspace);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'type' => ['nullable', Rule::in(['income', 'expense', 'savings'])],
            'category' => ['nullable', 'string', 'size:26'],
            'member' => ['nullable', 'string', 'max:26'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'min' => ['nullable', 'string', 'max:20'],
            'max' => ['nullable', 'string', 'max:20'],
        ]);

        $query = Transaction::query()->with(['category:id,public_id,name,icon,color,parent_id', 'member:id,public_id,name', 'creator:id,name']);

        if (! empty($filters['q'])) {
            $term = '%'.addcslashes($filters['q'], '%_\\').'%';
            $query->where(fn ($q) => $q->where('description', 'like', $term)->orWhere('merchant', 'like', $term));
        }
        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }
        if (! empty($filters['category'])) {
            $cat = Category::query()->where('public_id', $filters['category'])->first();
            $query->whereIn('category_id', $cat ? Category::query()->where('id', $cat->id)->orWhere('parent_id', $cat->id)->pluck('id') : [0]);
        }
        if (! empty($filters['member'])) {
            if ($filters['member'] === 'shared') {
                $query->whereNull('member_id');
            } else {
                $query->whereIn('member_id', User::query()->where('public_id', $filters['member'])->select('id'));
            }
        }
        if (! empty($filters['from'])) {
            $query->whereDate('occurred_on', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('occurred_on', '<=', $filters['to']);
        }
        foreach (['min' => '>=', 'max' => '<='] as $key => $op) {
            if (! empty($filters[$key])) {
                $query->where('amount', $op, Dec::parseUserAmount($filters[$key], $key, allowZero: true));
            }
        }

        // Page size 25 / 50 / 100, remembered for this user.
        $perPage = (int) $request->query('per_page', 0);
        if (in_array($perPage, [25, 50, 100], true)) {
            if ($request->user()->tx_per_page !== $perPage) {
                $request->user()->forceFill(['tx_per_page' => $perPage])->saveQuietly();
            }
        } else {
            $perPage = in_array($request->user()->tx_per_page, [25, 50, 100], true) ? $request->user()->tx_per_page : 50;
        }
        // Money put aside in goals is listed too (badge "Savings"), never as spending:
        // one list from both tables, ordered by date, then each row loaded.
        $withSavings = empty($filters['category']) && in_array($filters['type'] ?? null, [null, 'savings'], true);
        $rows = ($filters['type'] ?? null) === 'savings'
            ? null
            : $query->toBase()->selectRaw("'tx' as kind, transactions.id, transactions.occurred_on");
        if ($withSavings) {
            $moves = GoalMovement::query()->whereIn('type', [GoalMovement::CONTRIBUTION, GoalMovement::WITHDRAWAL]);
            if (! empty($filters['q'])) {
                $moves->whereIn('goal_id', Goal::query()->where('name', 'like', '%'.addcslashes($filters['q'], '%_\\').'%')->select('id'));
            }
            if (! empty($filters['member'])) {
                $filters['member'] === 'shared'
                    ? $moves->whereNull('member_id')
                    : $moves->whereIn('member_id', User::query()->where('public_id', $filters['member'])->select('id'));
            }
            foreach (['from' => '>=', 'to' => '<='] as $key => $op) {
                if (! empty($filters[$key])) {
                    $moves->whereDate('occurred_on', $op, $filters[$key]);
                }
            }
            foreach (['min' => '>=', 'max' => '<='] as $key => $op) {
                if (! empty($filters[$key])) {
                    $moves->where('amount', $op, Dec::parseUserAmount($filters[$key], $key, allowZero: true));
                }
            }
            $moves = $moves->toBase()->selectRaw("'mv' as kind, goal_movements.id, goal_movements.occurred_on");
            $rows = $rows ? $rows->unionAll($moves) : $moves;
        }
        $transactions = DB::query()->fromSub($rows, 'u')->orderByDesc('occurred_on')->orderByDesc('id')->paginate($perPage)->withQueryString();
        $ids = $transactions->getCollection()->groupBy('kind')->map(fn ($g) => $g->pluck('id')->all());
        $txs = Transaction::query()->with(['category:id,public_id,name,icon,color,parent_id', 'member:id,public_id,name', 'creator:id,name'])->whereIn('id', $ids['tx'] ?? [])->get()->keyBy('id');
        $mvs = GoalMovement::query()->with(['goal:id,public_id,name', 'member:id,name'])->whereIn('id', $ids['mv'] ?? [])->get()->keyBy('id');
        $transactions->setCollection($transactions->getCollection()
            ->map(fn ($r) => $r->kind === 'tx' ? $txs->get($r->id) : $mvs->get($r->id))->filter()->values());

        return view('ledger.index', [
            'workspace' => $workspace,
            'transactions' => $transactions,
            'filters' => $filters,
            'categories' => Category::query()->active()->orderBy('kind')->orderBy('name')->get(),
            'members' => $this->members($workspace),
            'filtered' => array_filter($filters) !== [],
        ]);
    }

    /** The edit form alone, fetched when its sheet opens. */
    public function edit(Workspace $workspace, Transaction $transaction): View
    {
        $this->authorize('update', $transaction);

        return view('ledger.partials.form', [
            'workspace' => $workspace,
            'tx' => $transaction,
            'categories' => Category::query()->active()->orderBy('kind')->orderBy('name')->get(),
            'members' => $this->members($workspace),
        ]);
    }

    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('createTransaction', $workspace);

        $data = $request->validate(TransactionService::rules());
        $this->service->guardClosedMonth($workspace, $data['occurred_on'], $request->input('closed_month'));
        $tx = $this->service->create($workspace, $request->user(), $data);

        return back()->with([
            'toast' => __($tx->type === 'income' ? 'ledger.income_added' : 'ledger.expense_added'),
            'undo_url' => route('workspace.transactions.destroy', [$workspace, $tx]),
            'undo_method' => 'DELETE',
        ]);
    }

    public function update(Request $request, Workspace $workspace, Transaction $transaction): RedirectResponse
    {
        $this->authorize('update', $transaction);

        $data = $request->validate(TransactionService::rules());
        $this->service->guardClosedMonth($workspace, $data['occurred_on'], $request->input('closed_month'));
        $this->service->update($workspace, $transaction, $data);

        return back()->with('toast', __('common.saved'));
    }

    public function destroy(Workspace $workspace, Transaction $transaction): RedirectResponse
    {
        $this->authorize('delete', $transaction);

        $this->service->delete($transaction);

        return back()->with([
            'toast' => __('ledger.deleted'),
            'undo_url' => route('workspace.transactions.restore', [$workspace, $transaction]),
            'undo_method' => 'POST',
        ]);
    }

    public function restore(Workspace $workspace, Transaction $transaction): RedirectResponse
    {
        $this->authorize('restore', $transaction);

        if ($transaction->trashed()) {
            $this->service->restore($transaction);
        }

        return back()->with('toast', __('common.undone'));
    }

    public function duplicate(Request $request, Workspace $workspace, Transaction $transaction): RedirectResponse
    {
        $this->authorize('createTransaction', $workspace);

        $copy = $this->service->duplicate($transaction, $request->user());

        return back()->with([
            'toast' => __('ledger.duplicated'),
            'undo_url' => route('workspace.transactions.destroy', [$workspace, $copy]),
            'undo_method' => 'DELETE',
        ]);
    }

    /**
     * Merchant memory: returns the category learned for a merchant name.
     */
    public function suggest(Request $request, Workspace $workspace): JsonResponse
    {
        $this->authorize('view', $workspace);

        $merchant = (string) $request->query('merchant', '');
        $category = mb_strlen($merchant) >= 2 ? $this->service->suggestCategory($workspace, $merchant) : null;

        return response()->json(['category' => $category ? ['id' => $category->public_id, 'name' => $category->name] : null]);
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
