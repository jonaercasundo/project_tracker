<?php

namespace App\Http\Controllers;

use App\Models\HrEmployee;
use App\Services\HrComplianceReportBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class HrAttendanceAnalyticsController extends Controller
{
    public function index(Request $request, HrComplianceReportBuilder $builder): View
    {
        $filters = $request->validate([
            'metric' => ['nullable', Rule::in(['tardiness', 'absence', 'half_day'])],
            'employee_id' => ['nullable', 'integer', Rule::exists('hr_employees', 'id')],
            'start_date' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before:today'],
        ]);
        $end = CarbonImmutable::parse($filters['end_date'] ?? now('Asia/Manila')->subDay()->toDateString());
        $start = CarbonImmutable::parse($filters['start_date'] ?? $end->startOfWeek()->subWeeks(11)->toDateString());
        abort_if($start->greaterThan($end) || $start->diffInDays($end) > 366, 422, 'Choose a date range of 366 days or less.');

        $metric = $filters['metric'] ?? 'tardiness';
        $employees = HrEmployee::query()->orderBy('full_name')->get(['id', 'full_name']);
        $weeks = [];
        for ($week = $start->startOfWeek(); $week->lessThanOrEqualTo($end); $week = $week->addWeek()) {
            $key = $week->toDateString();
            $weeks[$key] = ['start' => $key, 'label' => $week->format('M j'), 'count' => 0];
        }

        $employeeQuery = HrEmployee::query();
        if (! empty($filters['employee_id'])) {
            $employeeQuery->whereKey($filters['employee_id']);
        }
        $employeeQuery->chunkById(100, function (Collection $employeeChunk) use ($builder, $start, $end, $metric, &$weeks): void {
            $findings = $builder->build($employeeChunk, $start, $end);
            foreach ($employeeChunk as $employee) {
                foreach ($findings[$employee->id][$metric] as $finding) {
                    $weekKey = CarbonImmutable::parse($finding['date'])->startOfWeek()->toDateString();
                    $weeks[$weekKey]['count']++;
                }
            }
        });

        $weeks = array_values($weeks);
        $counts = array_column($weeks, 'count');
        $chartWidth = max(760, count($weeks) * 54);
        $axisMaximum = max(1, ...$counts);
        $plotWidth = $chartWidth - 88;
        $points = [];
        foreach ($weeks as $index => $week) {
            $points[] = [
                'x' => 56 + ($plotWidth * $index / max(1, count($weeks) - 1)),
                'y' => 226 - (180 * $week['count'] / $axisMaximum),
                'count' => $week['count'],
                'label' => $week['label'],
            ];
        }
        $previousFour = count($weeks) >= 8 ? array_sum(array_slice($counts, -8, 4)) : null;
        $recentFour = count($weeks) >= 8 ? array_sum(array_slice($counts, -4)) : null;

        return view('hr.attendance-analytics', [
            'employees' => $employees,
            'filters' => ['metric' => $metric, 'employee_id' => $filters['employee_id'] ?? '',
                'start_date' => $start->toDateString(), 'end_date' => $end->toDateString()],
            'metricLabel' => ['tardiness' => 'Late', 'absence' => 'Absences', 'half_day' => 'Half day'][$metric],
            'weeks' => $weeks,
            'total' => array_sum($counts),
            'previousFour' => $previousFour,
            'recentFour' => $recentFour,
            'chartWidth' => $chartWidth,
            'axisMaximum' => $axisMaximum,
            'points' => $points,
            'pointString' => implode(' ', array_map(fn (array $point): string => $point['x'].','.$point['y'], $points)),
        ]);
    }
}
