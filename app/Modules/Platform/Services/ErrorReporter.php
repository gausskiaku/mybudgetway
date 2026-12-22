<?php

namespace App\Modules\Platform\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Platform\Mail\ErrorReportMail;
use App\Modules\Platform\Models\ErrorReport;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Everything that failed for someone — pages (5xx, and every 4xx met inside the
 * app) and the browser itself (scripts, network, files) — is
 * grouped, shown in Administration > Errors and emailed at once. A report
 * never carries an amount, a name, an address, an identifier or a query
 * string, and reporting an error can never cause another one.
 */
class ErrorReporter
{
    /** The same error is emailed again after this many hours at the earliest. */
    private const REPEAT_HOURS = 24;

    private const MAX_MAILS_PER_DAY = 30;

    /** Normal answers: not logged in, form to correct, maintenance. */
    private const NORMAL = [401, 422];

    private const CLIENT_KINDS = ['script', 'promise', 'network', 'file', 'policy'];

    public function handle(Response $response, Throwable $e, Request $request): void
    {
        try {
            // Laravel may render the same failure twice (error view): one report per request.
            if ($request->attributes->get('error_reported')) {
                return;
            }
            $request->attributes->set('error_reported', true);
            $status = $response->getStatusCode();
            if (! settings('alerts.enabled') || ! ($status >= 500 || $this->followed($status, $request)) || ($status === 503 && app()->isDownForMaintenance())) {
                return;
            }
            $report = $this->record($status, $e, $request);
            if ($this->shouldMail($report)) {
                // After the answer is sent: the person does not wait for the mail server.
                $this->mailLater($report);
            }
        } catch (Throwable) {
            // Table not created yet, database down... the log has the error.
        }
    }

    /**
     * An error seen by the browser (sent by app.js).
     *
     * @param  array{kind: string, message: string, place?: ?string, page: string}  $data
     */
    public function handleClient(array $data): void
    {
        try {
            if (! settings('alerts.enabled') || ! in_array($data['kind'], self::CLIENT_KINDS, true)) {
                return;
            }
            $report = $this->save(0, 'browser: '.$data['kind'], self::scrub($data['message']), isset($data['place']) ? self::place0($data['place']) : null, '/'.self::path(ltrim(explode('?', $data['page'])[0], '/')));
            if ($this->shouldMail($report)) {
                $this->mailLater($report);
            }
        } catch (Throwable) {
            // Never an error because of an error.
        }
    }

    /** After the answer is sent: the person does not wait for the mail server. */
    private function mailLater(ErrorReport $report): void
    {
        $sent = false;
        app()->terminating(function () use ($report, &$sent) {
            if (! $sent) {
                $sent = true;
                $this->mail($report);
            }
        });
    }

    /**
     * Robots probing addresses are ignored: only links followed inside the app count.
     * Some robots pretend to come from the site, so for an address that does not
     * exist, a visitor counts only when a browser says a link was really followed
     * (a missing script or image is reported by the browser itself, see handleClient).
     */
    private function followed(int $status, Request $request): bool
    {
        return settings('alerts.not_found') && $status >= 400 && ! in_array($status, self::NORMAL, true)
            && parse_url((string) $request->headers->get('referer'), PHP_URL_HOST) === $request->getHost()
            && (! in_array($status, [404, 405], true) || $request->user() !== null
                || ($request->headers->get('sec-fetch-mode') === 'navigate' && $request->headers->get('sec-fetch-site') === 'same-origin'));
    }

    private function record(int $status, Throwable $e, Request $request): ErrorReport
    {
        $path = $request->method().' /'.self::path($request->path());
        $root = $status >= 500 && $e->getPrevious() && ! $e instanceof QueryException && str_contains($e::class, 'ViewException') ? $e->getPrevious() : $e;
        $place = $status >= 500 ? self::place($root) : null;
        $kind = $status >= 500 ? class_basename($root) : 'HTTP '.$status;
        $message = $status >= 500 ? self::clean($root) : (string) (Response::$statusTexts[$status] ?? 'HTTP '.$status);

        return $this->save($status, $kind, $message, $place, $path);
    }

