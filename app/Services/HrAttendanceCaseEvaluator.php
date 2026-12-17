<?php

namespace App\Services;

use App\Models\HrApprovedLeave;
use App\Models\HrAttendanceCase;
use App\Models\HrAttendancePolicy;
use App\Models\HrEmployee;
use App\Models\HrHoliday;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class HrAttendanceCaseEvaluator
{
    /** @return array{created:int,skipped:int} */
    public function evaluate(CarbonImmutable $through): array
    {
        $created = 0;
        $skipped = 0;
        $policies = HrAttendancePolicy::query()->where('enabled', true)->get();
        if ($policies->isEmpty()) {
            return compact('created', 'skipped');
        }
        $from = $through->subDays(min(90, $policies->max('review_period_days') ?? 1) - 1);
        $holidays = HrHoliday::query()->whereBetween('holiday_on', [$from->toDateString(), $through->toDateString()])
            ->where('type', '!=', 'special_working')->get(['holiday_on'])
            ->keyBy(fn (HrHoliday $holiday): string => $holiday->holiday_on);
        foreach (HrEmployee::query()->where('status', 'active')->whereNotNull('bio_id')->cursor() as $employee) {
            if (empty($employee->scheduled_workdays)) {
                continue;
            }
            $leaves = HrApprovedLeave::query()->where('hr_employee_id', $employee->id)
                ->whereDate('starts_on', '<=', $through->toDateString())->whereDate('ends_on', '>=', $from->toDateString())->get();
            $punches = DB::table('mmc_attendance_punches')->where('employee_id', $employee->bio_id)
                ->whereBetween('punched_at', [$from->toDateString().' 00:00:00', $through->addDay()->toDateString().' 23:59:59'])
                ->orderBy('punched_at')->get()->groupBy(fn (object $punch): string => substr($punch->punched_at, 0, 10));
            $findings = [];
            for ($date = $from; $date->lessThanOrEqualTo($through); $date = $date->addDay()) {
                $day = $date->toDateString();
                if (! in_array($date->format('l'), $employee->scheduled_workdays, true)
                    || $date->lessThan($employee->hire_date?->toImmutable() ?? $from)
                    || $holidays->has($day)
                    || $leaves->contains(fn (HrApprovedLeave $leave): bool => $leave->starts_on->toDateString() <= $day && $leave->ends_on->toDateString() >= $day)) {
                    continue;
                }
                $dayPunches = $punches->get($day, collect());
                $in = $dayPunches->firstWhere('punch_code', 0);
                $out = $dayPunches->last(fn (object $punch): bool => (int) $punch->punch_code === 1);
                $overnight = $employee->scheduled_start_time && $employee->scheduled_end_time
                    && $employee->scheduled_end_time <= $employee->scheduled_start_time;
                if ($overnight) {
                    $out = $punches->get($date->addDay()->toDateString(), collect())
                        ->first(fn (object $punch): bool => (int) $punch->punch_code === 1) ?? $out;
                }
                $supportPunches = $dayPunches->when($out && ! $dayPunches->contains('id', $out->id), fn ($collection) => $collection->push($out));
                $base = ['date' => $day, 'schedule' => ['start' => $employee->scheduled_start_time, 'end' => $employee->scheduled_end_time],
                    'punches' => $supportPunches->map(fn (object $punch): array => ['id' => $punch->id, 'punched_at' => $punch->punched_at, 'punch_code' => $punch->punch_code])->values()->all(),
                    'approved_leave' => false];
                if ($dayPunches->isEmpty()) {
                    $findings['absence'][$day] = $base;
                    $findings['possible_awol'][$day] = $base;

                    continue;
                }
                if ($in === null || $out === null) {
                    $findings['missed_punch'][$day] = $base;
                }
                if ($in && $employee->scheduled_start_time) {
                    $minutes = CarbonImmutable::parse($day.' '.$employee->scheduled_start_time)->diffInMinutes(CarbonImmutable::parse($in->punched_at), false);
                    if ($minutes > 0) {
                        $findings['tardiness'][$day] = $base + ['minutes' => (int) $minutes];
                    }
                }
                if ($out && $employee->scheduled_end_time) {
                    $end = CarbonImmutable::parse($day.' '.$employee->scheduled_end_time);
                    if ($overnight) {
                        $end = $end->addDay();
                    }
                    $minutes = CarbonImmutable::parse($out->punched_at)->diffInMinutes($end, false);
                    if ($minutes > 0) {
                        $findings['undertime'][$day] = $base + ['minutes' => (int) $minutes];
                    }
                }
            }
            foreach ($policies as $policy) {
                $incidents = $findings[$policy->rule_type] ?? [];
                $minimumMinutes = in_array($policy->rule_type, ['tardiness', 'undertime'], true)
                    ? $policy->threshold_minutes + 1 : 0;
                foreach ($incidents as $day => $record) {
                    if ($day !== $through->toDateString()) {
                        continue;
                    }
                    if ($policy->rule_type === 'absence') {
                        $awolPolicy = $policies->first(fn (HrAttendancePolicy $candidate): bool => $candidate->rule_type === 'possible_awol');
                        $awolFrom = $awolPolicy ? CarbonImmutable::parse($day)->subDays($awolPolicy->review_period_days - 1)->toDateString() : null;
                        $awolCount = count(array_filter($findings['possible_awol'] ?? [], fn (string $date): bool => $date >= $awolFrom && $date <= $day, ARRAY_FILTER_USE_KEY));
                        if ($awolPolicy && $awolCount >= $awolPolicy->threshold_occurrences) {
                            continue;
                        }
                    }
                    $windowStart = CarbonImmutable::parse($day)->subDays($policy->review_period_days - 1)->toDateString();
                    $support = array_filter($incidents, fn (array $finding, string $date): bool => $date >= $windowStart && $date <= $day
                        && ($finding['minutes'] ?? 0) >= $minimumMinutes, ARRAY_FILTER_USE_BOTH);
                    if (count($support) < $policy->threshold_occurrences || ($record['minutes'] ?? 0) < $minimumMinutes) {
                        continue;
                    }
                    $newCase = DB::transaction(function () use ($employee, $policy, $day, $support): bool {
                        $case = HrAttendanceCase::query()->firstOrCreate(
                            ['hr_employee_id' => $employee->id, 'hr_attendance_policy_id' => $policy->id, 'incident_on' => $day],
                            ['status' => 'draft', 'supporting_records' => array_values($support), 'policy_snapshot' => $policy->toArray(),
                                'nte_draft' => "DRAFT — FOR HR REVIEW ONLY\n\nEmployee: {$employee->full_name}\nDate: {$day}\nConcern: ".HrAttendancePolicy::TYPES[$policy->rule_type]."\n\nPlease review the attendance records and approved leave before issuing any notice."]
                        );
                        if ($case->wasRecentlyCreated) {
                            DB::table('hr_attendance_case_events')->insert(['hr_attendance_case_id' => $case->id, 'action' => 'draft_created', 'details' => json_encode(['policy' => $policy->toArray()]), 'created_at' => now()]);
                        }

                        return $case->wasRecentlyCreated;
                    });
                    if ($newCase) {
                        $created++;
                    } else {
                        $skipped++;
                    }
                }
            }
        }

        return compact('created', 'skipped');
    }
}
