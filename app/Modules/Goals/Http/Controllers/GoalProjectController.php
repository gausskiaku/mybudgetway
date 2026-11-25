<?php

namespace App\Modules\Goals\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Goals\Models\Goal;
use App\Modules\Goals\Models\GoalFundingSource;
use App\Modules\Goals\Models\GoalItem;
use App\Modules\Shared\Support\Dec;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Optional project budget of a goal (house, wedding, furnishing):
 * line items with "who paid", and funding sources confirmed or possible.
 */
class GoalProjectController extends Controller
{
    public function storeItem(Request $request, Workspace $workspace, Goal $goal): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);

        $item = new GoalItem($this->itemData($request, $workspace) + ['goal_id' => $goal->id]);
        $item->workspace_id = $workspace->id;
        $item->save();

        return back()->with('toast', __('goals.item_added'));
    }

    public function updateItem(Request $request, Workspace $workspace, Goal $goal, GoalItem $item): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $item->update($this->itemData($request, $workspace));

        return back()->with('toast', __('common.saved'));
    }

    public function destroyItem(Workspace $workspace, Goal $goal, GoalItem $item): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $item->delete();

        return back()->with('toast', __('common.deleted'));
    }

    public function storeFunding(Request $request, Workspace $workspace, Goal $goal): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'amount' => ['required', 'string', 'max:60'],
            'status' => ['required', Rule::in(GoalFundingSource::STATUSES)],
        ]);

        $f = new GoalFundingSource([
            'goal_id' => $goal->id,
            'name' => $data['name'],
            'amount' => Dec::parseUserAmount($data['amount']),
            'status' => $data['status'],
        ]);
        $f->workspace_id = $workspace->id;
        $f->save();

        return back()->with('toast', __('goals.funding_added'));
    }

    public function destroyFunding(Workspace $workspace, Goal $goal, GoalFundingSource $fundingSource): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $fundingSource->delete();

        return back()->with('toast', __('common.deleted'));
    }

    /**
     * @return array<string, mixed>
     */
    private function itemData(Request $request, Workspace $workspace): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'planned_amount' => ['required', 'string', 'max:60'],
            'paid_amount' => ['nullable', 'string', 'max:60'],
            'paid_by' => ['nullable', 'string', 'max:26'],
        ]);

        $paidBy = null;
        if (! empty($data['paid_by'])) {
            $paidBy = WorkspaceMember::query()->where('workspace_id', $workspace->id)
                ->whereHas('user', fn ($q) => $q->where('public_id', $data['paid_by']))->value('user_id');
        }
        $paid = ! empty($data['paid_amount']) ? Dec::parseUserAmount($data['paid_amount'], 'paid_amount', allowZero: true) : '0.00';

        return [
            'name' => $data['name'],
            'planned_amount' => Dec::parseUserAmount($data['planned_amount'], 'planned_amount', allowZero: true),
            'paid_amount' => $paid,
            'paid_by_member_id' => $paidBy,
            'status' => $paid !== '0.00' ? 'paid' : 'planned',
        ];
    }
}