    private function save(int $status, string $kind, string $message, ?string $place, string $path): ErrorReport
    {
        $fingerprint = sha1($status.'|'.$kind.'|'.($place ?? $path).($status === 0 ? '|'.$message : ''));

        $report = ErrorReport::query()->where('fingerprint', $fingerprint)->first();
        if (! $report) {
            return ErrorReport::query()->create(['fingerprint' => $fingerprint, 'status' => $status, 'kind' => Str::limit($kind, 140), 'message' => Str::limit($message, 480),
                'place' => $place, 'path' => Str::limit($path, 190), 'hits' => 1, 'first_at' => now(), 'last_at' => now()]);
        }
        // A corrected error that comes back is open (and emailed) again.
        $report->forceFill(['hits' => $report->hits + 1, 'last_at' => now(), 'path' => Str::limit($path, 190), 'message' => Str::limit($message, 480)]
            + ($report->resolved_at ? ['resolved_at' => null, 'notified_at' => null] : []))->save();

        return $report;
    }

    private function shouldMail(ErrorReport $report): bool
    {
        if (! ContactMailer::configured() || ($report->notified_at && $report->notified_at->gt(now()->subHours(self::REPEAT_HOURS)))) {
            return false;
        }
        $key = 'error-mails:'.now()->toDateString();
        Cache::add($key, 0, now()->addDay());
        if ((int) Cache::increment($key) > self::MAX_MAILS_PER_DAY) {
            return false;
        }
        $report->forceFill(['notified_at' => now()])->save();

        return true;
    }

    private function mail(ErrorReport $report): void
    {
        try {
            $to = (string) settings('alerts.email');
            $to = $to !== '' ? [$to] : User::query()->where('platform_role', User::ROLE_PLATFORM_ADMIN)->whereNull('suspended_at')->pluck('email')->all();
            if ($to !== []) {
                Mail::to($to)->send(new ErrorReportMail($report));
            }
        } catch (Throwable) {
            // Not sent now: the next occurrence tries again.
            $report->forceFill(['notified_at' => null])->save();
        }
    }

    /** /w/01ABC…/goals/01DEF… → w/{id}/goals/{id}; long tokens and addresses disappear too. */
    public static function path(string $path): string
    {
        return implode('/', array_map(fn ($s) => preg_match('/^(\d+|[0-9A-Za-z]{20,})$/', $s) || str_contains($s, '@') || strlen($s) > 60 ? '{id}' : Str::ascii($s), explode('/', urldecode($path))));
    }

    /** The message without what it may quote from the data. */
    public static function clean(Throwable $e): string
    {
        $text = $e instanceof QueryException ? (string) $e->getPrevious()?->getMessage().' — '.$e->getSql() : $e->getMessage();
        if ($e instanceof QueryException) {
            $text = preg_replace("/Duplicate entry '.*?' for/", "Duplicate entry '…' for", $text);
            $text = preg_replace("/value: '.*?' for/", "value: '…' for", $text);
        }

        return trim(str_replace(base_path(), '', self::scrub((string) $text)));
    }

    /** No address, amount, identifier nor query string in what is kept. */
    private static function scrub(string $text): string
    {
        $text = preg_replace('/\b[\w.+-]+@[\w-]+\.[\w.]+/', '{email}', $text);
        $text = preg_replace('/\b\d[\d\s\x{00A0}\x{202F}]*[.,]\d{2}\b/u', '{amount}', (string) $text);
        $text = preg_replace('/\b[0-9A-HJKMNP-TV-Z]{26}\b/i', '{id}', (string) $text);

        return (string) preg_replace('/\?[^\s)]*/', '', (string) $text);
    }

    /** app-Ab12Cd.js:1:2345 — the file of the site, without its address. */
    private static function place0(string $place): string
    {
        return Str::limit(self::scrub(basename(parse_url($place, PHP_URL_PATH) ?: $place)), 190);
    }

    /** First line of our own code in the trace (file:line). */
    private static function place(Throwable $e): string
    {
        $frames = array_merge([['file' => $e->getFile(), 'line' => $e->getLine()]], $e->getTrace());
        foreach ($frames as $f) {
            if (isset($f['file']) && str_starts_with($f['file'], base_path()) && ! str_contains($f['file'], DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR) && ! str_contains($f['file'], 'public'.DIRECTORY_SEPARATOR.'index.php')) {
                return Str::limit(ltrim(str_replace([base_path(), '\\'], ['', '/'], $f['file']), '/').':'.($f['line'] ?? 0), 190);
            }
        }

        return Str::limit(basename($e->getFile()).':'.$e->getLine(), 190);
    }
}
