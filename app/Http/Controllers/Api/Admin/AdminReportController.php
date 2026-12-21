<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminReportService;
use Illuminate\Http\Request;

class AdminReportController extends Controller
{
    public function index(AdminReportService $reports)
    {
        return response()->json(['data' => $reports->catalog()]);
    }

    public function show(Request $request, string $report, AdminReportService $reports)
    {
        return response()->json($reports->build($report, $this->filters($request)));
    }

    public function excel(Request $request, string $report, AdminReportService $reports)
    {
        $payload = $reports->build($report, $this->filters($request));
        $name = $report.'-'.($payload['from'] ?: 'start').'-'.($payload['to'] ?: 'latest').'.csv';

        return response($reports->csv($payload), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'q' => 'nullable|string|max:80',
            'ledger' => 'nullable|string|max:40',
            'category' => 'nullable|string|max:40',
            'mode' => 'nullable|string|max:40',
            'employee' => 'nullable|string|max:120',
            'client' => 'nullable|string|max:160',
            'department' => 'nullable|string|max:80',
            'status' => 'nullable|string|max:40',
            'kind' => 'nullable|string|max:40',
            'client_type' => 'nullable|string|max:20',
            'rider' => 'nullable|string|max:120',
            'operation' => 'nullable|string|max:40',
            'batch_status' => 'nullable|string|max:40',
            'floor_status' => 'nullable|string|max:40',
            'from_status' => 'nullable|string|max:40',
            'to_status' => 'nullable|string|max:40',
            'leg' => 'nullable|string|max:20',
            'state' => 'nullable|string|max:20',
            'payment_status' => 'nullable|string|max:40',
            'gst_rate' => 'nullable|string|max:10',
            'gst_inclusive' => 'nullable|string|max:20',
        ]);
    }
}
