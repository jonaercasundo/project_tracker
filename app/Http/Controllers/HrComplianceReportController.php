<?php

namespace App\Http\Controllers;

use App\Models\HrAttendanceCase;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class HrComplianceReportController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);

        $cases = HrAttendanceCase::query()
            ->with(['employee', 'policy'])
            ->whereIn('status', ['draft', 'notice_approved', 'awaiting_response', 'response_received'])
            ->when($filters['start_date'] ?? null, fn ($query, string $date) => $query->whereDate('incident_on', '>=', $date))
            ->when($filters['end_date'] ?? null, fn ($query, string $date) => $query->whereDate('incident_on', '<=', $date))
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->paginate(25)
            ->appends($filters)
            ->through(fn (HrAttendanceCase $case): array => [
                'case' => $case,
                'reason' => $this->reason($case),
                'nextAction' => match ($case->status) {
                    'draft' => 'Review evidence and approve or dismiss the draft',
                    'notice_approved' => 'Record notice delivery',
                    'awaiting_response' => 'Await or record employee response',
                    'response_received' => 'Review response and approve final decision',
                },
            ]);

        return view('hr.compliance-report', ['cases' => $cases, 'filters' => $filters]);
    }

    private function reason(HrAttendanceCase $case): string
    {
        $records = $case->supporting_records ?? [];
        $incident = collect($records)->firstWhere('date', $case->incident_on->toDateString())
            ?? ($records ? $records[array_key_last($records)] : null);
        $minutes = $incident['minutes'] ?? null;
        $description = match ($case->policy->rule_type) {
            'tardiness' => "Arrival was {$minutes} minutes after the scheduled start, beyond the configured grace period.",
            'undertime' => "Departure was {$minutes} minutes before the scheduled end, beyond the configured grace period.",
            'absence' => 'No punch was recorded on a scheduled workday, and no approved leave covered it when evaluated.',
            'possible_awol' => 'A scheduled workday had no recorded punch or approved leave. This is a possible AWOL review only, not an AWOL determination.',
            'missed_punch' => 'A scheduled workday is missing an IN or OUT punch.',
            default => 'Attendance requires HR review.',
        };

        $count = count($records);
        if ($count > 1) {
            $description .= " {$count} qualifying occurrences were found within the review period.";
        }

        return $description;
    }
}
