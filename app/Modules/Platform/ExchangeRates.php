<?php

namespace App\Modules\Platform;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Daily ECB reference rates from Frankfurter (free, no key). Only currency
 * codes are sent, never user data. Short timeouts; any failure leaves the
 * app in manual mode (the person types the rate). Cross rates go through
 * EUR. XOF and XAF are pegged to the euro (1 EUR = 655.957). Currencies the
 * ECB does not publish (e.g. MAD) stay manual.
 */
class ExchangeRates
{
    public const PRIMARY = 'https://api.frankfurter.dev/v1/latest';

    public const FALLBACK = 'https://api.frankfurter.app/latest';

    /** Currencies published by the ECB (reference rates against the euro). */
    public const ECB = ['AUD', 'BGN', 'BRL', 'CAD', 'CHF', 'CNY', 'CZK', 'DKK', 'GBP', 'HKD', 'HUF', 'IDR', 'ILS', 'INR', 'ISK', 'JPY', 'KRW',
        'MXN', 'MYR', 'NOK', 'NZD', 'PHP', 'PLN', 'RON', 'SEK', 'SGD', 'THB', 'TRY', 'USD', 'ZAR'];

    /** Fixed parities to the euro. */
    public const PEGS = ['XOF' => '655.957', 'XAF' => '655.957'];

    public function __construct(private Settings $settings) {}

    /**
     * True when a rate for this currency comes on its own (euro, fixed
     * parity or ECB). Otherwise (CDF, MAD, TND, DZD...) the person enters it.
     */
    public static function hasAutomatic(string $currency): bool
    {
        return $currency === 'EUR' || isset(self::PEGS[$currency]) || in_array($currency, self::ECB, true);
    }

    public function enabled(): bool
    {
        return $this->settings->feature('exchange_rates');
    }

    /**
     * Fetches today's rates. Returns the number of rates stored (0 on failure).
     */
    public function refresh(): int
    {
        if (! $this->enabled()) {
            return 0;
        }

        $data = null;
        foreach ([[self::PRIMARY, ['base' => 'EUR']], [self::FALLBACK, ['from' => 'EUR']]] as [$url, $query]) {
            try {
                $response = Http::timeout(8)->connectTimeout(4)->acceptJson()->get($url, $query);
                if ($response->successful() && is_array($response->json('rates'))) {
                    $data = $response->json();
                    break;
                }
            } catch (\Throwable) {
                // Next source, then manual mode.
            }
        }
        if (! $data) {
            return 0;
        }

        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($data['date'] ?? '')) ? $data['date'] : now()->toDateString();
        $count = 0;
        foreach ($data['rates'] as $quote => $rate) {
            if (! preg_match('/^[A-Z]{3}$/', (string) $quote) || ! is_numeric($rate) || (float) $rate <= 0) {
                continue;
            }
            DB::table('exchange_rates')->updateOrInsert(
                ['base' => 'EUR', 'quote' => $quote, 'rate_date' => $date],
                ['rate' => (string) BigDecimal::of((string) $rate)->toScale(8, RoundingMode::HALF_UP), 'source' => 'ecb', 'updated_at' => now(), 'created_at' => now()],
            );
            $count++;
        }
        $this->settings->set('rates.last_update', now()->toIso8601String());

        return $count;
    }

    /**
     * Rate to convert 1 unit of $from into $to, with its date and source.
     *
     * @return array{rate: string, date: ?string, source: string}|null null = not covered (manual entry)
     */
    public function rate(string $from, string $to): ?array
    {
        if ($from === $to) {
            return ['rate' => '1.00000000', 'date' => null, 'source' => 'same'];
        }
        $a = $this->eurTo($from);
        $b = $this->eurTo($to);
        if (! $a || ! $b) {
            return null;
        }
        $rate = BigDecimal::of($b['rate'])->dividedBy($a['rate'], 8, RoundingMode::HALF_UP);
        $dates = array_filter([$a['date'], $b['date']]);

        return [
            'rate' => (string) $rate,
            'date' => $dates ? min($dates) : null,
            'source' => ($a['source'] === 'peg' && $b['source'] === 'peg') ? 'peg' : 'ecb',
        ];
    }

    /**
     * @return array{rate: string, date: ?string, source: string}|null
     */
    private function eurTo(string $currency): ?array
    {
        if ($currency === 'EUR') {
            return ['rate' => '1', 'date' => null, 'source' => 'peg'];
        }
        if (isset(self::PEGS[$currency])) {
            return ['rate' => self::PEGS[$currency], 'date' => null, 'source' => 'peg'];
        }
        if (! $this->enabled()) {
            return null;
        }
        $row = DB::table('exchange_rates')->where('base', 'EUR')->where('quote', $currency)->orderByDesc('rate_date')->first();

        return $row ? ['rate' => (string) $row->rate, 'date' => (string) $row->rate_date, 'source' => 'ecb'] : null;
    }
}
