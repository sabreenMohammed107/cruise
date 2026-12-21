<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Reports\AnalyticsReport;
use App\Reports\ReportFilters;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Admin → Analytics (App\Reports\AnalyticsReport): every staff member; a seller's figures cover only the bookings
 * assigned to them (ReportFilters), as in the reports.
 */
class AnalyticsController extends Controller
{
    public function show(Request $request): View
    {
        $filters = $this->filters($request);
        $report = new AnalyticsReport;

        return view('admin.analytics.show', [
            'report' => $report,
            'class' => AnalyticsReport::class,
            'filters' => $filters,
            'options' => ReportController::options($request->user()),
        ] + $report->data($filters, $request));
    }

    /** The same figures as a formatted Excel workbook. */
    public function export(Request $request): BinaryFileResponse
    {
        $filters = $this->filters($request);
        $filename = 'analytics-'.$filters->from->toDateString().'_'.$filters->to->toDateString().'.xlsx';

        return response()->download((new AnalyticsReport)->workbook($filters)->save(), $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    private function filters(Request $request): ReportFilters
    {
        $request->validate(['currency' => ['nullable', 'in:usd,egp']]);

        return ReportFilters::fromRequest($request, AnalyticsReport::defaultPreset(), AnalyticsReport::filters(), AnalyticsReport::compares());
    }
}
