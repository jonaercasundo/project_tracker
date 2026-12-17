<?php

namespace App\Http\Controllers;

use App\Models\HrEmployee;
use App\Services\HrComplianceReportBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class HrAttendanceAnalyticsController extends Controller
{
    public function index(Request $request, HrComplianceReportBuilder $builder): View
    {
        $filters = $request->validate([
            'metric' => ['nullable', Rule::in(['tardiness', 'absence', 'half_day'])],
            'interval' => ['nullable', Rule::in(['daily', 'weekly', 'monthly', 'yearly'])],
            'employee_id' => ['nullable', 'integer', Rule::exists('hr_employees', 'id')],
            'start_date' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before:today'],
        ]);
        $interval = $filters['interval'] ?? 'weekly';
        $end = CarbonImmutable::parse($filters['end_date'] ?? now('Asia/Manila')->subDay()->toDateString());
        $defaultStart = match ($interval) {
            'daily' => $end->subDays(29),
            'weekly' => $end->startOfWeek()->subWeeks(11),
            'monthly' => $end->startOfMonth()->subMonths(11),
            'yearly' => $end->startOfYear()->subYears(4),
        };
        $start = CarbonImmutable::parse($filters['start_date'] ?? $defaultStart->toDateString());
        $maxRangeDays = match ($interval) {
            'daily' => 366,
            'weekly' => 730,
            'monthly', 'yearly' => 1826,
        };
        abort_if($start->greaterThan($end) || $start->diffInDays($end) > $maxRangeDays, 422, 'Choose a shorter date range for this interval.');

        $metric = $filters['metric'] ?? 'tardiness';
        $employees = HrEmployee::query()->whereJsonLength('scheduled_workdays', '>', 0)
            ->orderBy('full_name')->get(['id', 'full_name']);
        $periods = [];
        for ($period = $this->periodStart($start, $interval); $period->lessThanOrEqualTo($end); $period = $this->nextPeriod($period, $interval)) {
            $key = $period->toDateString();
            $periods[$key] = ['start' => $key, 'label' => $this->periodLabel($period, $interval), 'count' => 0];
        }

        $employeeQuery = HrEmployee::query()->whereJsonLength('scheduled_workdays', '>', 0);
        if (! empty($filters['employee_id'])) {
            $employeeQuery->whereKey($filters['employee_id']);
        }
        $punchedPeriods = [];
        $employeeQuery->chunkById(100, function (Collection $employeeChunk) use ($builder, $start, $end, $metric, $interval, &$periods, &$punchedPeriods): void {
            $findings = $builder->build($employeeChunk, $start, $end);
            foreach ($employeeChunk as $employee) {
                foreach ($findings[$employee->id][$metric] as $finding) {
                    $periodKey = $this->periodStart(CarbonImmutable::parse($finding['date']), $interval)->toDateString();
                    $periods[$periodKey]['count']++;
                }
            }
            if ($metric !== 'absence') {
                $bioIds = $employeeChunk->pluck('bio_id')->filter()->all();
                if ($bioIds !== []) {
                    $punchDates = DB::table('mmc_attendance_punches')->whereIn('employee_id', $bioIds)
                        ->whereBetween('punched_at', [$start->toDateString().' 00:00:00', $end->toDateString().' 23:59:59'])
                        ->selectRaw('DATE(punched_at) as punch_date')->distinct()->pluck('punch_date');
                    foreach ($punchDates as $punchDate) {
                        $periodKey = $this->periodStart(CarbonImmutable::parse($punchDate), $interval)->toDateString();
                        $punchedPeriods[$periodKey] = true;
                    }
                }
            }
        });

        if ($metric !== 'absence') {
            $periods = array_filter($periods, fn (string $key): bool => isset($punchedPeriods[$key]), ARRAY_FILTER_USE_KEY);
        }
        $periods = array_values($periods);
        $counts = array_column($periods, 'count');
        $chartWidth = max(760, count($periods) * match ($interval) {
            'daily' => 38,
            'weekly' => 54,
            'monthly' => 70,
            'yearly' => 100,
        });
        $axisMaximum = max(1, ...$counts);
        $plotWidth = $chartWidth - 88;
        $points = [];
        foreach ($periods as $index => $period) {
            $points[] = [
                'x' => 56 + ($plotWidth * $index / max(1, count($periods) - 1)),
                'y' => 226 - (180 * $period['count'] / $axisMaximum),
                'count' => $period['count'],
                'label' => $period['label'],
            ];
        }
        $comparisonWindow = min(4, intdiv(count($periods), 2));
        $previousCount = $comparisonWindow > 0 ? array_sum(array_slice($counts, -2 * $comparisonWindow, $comparisonWindow)) : null;
        $recentCount = $comparisonWindow > 0 ? array_sum(array_slice($counts, -$comparisonWindow)) : null;

        return view('hr.attendance-analytics', [
            'employees' => $employees,
            'filters' => ['metric' => $metric, 'interval' => $interval, 'employee_id' => $filters['employee_id'] ?? '',
                'start_date' => $start->toDateString(), 'end_date' => $end->toDateString()],
            'metricLabel' => ['tardiness' => 'Late', 'absence' => 'Absences', 'half_day' => 'Half day'][$metric],
            'periods' => $periods,
            'total' => array_sum($counts),
            'comparisonWindow' => $comparisonWindow,
            'previousCount' => $previousCount,
            'recentCount' => $recentCount,
            'chartWidth' => $chartWidth,
            'axisMaximum' => $axisMaximum,
            'points' => $points,
            'labelEvery' => max(1, (int) ceil(count($periods) / 24)),
            'pointString' => implode(' ', array_map(fn (array $point): string => $point['x'].','.$point['y'], $points)),
        ]);
    }

    private function periodStart(CarbonImmutable $date, string $interval): CarbonImmutable
    {
        return match ($interval) {
            'daily' => $date->startOfDay(),
            'weekly' => $date->startOfWeek(),
            'monthly' => $date->startOfMonth(),
            'yearly' => $date->startOfYear(),
        };
    }

    private function nextPeriod(CarbonImmutable $date, string $interval): CarbonImmutable
    {
        return match ($interval) {
            'daily' => $date->addDay(),
            'weekly' => $date->addWeek(),
            'monthly' => $date->addMonth(),
            'yearly' => $date->addYear(),
        };
    }

    private function periodLabel(CarbonImmutable $date, string $interval): string
    {
        return match ($interval) {
            'daily', 'weekly' => $date->format('M j'),
            'monthly' => $date->format('M Y'),
            'yearly' => $date->format('Y'),
        };
    }
}
