<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Statistics;
use App\Modules\Shared\Audit\SecurityLogger;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Platform statistics: counts and rates only, aggregated (never an amount,
 * a name or a per-person figure). CSV export of the same aggregates.
 */
class StatisticsController extends Controller
{
    public function show(Request $request, Statistics $statistics): View
    {
        return view('admin.statistics', ['s' => $statistics->compute((string) $request->query('period', '30d'))]);
    }

    public function csv(Request $request, Statistics $statistics): StreamedResponse
    {
        $s = $statistics->compute((string) $request->query('period', '30d'));
        SecurityLogger::audit('admin.statistics.export', null, ['period'], null);

        return response()->streamDownload(function () use ($statistics, $s) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['section', 'metric', 'value']);
            foreach ($statistics->rows($s) as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, 'statistics-'.$s['period'].'-'.$s['to'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
