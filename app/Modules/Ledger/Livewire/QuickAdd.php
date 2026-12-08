<?php

namespace App\Modules\Ledger\Livewire;

use App\Modules\Goals\Models\Goal;
use App\Modules\Goals\Models\GoalMovement;
use App\Modules\Goals\Services\GoalService;
use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Services\TransactionService;
use App\Modules\Shared\Support\Dec;
use App\Modules\Shared\Support\Format;
use App\Modules\Shared\Support\Installed;
use App\Modules\Shared\Tenancy\CurrentWorkspace;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Add an expense in under 5 seconds: amount first (accepts 12+8+30),
 * category chips with recent ones first, member and date preset.
 * Membership is re-checked on every request.
 */
class QuickAdd extends Component
{
    /** Choice when the date is in a closed month: reopen | review. */
    public ?string $closedMonth = null;

    #[Locked]
    public string $workspaceId = '';

    #[Locked]
    public string $returnUrl = '';

    public string $type = 'expense';

    public string $amount = '';

    public ?string $category = null;

    public string $member = 'shared';

    /** Who paid (shared spaces): a member's public id, or 'joint'. */
    public string $paid_by = 'joint';

    public string $occurred_on = '';

    public string $description = '';

    public string $merchant = '';

    public ?string $payment_method = null;

    public string $notes = '';

    public ?string $suggestedName = null;

    public function mount(Workspace $workspace): void
    {
        $this->workspaceId = $workspace->public_id;
        $this->returnUrl = url()->current();
        $this->occurred_on = now()->toDateString();
        $this->member = $workspace->type === 'personal' ? auth()->user()->public_id : 'shared';
        // Each member pays from their own money, settled at the end of the month:
        // the person who records an expense paid it, unless they choose otherwise.
        $this->paid_by = $workspace->type !== 'personal' && Installed::settlement() && $workspace->payer_default === 'member' ? auth()->user()->public_id : 'joint';
    }

    public function workspace(): Workspace
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->hasVerifiedEmail() && ! $user->isSuspended(), 403);

        $workspace = Workspace::query()->where('public_id', $this->workspaceId)->first();
        abort_unless($workspace && $user->isMemberOf($workspace), 404);

        app(CurrentWorkspace::class)->set($workspace);

        return $workspace;
    }

    /** "Put money aside": the goal that receives the contribution. */
    public ?string $goal = null;

    /** After a one-off income (refund, rebate): part of it saved in a goal. */
    public string $savePart = '';

    public ?string $saveGoal = null;

    public function setType(string $type): void
    {
        $this->type = in_array($type, ['income', 'savings'], true) ? $type : 'expense';
        $this->category = null;
    }

    /**
     * Saving is not spending: it is a contribution to a goal.
     */
    private function saveAside(Workspace $workspace): void
    {
        $this->validate([
            'amount' => ['required', 'string', 'max:60'],
            'goal' => ['required', 'string', 'size:26'],
            'occurred_on' => ['required', 'date'],
        ]);
        $goal = Goal::query()->where('public_id', $this->goal)->firstOrFail();
        $amount = Dec::parseUserAmount($this->amount);
        app(GoalService::class)->movement($workspace, $goal, auth()->user(), GoalMovement::CONTRIBUTION, $amount, $this->occurred_on, $this->description ?: null, $this->memberId($workspace));

        session()->flash('toast', __('ledger.saved_part', ['amount' => Format::money($amount, $workspace->currency), 'goal' => $goal->name]));
        $this->redirect($this->returnUrl ?: route('workspace.dashboard', $workspace));
    }

    private function memberId(Workspace $workspace): ?int
    {
        if ($workspace->type === 'personal') {
            return $workspace->owner_id;
        }

        return $this->member === 'shared' ? null : WorkspaceMember::query()->where('workspace_id', $workspace->id)
            ->whereHas('user', fn ($q) => $q->where('public_id', $this->member))->value('user_id');
    }

    public function updatedMerchant(): void
    {
        $this->suggestedName = null;
        if (mb_strlen(trim($this->merchant)) < 2) {
            return;
        }
        $suggestion = app(TransactionService::class)->suggestCategory($this->workspace(), $this->merchant);
        if ($suggestion) {
            $this->suggestedName = $suggestion->name;
            $this->category ??= $suggestion->public_id;
        }
    }

    public function getPreviewProperty(): ?string
    {
        if (! preg_match('/[+\-]/', ltrim($this->amount, '-'))) {
            return null;
        }
        try {
            return Dec::parseUserAmount($this->amount);
        } catch (ValidationException) {
            return null;
        }
    }

    /**
     * @param  array{amount?: ?string, merchant?: ?string}  $typed  values read from the inputs at the moment Save is tapped
     */
    public function save(array $typed = []): void
    {
        foreach (['amount', 'merchant'] as $field) {
            if (isset($typed[$field]) && is_string($typed[$field])) {
                $this->{$field} = mb_substr($typed[$field], 0, $field === 'amount' ? 60 : 80);
            }
        }
        $workspace = $this->workspace();
        abort_unless(Gate::allows('createTransaction', $workspace), 403);

        if ($this->type === 'savings') {
            $this->saveAside($workspace);

            return;
        }

        $data = $this->validate(collect(TransactionService::rules())->all());
        if ($workspace->type !== 'personal' && $this->type === 'expense' && Installed::split()) {
            $data['paid_by'] = $this->paid_by;
        } else {
            unset($data['paid_by']);
        }
        app(TransactionService::class)->guardClosedMonth($workspace, $data['occurred_on'], $this->closedMonth);
        $tx = app(TransactionService::class)->create($workspace, auth()->user(), $data);

        // One-off income: save part of it in a goal, in the same step.
        if ($tx->type === 'income' && trim($this->savePart) !== '' && $this->saveGoal) {
            $goal = Goal::query()->where('public_id', $this->saveGoal)->firstOrFail();
            $part = Dec::parseUserAmount($this->savePart, 'savePart');
            app(GoalService::class)->movement($workspace, $goal, auth()->user(), GoalMovement::CONTRIBUTION, $part, $tx->occurred_on->toDateString(), null, $tx->member_id);
        }

        session()->flash('toast', __($tx->type === 'income' ? 'ledger.income_added' : 'ledger.expense_added'));
        session()->flash('undo_url', route('workspace.transactions.destroy', [$workspace, $tx]));
        session()->flash('undo_method', 'DELETE');

        $this->redirect($this->returnUrl ?: route('workspace.dashboard', $workspace));
    }

    public function render(): View
    {
        $workspace = $this->workspace();
        $service = app(TransactionService::class);

        $members = User::query()
            ->whereIn('id', WorkspaceMember::query()->where('workspace_id', $workspace->id)->select('user_id'))
            ->orderBy('name')->get(['id', 'public_id', 'name']);

        return view('livewire.quick-add', [
            'workspace' => $workspace,
            'categories' => $service->categoriesForPicker($workspace, $this->type === 'income' ? 'income' : 'expense'),
            'members' => $members,
            'goals' => Goal::query()->where('status', 'active')->orderBy('name')->get(['id', 'public_id', 'name']),
        ]);
    }
}
