<?php

namespace App\Modules\Planning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Planning\Models\AllowanceLink;
use App\Modules\Planning\Services\AllowanceService;
use App\Modules\Platform\ExchangeRates;
use App\Modules\Shared\Support\Format;
use App\Modules\Workspaces\Models\Workspace;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The member's own view of allowance links that concern them: accept a
 * proposal (choosing the personal space and the exchange rate), decline,
 * change the rate, or stop the link. Only the member can reach their links.
 */
class AllowanceRequestController extends Controller
{
    public function __construct(private AllowanceService $allowances) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('planning.allowance-requests', [
            'links' => AllowanceLink::query()->with(['household:id,public_id,name,currency', 'personal:id,public_id,name,currency', 'proposer:id,name', 'category'])
                ->where('member_id', $user->id)->whereIn('status', [AllowanceLink::PENDING, AllowanceLink::ACTIVE])->latest('id')->get(),
            'personalSpaces' => $spaces = Workspace::query()->where('owner_id', $user->id)->where('type', 'personal')->orderBy('id')->get(['id', 'public_id', 'name', 'currency']),
            // Latest reference rate per household → personal currency pair (null = type it).
            'rates' => $this->suggestedRates($user, $spaces),
        ]);
    }

    public function accept(Request $request, string $link): RedirectResponse
    {
        $model = $this->mine($request, $link);
        $data = $request->validate([
            'personal' => ['required', 'string', 'size:26'],
            'exchange_rate' => ['nullable', 'string', 'max:24'],
        ]);
        $personal = Workspace::query()->where('public_id', $data['personal'])->where('owner_id', $request->user()->id)->where('type', 'personal')->firstOrFail();

        $this->allowances->accept($model, $request->user(), $personal, $data['exchange_rate'] ?? null);

        return redirect()->route('allowance-requests')->with('toast', __('allowance.accepted'));
    }

    public function decline(Request $request, string $link): RedirectResponse
    {
        $this->allowances->decline($this->mine($request, $link), $request->user());

        return back()->with('toast', __('allowance.declined'));
    }

    public function rate(Request $request, string $link): RedirectResponse
    {
        $model = $this->mine($request, $link);
        abort_unless($model->status === AllowanceLink::ACTIVE, 404);
        $data = $request->validate(['exchange_rate' => ['required', 'string', 'max:24']]);
        $this->allowances->updateRate($model, $data['exchange_rate']);

        return back()->with('toast', __('allowance.rate_saved'));
    }

    public function unlink(Request $request, string $link): RedirectResponse
    {
        $this->allowances->unlink($this->mine($request, $link));

        return back()->with('toast', __('allowance.unlinked'));
    }

    /**
     * @return array<string, array<string, array{rate: string, label: string}|null>> household currency => personal currency => suggestion
     */
    private function suggestedRates($user, $spaces): array
    {
        $rates = app(ExchangeRates::class);
        $out = [];
        $from = AllowanceLink::query()->with('household:id,currency')->where('member_id', $user->id)->where('status', AllowanceLink::PENDING)->get()->pluck('household.currency')->filter()->unique();
        foreach ($from as $f) {
            foreach ($spaces->pluck('currency')->unique() as $t) {
                $r = $rates->rate($f, $t);
                $out[$f][$t] = $r && $r['source'] !== 'same' ? [
                    'rate' => (string) BigDecimal::of($r['rate'])->toScale(6, RoundingMode::HALF_UP),
                    'label' => $r['source'] === 'peg' ? __('allowance.rate_peg') : __('allowance.rate_ecb', ['date' => Format::date($r['date'])]),
                ] : null;
            }
        }

        return $out;
    }

    private function mine(Request $request, string $publicId): AllowanceLink
    {
        return AllowanceLink::query()->where('public_id', $publicId)->where('member_id', $request->user()->id)->firstOrFail();
    }
}
