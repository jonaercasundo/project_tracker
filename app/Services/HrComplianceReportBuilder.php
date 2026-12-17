<?php

namespace App\Services;

use App\Models\HrApprovedLeave;
use App\Models\HrAttendanceCase;
use App\Models\HrAttendancePolicy;
use App\Models\HrEmployee;
use App\Models\HrHoliday;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class HrComplianceReportBuilder
{
    /**
     * @param  Collection<int, HrEmployee>  $employees
     * @return array<int, array<string, list<array<string, mixed>>>>
     */
    public function build(Collection $employees, CarbonImmutable $start, CarbonImmutable $end, bool $includeDailyStatus = false): array
    {
        $employeeIds = $employees->pluck('id')->all();
        $bioIds = $employees->pluck('bio_id')->filter()->all();
        $policies = HrAttendancePolicy::query()->get()->keyBy('rule_type');
        $awolPolicy = $policies->get('possible_awol');
        $calculationStart = $awolPolicy?->enabled
            ? $start->subDays($awolPolicy->review_period_days - 1) : $start;
        $leaves = HrApprovedLeave::query()->whereIn('hr_employee_id', $employeeIds)
            ->whereDate('starts_on', '<=', $end->toDateString())
            ->whereDate('ends_on', '>=', $calculationStart->toDateString())->get()->groupBy('hr_employee_id');
        $holidays = HrHoliday::query()->whereBetween('holiday_on', [$calculationStart->toDateString(), $end->toDateString()])
            ->where('type', '!=', 'special_working')->get(['holiday_on', 'name'])
            ->keyBy(fn (HrHoliday $holiday): string => $holiday->holiday_on);
        $punches = DB::table('mmc_attendance_punches')->whereIn('employee_id', $bioIds)
            ->whereBetween('punched_at', [$calculationStart->toDateString().' 00:00:00', $end->addDay()->toDateString().' 23:59:59'])
            ->orderBy('punched_at')->get()->groupBy('employee_id');
        $cases = HrAttendanceCase::query()->with('policy')->whereIn('hr_employee_id', $employeeIds)
            ->whereDate('incident_on', '>=', $start->toDateString())
            ->whereDate('incident_on', '<=', $end->toDateString())
            ->latest('id')->get()->keyBy(fn (HrAttendanceCase $case): string => $case->hr_employee_id.'|'.$case->policy->rule_type.'|'.$case->incident_on->toDateString());

        $report = [];
        foreach ($employees as $employee) {
            $details = ['tardiness' => [], 'absence' => [], 'undertime' => [], 'possible_awol' => [], 'half_day' => [], 'daily_status' => []];
            if (empty($employee->scheduled_workdays)) {
                $report[$employee->id] = $details;

                continue;
            }
            $employeePunches = ($employee->bio_id ? $punches->get($employee->bio_id, collect()) : collect())
                ->groupBy(fn (object $punch): string => substr($punch->punched_at, 0, 10));
            $employeeLeaves = $leaves->get($employee->id, collect());
            $absenceDates = [];
            for ($day = $calculationStart; $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
                $date = $day->toDateString();
                if ($day->lessThan($employee->hire_date?->toImmutable() ?? $calculationStart)) {
                    continue;
                }
                if ($holidays->has($date)) {
                    if ($includeDailyStatus && $day->greaterThanOrEqualTo($start)) {
                        $details['daily_status'][] = $this->status($date, 'Holiday', $holidays->get($date)->name);
                    }

                    continue;
                }
                if (! in_array($day->format('l'), $employee->scheduled_workdays, true)) {
                    if ($includeDailyStatus && $day->greaterThanOrEqualTo($start)) {
                        $details['daily_status'][] = $this->status($date, 'Day off', 'Not a scheduled workday.');
                    }

                    continue;
                }
                if ($employeeLeaves->contains(fn (HrApprovedLeave $leave): bool => $leave->starts_on->toDateString() <= $date && $leave->ends_on->toDateString() >= $date)) {
                    if ($includeDailyStatus && $day->greaterThanOrEqualTo($start)) {
                        $details['daily_status'][] = $this->status($date, 'Approved leave', 'Approved leave covers this date.');
                    }

                    continue;
                }
                $dayPunches = $employeePunches->get($date, collect());
                $clockIn = $dayPunches->first(fn (object $punch): bool => (int) $punch->punch_code === 0);
                $clockOut = $dayPunches->last(fn (object $punch): bool => (int) $punch->punch_code === 1);
                $overnight = $employee->scheduled_start_time && $employee->scheduled_end_time
                    && $employee->scheduled_end_time <= $employee->scheduled_start_time;
                if ($overnight) {
                    $clockOut = $employeePunches->get($day->addDay()->toDateString(), collect())
                        ->first(fn (object $punch): bool => (int) $punch->punch_code === 1) ?? $clockOut;
                }
                if ($dayPunches->isEmpty()) {
                    $absenceDates[] = $date;
                    if ($day->lessThan($start)) {
                        continue;
                    }
                    $reason = $employee->bio_id
                        ? 'No punch on a scheduled workday; verify attendance and approved leave.'
                        : 'No biometric ID assigned; verify attendance manually.';
                    if ($includeDailyStatus) {
                        $details['daily_status'][] = $this->status($date, 'Absent', $reason);
                    }
                    $details['absence'][] = $this->detail($employee, 'absence', $date, 'No punch', $reason, $cases, null, null);
                    if ($awolPolicy?->enabled && $employee->bio_id) {
                        $windowStart = $day->subDays($awolPolicy->review_period_days - 1)->toDateString();
                        $occurrences = count(array_filter($absenceDates, fn (string $missing): bool => $missing >= $windowStart));
                        if ($occurrences >= $awolPolicy->threshold_occurrences) {
                            $details['possible_awol'][] = $this->detail($employee, 'possible_awol', $date, 'No punch',
                                "{$occurrences} unverified scheduled days in the review period. Possible AWOL review only; HR must verify before any determination.", $cases, null, null);
                        }
                    }

                    continue;
                }
                if ($day->lessThan($start)) {
                    continue;
                }
                if ($includeDailyStatus) {
                    $details['daily_status'][] = $this->status($date, 'Punch recorded', 'Attendance punches recorded for this day.', $clockIn, $clockOut);
                }
                $noon = CarbonImmutable::parse($date.' 12:00:00');
                $isHalfDay = $clockIn && $employee->scheduled_start_time
                    && CarbonImmutable::parse($date.' '.$employee->scheduled_start_time)->lessThan($noon)
                    && CarbonImmutable::parse($clockIn->punched_at)->greaterThanOrEqualTo($noon);
                if ($clockIn && $clockOut && $employee->scheduled_start_time && $employee->scheduled_end_time) {
                    $scheduledStart = CarbonImmutable::parse($date.' '.$employee->scheduled_start_time);
                    $scheduledEnd = CarbonImmutable::parse($date.' '.$employee->scheduled_end_time);
                    if ($overnight) {
                        $scheduledEnd = $scheduledEnd->addDay();
                    }
                    $scheduledMinutes = $scheduledStart->diffInMinutes($scheduledEnd);
                    $workedMinutes = CarbonImmutable::parse($clockIn->punched_at)
                        ->diffInMinutes(CarbonImmutable::parse($clockOut->punched_at), false);
                    $isHalfDay = $isHalfDay || ($scheduledMinutes > 0 && $workedMinutes >= 0 && $workedMinutes < $scheduledMinutes / 2);
                }
                if ($isHalfDay) {
                    $details['half_day'][] = ['date' => $date];
                }
                if ($clockIn && $employee->scheduled_start_time) {
                    $minutes = (int) CarbonImmutable::parse($date.' '.$employee->scheduled_start_time)
                        ->diffInMinutes(CarbonImmutable::parse($clockIn->punched_at), false);
                    $grace = $policies->get('tardiness')?->threshold_minutes ?? 0;
                    if ($minutes > $grace) {
                        $details['tardiness'][] = $this->detail($employee, 'tardiness', $date,
                            substr($clockIn->punched_at, 11, 5).' IN', "{$minutes} minutes after scheduled start; {$grace}-minute grace period.", $cases, $clockIn, $clockOut, $isHalfDay);
                    }
                }
                if ($clockOut && $employee->scheduled_end_time) {
                    $scheduledEnd = CarbonImmutable::parse($date.' '.$employee->scheduled_end_time);
                    if ($overnight) {
                        $scheduledEnd = $scheduledEnd->addDay();
                    }
                    $minutes = (int) CarbonImmutable::parse($clockOut->punched_at)->diffInMinutes($scheduledEnd, false);
                    $grace = $policies->get('undertime')?->threshold_minutes ?? 0;
                    if ($minutes > $grace) {
                        $details['undertime'][] = $this->detail($employee, 'undertime', $date,
                            substr($clockOut->punched_at, 11, 5).' OUT', "{$minutes} minutes before scheduled end; {$grace}-minute grace period.", $cases, $clockIn, $clockOut, $isHalfDay);
                    }
                }
            }
            $report[$employee->id] = $details;
        }

        return $report;
    }

    /** @return array{date:string,status:string,reason:string,time_in:?string,time_out:?string} */
    private function status(string $date, string $status, string $reason, ?object $clockIn = null, ?object $clockOut = null): array
    {
        return ['date' => $date, 'status' => $status, 'reason' => $reason,
            'time_in' => $clockIn ? substr($clockIn->punched_at, 11, 5) : null,
            'time_out' => $clockOut ? substr($clockOut->punched_at, 11, 5) : null];
    }

    /**
     * @param  Collection<string, HrAttendanceCase>  $cases
     * @return array<string, mixed>
     */
    private function detail(HrEmployee $employee, string $type, string $date, string $time, string $reason, Collection $cases, ?object $clockIn, ?object $clockOut, bool $isHalfDay = false): array
    {
        $case = $cases->get($employee->id.'|'.$type.'|'.$date);

        return ['date' => $date, 'time' => $time,
            'time_in' => $clockIn ? substr($clockIn->punched_at, 11, 5) : null,
            'time_out' => $clockOut ? substr($clockOut->punched_at, 11, 5) : null,
            'is_half_day' => $isHalfDay,
            'reason' => $reason, 'case_status' => $case?->status,
            'action' => $case ? match ($case->status) {
                'draft' => 'Review NTE draft',
                'notice_approved' => 'Record notice delivery',
                'awaiting_response' => 'Record employee response',
                'response_received' => 'Review final decision',
                'decided' => 'View final decision',
                default => 'Review case',
            } : 'No case yet — open case management',
            'action_url' => $case ? route('hr.cases.show', $case) : route('hr.cases.index', ['evaluate_date' => $date])];
    }
}
