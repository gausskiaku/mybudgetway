<?php

namespace App\Modules\Insights\Notifications;

use App\Modules\Engine\Settlement;
use App\Modules\Insights\Services\MonthRecapMailer;
use App\Modules\Insights\Services\MonthRecapService;
use App\Modules\Insights\Support\GaugeImage;
use App\Modules\Shared\Support\Format;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Month-end recap sent to each member when a month is closed: the statement
 * of the month in the email, the details in a PDF attachment. Queued and
 * sent after the closing is saved, in each member's own language.
 */
class MonthRecapNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public Workspace $workspace,
        public string $month,
        public string $closedBy,
        public bool $updated = false,
        public ?int $closedById = null,
    ) {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Checked again when the queued mail goes out: the month may have been
     * reopened, or the person may have turned the recap off or left the space.
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return app(MonthRecapMailer::class)->stillWanted($this->workspace, $this->month, $notifiable);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $svc = app(MonthRecapService::class);
        $recap = $svc->build($this->workspace, $this->month);
        $cur = $recap['currency'];
        $s = $recap['statement'];
        $row = $recap['row'];
        $monthName = Format::month(CarbonImmutable::parse($this->month.'-01'));
        $params = ['month' => $monthName, 'workspace' => $this->workspace->name];
        // Whole amounts in the email (read at a glance); the PDF keeps the cents.
        $money = fn ($a) => Format::money($a, $cur, whole: true);
        $signed = fn ($a) => Format::money($a, $cur, signed: true, whole: true);

        $plan = $recap['plan'];
        $resultCents = Settlement::cents($row->actualResult);
        $spendGapCents = Settlement::cents($plan['expenses']['gap']); // positive = under the plan
        $plannedSavingsCents = Settlement::cents($row->plannedSavings);
        $savingsShort = $plannedSavingsCents > 0 && Settlement::cents($plan['savings']['gap']) < 0;
        $incomeShort = Settlement::cents($plan['income']['gap']) < 0;

        // Mini dashboard, readable at a glance: coloured tiles, status
        // chips against the plan and a bar per category.
        $closingTone = match (true) {
            Settlement::cents($s['closing']) < 0 => 'bad',
            $resultCents < 0 => 'warn',
            default => 'good',
        };
        $tiles = [
            ['label' => __('recap.mail.opening_short'), 'value' => $money($s['opening']), 'tone' => 'neutral'],
            ['label' => __('recap.mail.closing_short'), 'value' => $money($s['closing']), 'tone' => $closingTone,
                'sub' => __('recap.mail.over_month', ['amount' => $signed($row->actualResult)])],
            ['label' => __('recap.mail.income_short_label'), 'value' => '+ '.$money($s['income']), 'tone' => $incomeShort ? 'warn' : 'good',
                'sub' => __('recap.mail.planned_sub', ['amount' => $money($row->plannedIncome)])],
            ['label' => __('recap.mail.expenses_short_label'), 'value' => '− '.$money($s['expenses']), 'tone' => $spendGapCents < 0 ? 'bad' : 'good',
                'sub' => __('recap.mail.planned_sub', ['amount' => $money($row->plannedExpenses)])],
        ];
        if (Settlement::cents($s['savings']) !== 0 || $plannedSavingsCents > 0) {
            $tiles[] = ['label' => __('recap.mail.savings_short_label'), 'value' => $money($s['savings']), 'tone' => $savingsShort ? 'warn' : 'good',
                'sub' => __('recap.mail.planned_sub', ['amount' => $money($row->plannedSavings)])];
        }
        if (Settlement::cents($s['other']) !== 0) {
            $tiles[] = ['label' => __('recap.mail.other_short'), 'value' => $signed($s['other']), 'tone' => 'neutral', 'sub' => __('recap.mail.other_sub')];
        }
        // The plan sets money aside for yearly bills: part of the balance is not free.
        if (Settlement::cents($recap['reserve']) > 0) {
            $tiles[] = ['label' => __('recap.mail.reserve_short'), 'value' => $money($recap['reserve']), 'tone' => 'neutral', 'sub' => __('recap.mail.reserve_sub')];
        }

        $chips = [];
        if (Settlement::cents($row->plannedIncome) > 0) {
            $chips[] = ['label' => __('recap.mail.chip_income'), 'tone' => $incomeShort ? 'warn' : 'good', 'text' => $incomeShort
                ? __('recap.mail.chip_under', ['amount' => $money(ltrim($plan['income']['gap'], '-'))])
                : __('recap.mail.chip_as_planned')];
        }
        $chips[] = ['label' => __('recap.mail.chip_spending'), 'tone' => $spendGapCents < 0 ? 'bad' : 'good', 'text' => match (true) {
            $spendGapCents < 0 => __('recap.mail.chip_over', ['amount' => $money(ltrim($plan['expenses']['gap'], '-'))]),
            $spendGapCents > 0 => __('recap.mail.chip_left', ['amount' => $money($plan['expenses']['gap'])]),
            default => __('recap.mail.chip_as_planned'),
        }];
        if ($plannedSavingsCents > 0) {
            $chips[] = ['label' => __('recap.mail.chip_savings'), 'tone' => $savingsShort ? 'warn' : 'good',
                'text' => __('recap.mail.chip_savings_text', ['actual' => $money($row->actualSavings), 'planned' => $money($row->plannedSavings)])];
        }

        // "Round gauges" template (Admin > Settings > Mail): three rings
        // instead of the chips. The rings are small PNGs; the figures stay
        // written below each one, for mail apps that hide images.
        $gauges = [];
        if (settings('mail.recap_style') === 'gauges' && GaugeImage::available()) {
            $pct = fn (string $actual, string $planned) => Settlement::cents($planned) > 0
                ? (int) round(Settlement::cents($actual) * 100 / Settlement::cents($planned)) : 0;
            if (Settlement::cents($row->plannedIncome) > 0) {
                $gauges[] = ['label' => __('recap.mail.gauge_income'), 'pct' => max(0, $pct($s['income'], $row->plannedIncome)), 'tone' => $incomeShort ? 'warn' : 'good',
                    'text' => __('recap.mail.gauge_of', ['actual' => $money($s['income']), 'planned' => $money($row->plannedIncome)])];
            }
            if (Settlement::cents($row->plannedExpenses) > 0) {
                $used = max(0, $pct($s['expenses'], $row->plannedExpenses));
                $gauges[] = ['label' => __('recap.mail.gauge_budget'), 'pct' => $used, 'tone' => match (true) {
                    $spendGapCents < 0 => 'bad',
                    $used >= 90 => 'warn',
                    default => 'good',
                }, 'text' => __('recap.mail.gauge_of', ['actual' => $money($s['expenses']), 'planned' => $money($row->plannedExpenses)])];
            }
            if ($plannedSavingsCents > 0) {
                $gauges[] = ['label' => __('recap.mail.gauge_savings'), 'pct' => max(0, $pct($row->actualSavings, $row->plannedSavings)), 'tone' => $savingsShort ? 'warn' : 'good',
                    'text' => __('recap.mail.gauge_of', ['actual' => $money($row->actualSavings), 'planned' => $money($row->plannedSavings)])];
            }
        }

        // Categories: the biggest spending, plus every one over budget.
        $top = $recap['categories']->take(6)->merge($recap['over'])->unique('key')
            ->sortByDesc(fn ($c) => Settlement::cents($c->actual))->values();
        $bars = $top->map(function ($c) use ($money) {
            $unplanned = Settlement::cents($c->planned) === 0;

            return [
                'label' => $c->label,
                'actual' => $money($c->actual),
                'planned' => $unplanned ? null : $money($c->planned),
                'width' => $unplanned ? 100 : (int) min(100, max(0, round((float) ($c->usedPct ?? 0)))),
                'pct_label' => $unplanned ? __('recap.mail.unplanned') : Format::percent($c->usedPct),
                'tone' => match ($c->status) {
                    'exceeded', 'unplanned' => 'bad',
                    'warning' => 'warn',
                    default => 'good',
                },
            ];
        })->all();
        $more = $recap['categories']->count() - count($bars);
        // The result in one sentence, next to the plan. It is not judged:
        // skipping planned savings would make it look "better than planned";
        // the chips judge income, spending and savings instead.
        $summary = $resultCents >= 0
            ? __('recap.mail.result_positive', ['amount' => $money($row->actualResult), 'planned' => $signed($plan['result']['planned'])])
            : __('recap.mail.result_negative', ['amount' => $money(ltrim($row->actualResult, '-')), 'planned' => $signed($plan['result']['planned'])]);

        $self = $this->closedById !== null && $this->closedById === $notifiable->id;
        $intro = match (true) {
            $this->updated && $self => 'recap.mail.intro_updated_self',
            $this->updated => 'recap.mail.intro_updated',
            $self => 'recap.mail.intro_self',
            default => 'recap.mail.intro',
        };
        $withPdf = (bool) ($notifiable->monthly_recap_pdf ?? true);

        $message = (new MailMessage)
            ->subject(__($this->updated ? 'recap.mail.subject_updated' : 'recap.mail.subject', $params))
            ->markdown('mail.month-recap', [
                'recap' => $recap,
                'name' => $notifiable->name,
                'eyebrow' => __('recap.mail.eyebrow').' · '.$this->workspace->name,
                'title' => mb_strtoupper(mb_substr($title = __('recap.mail.title', $params), 0, 1)).mb_substr($title, 1),
                // No amount here: the preview shows on locked screens.
                'preheader' => __('recap.mail.preheader', $params),
                'intro' => __($intro, ['name' => $this->closedBy] + $params),
                'tiles' => $tiles,
                'chips' => $chips,
                'gauges' => $gauges,
                'bars' => $bars,
                'moreCategories' => $more > 0 ? __('recap.mail.more_categories', ['count' => $more]) : null,
                'summary' => $summary,
                // A lower balance is not a bad month when savings went out as planned.
                'tone' => $incomeShort || $spendGapCents < 0 || $savingsShort ? 'warning' : 'info',
                'withPdf' => $withPdf,
                'url' => route('workspace.planning', [$this->workspace, 'month' => $this->month]),
                'pdfUrl' => feature_enabled('exports') ? route('workspace.reports.month-recap', [$this->workspace, $this->month]) : null,
            ]);

        return $withPdf
            ? $message->attachData($svc->pdf($recap), $svc->filename($this->workspace, $this->month), ['mime' => 'application/pdf'])
            : $message;
    }
}
