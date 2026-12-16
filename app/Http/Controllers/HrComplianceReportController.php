<?php

namespace App\Http\Controllers;

use App\Models\HrEmployee;
use App\Services\HrComplianceReportBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class HrComplianceReportController extends Controller
{
    public function index(Request $request, HrComplianceReportBuilder $builder): View
    {
        $filters = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before:today'],
        ]);
        $end = CarbonImmutable::parse($filters['end_date'] ?? now('Asia/Manila')->subDay()->toDateString());
        $start = CarbonImmutable::parse($filters['start_date'] ?? $end->subDays(29)->toDateString());
        abort_if($start->diffInDays($end) > 366, 422, 'Choose a date range of 366 days or less.');
        $employees = HrEmployee::query()->orderBy('full_name')->orderBy('id')->paginate(25)->appends($filters);

        return view('hr.compliance-report', [
            'employees' => $employees,
            'findings' => $builder->build($employees->getCollection(), $start, $end),
            'filters' => ['start_date' => $start->toDateString(), 'end_date' => $end->toDateString()],
        ]);
    }
}
