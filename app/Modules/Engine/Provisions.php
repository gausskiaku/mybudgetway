<?php

namespace App\Modules\Engine;

use App\Modules\Engine\Input\EngineInput;
use App\Modules\Engine\Result\MonthResult;
use App\Modules\Engine\Support\M;
use App\Modules\Engine\Support\Months;
use Brick\Math\RoundingMode;
use Brick\Money\Money;

/**
 * Planned provisions for yearly bills (sinking funds). One model, used by
 * the engine and the variance breakdown (see docs/financial-engine.md):
 *
 *  - provisioning starts in the month the bill was set up (fromMonth)
 *  - months left n = months from m to the next due month, inclusive (min 1)
 *  - set-aside PROV_m = max(0, target − reserve at start of m) ÷ n, half-up
 *  - the planned reserve carries forward month to month
 *  - in the due month the bill is paid from the reserve: the release
 *    REL = min(reserve, planned spending of the category that month), so
 *    the bill does not hit the planned balance at once; whatever the bill
 *    did not use stays in the reserve for the next cycle.
 */
final class Provisions
{
    /**
     * Reserve held at the end of a month (set aside, bill not paid yet). The
     * planned balance excludes it, real and projected balances include it.
     */
    public static function held(MonthResult $row, string $currency): Money
    {
        return array_reduce($row->provisionLines, fn (Money $c, array $l) => $c->plus(M::of($l['reserve'], $currency))->minus(M::of($l['release'], $currency)), M::zero($currency));
    }

    /**
     * @return array<string, array{prov: Money, rel: Money, lines: array<string, array{key: string, label: string, target: string, set_aside: string, reserve: string, release: string, due: string, months_left: int}>}>
     */
    public static function schedule(EngineInput $input): array
    {
        $cur = $input->currency;
        $out = [];
        /** @var array<string, Money> $reserve */
        $reserve = [];

        foreach (Months::between($input->startMonth, $input->endMonth) as $ym) {
            $month = $input->month($ym);
            [$y, $mo] = array_map('intval', explode('-', $ym));
            $prov = M::zero($cur);
            $rel = M::zero($cur);
            $lines = [];

            foreach ($input->provisions as $key => $p) {
                $key = (string) $key;
                if ($p->fromMonth !== null && $ym < $p->fromMonth) {
                    continue;
                }
                $p = $p->at($ym);
                $target = M::of($p->annualTarget, $cur);
                $left = $p->dueMonth >= $mo ? $p->dueMonth - $mo + 1 : 12 - $mo + $p->dueMonth + 1;
                $start = $reserve[$key] ?? M::zero($cur);
                $need = $target->minus($start);
                $setAside = $need->isPositive()
                    ? M::of($need->getAmount()->dividedBy($left, 2, RoundingMode::HALF_UP), $cur)
                    : M::zero($cur);
                $end = $start->plus($setAside);
                $release = M::zero($cur);
                if ($left === 1) {
                    $bill = isset($month->expenseLines[$key]) ? M::of($month->expenseLines[$key]->planned, $cur) : M::zero($cur);
                    $release = $bill->isGreaterThan($end) ? $end : ($bill->isNegative() ? M::zero($cur) : $bill);
                }
                $reserve[$key] = $end->minus($release);
                $prov = $prov->plus($setAside);
                $rel = $rel->plus($release);
                $lines[$key] = [
                    'key' => $key,
                    'label' => $p->label,
                    'target' => M::str($target),
                    'set_aside' => M::str($setAside),
                    'reserve' => M::str($end),
                    'release' => M::str($release),
                    'due' => sprintf('%04d-%02d', $p->dueMonth >= $mo ? $y : $y + 1, $p->dueMonth),
                    'months_left' => $left,
                ];
            }
            $out[$ym] = ['prov' => $prov, 'rel' => $rel, 'lines' => $lines];
        }

        return $out;
    }
}
