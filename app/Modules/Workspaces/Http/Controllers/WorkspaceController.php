<?php

namespace App\Modules\Workspaces\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\User;
use App\Modules\Insights\Services\ActivityFeed;
use App\Modules\Platform\ExchangeRates;
use App\Modules\Shared\Audit\AuditLog;
use App\Modules\Shared\Support\Dec;
use App\Modules\Shared\Support\Installed;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use App\Modules\Workspaces\Services\WorkspaceService;
use Brick\Math\BigDecimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WorkspaceController extends Controller
{
    public function __construct(private WorkspaceService $service) {}

    /**
     * Entry point after login: pending invitation, then last workspace,
     * then any workspace, then the automatic personal workspace.
     */
    public function enter(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($token = $request->session()->pull('invitation_token')) {
            return redirect()->route('invitations.show', ['token' => $token]);
        }

        // Platform admins land on the administration; they get no automatic
        // budget (they can still create or open one from the menu).
        if ($user->isPlatformAdmin() && ! $request->boolean('space')) {
            return redirect()->route('admin.dashboard');
        }

        $workspace = null;
        if ($user->last_workspace_id) {
            $workspace = Workspace::query()->forUser($user)->whereKey($user->last_workspace_id)->first();
        }
        $workspace ??= Workspace::query()->forUser($user)->orderBy('id')->first();
        if (! $workspace && $user->isPlatformAdmin()) {
            return redirect()->route('workspaces.create');
        }
        $workspace ??= $this->service->ensurePersonalWorkspace($user);

        return redirect()->route('workspace.dashboard', $workspace);
    }

    public function create(): View
    {
        return view('workspaces.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules(creating: true));
        $data['start_month'] = $data['start_month'].'-01';
        $data['opening_balance'] = Dec::parseUserAmount($data['opening_balance'], 'opening_balance', allowNegative: true, allowZero: true);

        $workspace = $this->service->create($request->user(), $data);

        return redirect()->route('workspace.dashboard', $workspace)
            ->with('toast', __('workspaces.created'));
    }

    public function edit(Workspace $workspace): View
    {
        $this->authorize('view', $workspace);

        return view('workspaces.settings', [
            'workspace' => $workspace,
            'canEdit' => request()->user()->can('update', $workspace),
        ]);
    }

    public function update(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('update', $workspace);

        $data = $request->validate($this->rules(creating: false));
        $data['start_month'] = $data['start_month'].'-01';
        $data['opening_balance'] = Dec::parseUserAmount($data['opening_balance'], 'opening_balance', allowNegative: true, allowZero: true);

        // Amounts are never converted: changing the currency of a space with data needs an explicit confirmation.
        if ($data['currency'] !== $workspace->currency && $workspace->hasFinancialData() && ! $request->boolean('currency_confirm')) {
            return back()->withInput()->withErrors(['currency' => __('workspaces.errors.currency_not_converted')]);
        }
        $data['members_can_edit_plan'] = $request->boolean('members_can_edit_plan');

        if ((int) $data['exceed_pct'] <= (int) $data['warn_pct']) {
            return back()->withInput()->withErrors(['exceed_pct' => __('workspaces.errors.thresholds')]);
        }

        $workspace->fill($data)->save();

        return redirect()->route('workspace.settings', $workspace)->with('toast', __('common.saved'));
    }

    /**
     * Manual exchange rate (only for a currency without an automatic rate):
     * 1 unit of another currency = X units of this space's currency.
     */
    public function updateRate(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('update', $workspace);
        abort_unless(Installed::manualRate() && ! ExchangeRates::hasAutomatic($workspace->currency), 404);
        if ($request->boolean('clear')) {
            $workspace->forceFill(['manual_rate' => null, 'manual_rate_currency' => null, 'manual_rate_on' => null])->save();

            return back()->with('toast', __('common.saved'));
        }
        $data = $request->validate([
            'manual_rate_currency' => ['required', Rule::in(array_diff(Workspace::CURRENCIES, [$workspace->currency]))],
            'manual_rate' => ['required', 'string', 'max:30'],
        ]);
        $clean = str_replace([' ', "\u{00A0}", "\u{202F}", ','], ['', '', '', '.'], trim($data['manual_rate']));
        if (! preg_match('/^\d{1,12}(\.\d{1,6})?$/', $clean) || BigDecimal::of($clean)->isZero()) {
            return back()->withInput()->withErrors(['manual_rate' => __('workspaces.manual_rate.error')]);
        }
        $workspace->forceFill([
            'manual_rate' => (string) BigDecimal::of($clean)->toScale(6),
            'manual_rate_currency' => $data['manual_rate_currency'],
            'manual_rate_on' => now()->toDateString(),
        ])->save();

        return back()->with('toast', __('workspaces.manual_rate.saved'));
    }

    public function destroy(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('delete', $workspace);

        $request->validate([
            'confirm_name' => ['required', 'string', Rule::in([$workspace->name])],
        ], ['confirm_name.in' => __('workspaces.errors.confirm_name')]);

        $this->service->delete($workspace);

        return redirect()->route('app')->with('toast', __('workspaces.deleted'));
    }

    /**
     * Audit review for owners and admins (field names only, no values).
     */
    public function activity(Workspace $workspace): View
    {
        $this->authorize('manageMembers', $workspace);

        $request = request();
        $members = User::query()->whereIn('id', WorkspaceMember::query()->where('workspace_id', $workspace->id)->select('user_id'))
            ->orderBy('name')->get(['id', 'public_id', 'name']);
        $member = $members->firstWhere('public_id', $request->query('member'));
        $type = array_key_exists((string) $request->query('type'), ActivityFeed::TYPES) ? $request->query('type') : null;

        $logs = AuditLog::query()
            ->with('user:id,name')
            ->where('workspace_id', $workspace->id)
            ->when($member, fn ($q) => $q->where('user_id', $member->id))
            ->when($type, fn ($q) => $q->where(fn ($q) => collect(ActivityFeed::prefixes($type))->each(fn ($p) => $q->orWhere('action', 'like', $p.'%'))))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        $timezone = $request->user()->timezone ?: config('app.timezone');

        return view('workspaces.activity', [
            'workspace' => $workspace,
            'logs' => $logs,
            'days' => app(ActivityFeed::class)->group($logs->items(), $timezone),
            'members' => $members->pluck('name', 'public_id')->all(),
            'member' => $member?->public_id,
            'type' => $type,
            'timezone' => $timezone,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(bool $creating): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::in(Workspace::TYPES)],
            'color' => ['required', Rule::in(Workspace::COLORS)],
            'currency' => ['required', Rule::in(Workspace::CURRENCIES)],
            'start_month' => ['required', 'date_format:Y-m'],
            'opening_balance' => ['required', 'string', 'max:60'],
        ];

        if (! $creating) {
            $rules['warn_pct'] = ['required', 'integer', 'between:1,99'];
            $rules['exceed_pct'] = ['required', 'integer', 'between:50,200'];
        }

        return $rules;
    }
}
