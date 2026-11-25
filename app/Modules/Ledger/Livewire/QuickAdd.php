<?php

namespace App\Modules\Ledger\Livewire;

use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Services\TransactionService;
use App\Modules\Shared\Support\Dec;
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

    public function setType(string $type): void
    {
        $this->type = $type === 'income' ? 'income' : 'expense';
        $this->category = null;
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

    public function save(): void
    {
        $workspace = $this->workspace();
        abort_unless(Gate::allows('createTransaction', $workspace), 403);

        $data = $this->validate(collect(TransactionService::rules())->all());
        app(TransactionService::class)->guardClosedMonth($workspace, $data['occurred_on'], $this->closedMonth);
        $tx = app(TransactionService::class)->create($workspace, auth()->user(), $data);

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
        ]);
    }
}
