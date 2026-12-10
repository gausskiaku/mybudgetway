<?php

namespace App\Modules\Insights\Notifications;

use App\Modules\Engine\Settlement;
use App\Modules\Insights\Services\MonthRecapMailer;
use App\Modules\Insights\Services\MonthRecapService;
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
        $money = fn ($a) => Format::money($a, $cur);
        $signed = fn ($a) => Format::money($a, $cur, signed: true);

        $plan = $recap['plan'];
        $resultCents = Settlement::cents($row->actualResult);
        $spendGapCents = Settlement::cents($plan['expenses']['gap']); // positive = under the plan
        $plannedSavingsCents = Settlement::cents($row->plannedSavings);
        $savingsGapCents = Settlement::cents($plan['savings']['gap']);
        $savingsShort = $plannedSavingsCents > 0 && $savingsGapCents < 0;
        $incomeShort = Settlement::cents($plan['income']['gap']) < 0;

        $lines = [
            __('recap.mail.opening') => $money($s['opening']),
            __('recap.mail.income') => '+ '.$money($s['income']),
            __('recap.mail.expenses') => '− '.$money($s['expenses']),
        ];
        if (Settlement::cents($s['savings']) !== 0) {
            $lines[__('recap.mail.savings')] = '− '.$money($s['savings']);
        }
        if (Settlement::cents($s['other']) !== 0) {
            $lines[__('recap.mail.other')] = $signed($s['other']);
        }
        $lines[__('recap.mail.closing')] = $money($s['closing']);
        // The plan sets money aside for yearly bills: part of the balance is not free.
        if (Settlement::cents($recap['reserve']) > 0) {
            $lines[__('recap.mail.provisions')] = $money($recap['reserve']);
        }

        // What happened, in a few sentences: the result against the plan,
        // spending against the plan, and savings (a month that "ends higher"
        // only because nothing was set aside is not a good month).
        $summary = [
            // The result alone is not judged: skipping planned savings would
            // make it look "better than planned". Income, spending and savings are.
            $resultCents >= 0
                ? __('recap.mail.result_positive', ['amount' => $money($row->actualResult), 'planned' => $signed($plan['result']['planned'])])
                : __('recap.mail.result_negative', ['amount' => $money(ltrim($row->actualResult, '-')), 'planned' => $signed($plan['result']['planned'])]),
            match (true) {
                $spendGapCents < 0 => __('recap.mail.spending_over', ['amount' => $money(ltrim($plan['expenses']['gap'], '-')), 'planned' => $money($row->plannedExpenses)]),
                $spendGapCents > 0 => __('recap.mail.spending_under', ['amount' => $money($plan['expenses']['gap']), 'planned' => $money($row->plannedExpenses)]),
                default => __('recap.mail.spending_even'),
            },
        ];
        if ($incomeShort) {
            array_splice($summary, 1, 0, [__('recap.mail.income_short', ['amount' => $money(ltrim($plan['income']['gap'], '-')), 'planned' => $money($row->plannedIncome)])]);
        }
        if ($plannedSavingsCents > 0) {
            $summary[] = match (true) {
                $savingsShort => __('recap.mail.savings_short', ['actual' => $money($row->actualSavings), 'planned' => $money($row->plannedSavings)]),
                $savingsGapCents > 0 => __('recap.mail.savings_more', ['actual' => $money($row->actualSavings), 'planned' => $money($row->plannedSavings)]),
                default => __('recap.mail.savings_ok', ['actual' => $money($row->actualSavings)]),
            };
        }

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
                'lines' => $lines,
                'summary' => implode(' ', $summary),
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
