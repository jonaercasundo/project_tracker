<?php

namespace App\Http\Controllers;

use App\Models\HrApprovedLeave;
use App\Models\HrAttendanceCase;
use App\Models\HrAttendancePolicy;
use App\Models\HrEmployee;
use App\Models\HrHoliday;
use App\Services\HrAttendanceCaseEvaluator;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HrAttendanceCaseController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['evaluate_date' => ['nullable', 'date_format:Y-m-d', 'before:today']]);

        return view('hr.cases.index', [
            'evaluationDate' => $filters['evaluate_date'] ?? now('Asia/Manila')->subDay()->toDateString(),
            'policies' => HrAttendancePolicy::query()->orderBy('id')->get()->keyBy('rule_type'),
            'cases' => HrAttendanceCase::query()->with(['employee', 'policy'])->latest('id')->paginate(25),
            'employees' => HrEmployee::query()->where('status', 'active')->orderBy('full_name')->get(['id', 'full_name', 'company', 'employee_number']),
            'leaves' => HrApprovedLeave::query()->latest('id')->limit(20)->get(),
        ]);
    }

    public function savePolicy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'rule_type' => ['required', Rule::in(array_keys(HrAttendancePolicy::TYPES))],
            'enabled' => ['required', 'boolean'], 'threshold_minutes' => ['required', 'integer', 'min:0', 'max:1440'],
            'threshold_occurrences' => ['required', 'integer', 'min:1', 'max:90'],
            'review_period_days' => ['required', 'integer', 'min:1', 'max:90'],
            'escalation_level' => ['required', 'integer', 'min:1', 'max:10'],
            'response_deadline_days' => ['required', 'integer', 'min:1', 'max:90'],
        ]);
        abort_if($data['threshold_occurrences'] > $data['review_period_days'], 422, 'Occurrences cannot exceed review days.');
        if (! in_array($data['rule_type'], ['tardiness', 'undertime'], true)) {
            $data['threshold_minutes'] = 0;
        }
        HrAttendancePolicy::query()->updateOrCreate(['rule_type' => $data['rule_type']], $data);

        return to_route('hr.cases.index')->with('success', 'Attendance policy saved.');
    }

    public function saveLeave(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'hr_employee_id' => ['required', Rule::exists('hr_employees', 'id')],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'reason' => ['required', 'string', 'max:2000']]);
        HrApprovedLeave::query()->create($data + ['approved_by' => $request->user()->getAuthIdentifier()]);

        return to_route('hr.cases.index')->with('success', 'Approved leave recorded.');
    }

    public function evaluate(Request $request, HrAttendanceCaseEvaluator $evaluator): RedirectResponse
    {
        $data = $request->validate(['through' => ['required', 'date_format:Y-m-d', 'before:today']]);
        $result = $evaluator->evaluate(CarbonImmutable::parse($data['through']));

        return to_route('hr.cases.index')->with('success', "{$result['created']} draft cases created; {$result['skipped']} existing incidents skipped.");
    }

    public function show(HrAttendanceCase $case): View
    {
        return view('hr.cases.show', [
            'case' => $case->load(['employee', 'policy']),
            'events' => DB::table('hr_attendance_case_events')->where('hr_attendance_case_id', $case->id)->orderBy('id')->get(),
            'evidence' => DB::table('hr_attendance_case_evidence')->where('hr_attendance_case_id', $case->id)->orderBy('id')->get(),
            'approvedLeaves' => HrApprovedLeave::query()->where('hr_employee_id', $case->hr_employee_id)
                ->whereDate('starts_on', '<=', $case->incident_on->toDateString())
                ->whereDate('ends_on', '>=', $case->incident_on->toDateString())->get(),
        ]);
    }

    public function review(Request $request, HrAttendanceCase $case): RedirectResponse
    {
        abort_unless($case->status === 'draft', 409);
        abort_if(HrApprovedLeave::query()->where('hr_employee_id', $case->hr_employee_id)
            ->whereDate('starts_on', '<=', $case->incident_on->toDateString())
            ->whereDate('ends_on', '>=', $case->incident_on->toDateString())->exists(), 409, 'Approved leave now covers this incident. Review and dismiss the draft.');
        abort_if(HrHoliday::query()->whereDate('holiday_on', $case->incident_on->toDateString())
            ->where('type', '!=', 'special_working')->exists(), 409, 'A non-working holiday now covers this incident. Review and dismiss the draft.');
        $data = $request->validate(['nte' => ['required', 'string', 'min:20', 'max:20000']]);
        DB::transaction(function () use ($case, $request, $data): void {
            abort_unless(HrAttendanceCase::query()->whereKey($case->id)->lockForUpdate()->value('status') === 'draft', 409);
            $case->update(['nte_final' => $data['nte'], 'notice_approved_at' => now(),
                'notice_approved_by' => $request->user()->getAuthIdentifier(), 'status' => 'notice_approved']);
            $this->event($case, $request, 'notice_approved');
        });

        return to_route('hr.cases.show', $case)->with('success', 'Notice approved for delivery.');
    }

    public function dismiss(Request $request, HrAttendanceCase $case): RedirectResponse
    {
        abort_unless($case->status === 'draft', 409);
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:5000']]);
        DB::transaction(function () use ($case, $request, $data): void {
            abort_unless(HrAttendanceCase::query()->whereKey($case->id)->lockForUpdate()->value('status') === 'draft', 409);
            $case->update(['status' => 'dismissed']);
            $this->event($case, $request, 'draft_dismissed', $data);
        });

        return to_route('hr.cases.show', $case)->with('success', 'Draft dismissed after HR review.');
    }

    public function deliver(Request $request, HrAttendanceCase $case): RedirectResponse
    {
        abort_unless($case->status === 'notice_approved', 409);
        $data = $request->validate(['delivery_method' => ['required', 'string', 'max:100'],
            'delivery_reference' => ['required', 'string', 'max:2000'], 'delivered_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']]);
        DB::transaction(function () use ($case, $request, $data): void {
            abort_unless(HrAttendanceCase::query()->whereKey($case->id)->lockForUpdate()->value('status') === 'notice_approved', 409);
            $case->update(['status' => 'awaiting_response', 'notice_delivered_at' => $data['delivered_on'].' 12:00:00',
                'delivery_method' => $data['delivery_method'], 'delivery_reference' => $data['delivery_reference'],
                'response_due_on' => CarbonImmutable::parse($data['delivered_on'])->addDays($case->policy_snapshot['response_deadline_days'])->toDateString()]);
            $this->event($case, $request, 'notice_delivery_recorded', $data);
        });

        return to_route('hr.cases.show', $case)->with('success', 'Notice delivery recorded.');
    }

    public function respond(Request $request, HrAttendanceCase $case): RedirectResponse
    {
        abort_unless($case->status === 'awaiting_response', 409);
        $data = $request->validate(['response' => ['required', 'string', 'max:30000']]);
        DB::transaction(function () use ($case, $request, $data): void {
            abort_unless(HrAttendanceCase::query()->whereKey($case->id)->lockForUpdate()->value('status') === 'awaiting_response', 409);
            $case->update(['employee_response' => $data['response'], 'employee_responded_at' => now(), 'status' => 'response_received']);
            $this->event($case, $request, 'response_recorded');
        });

        return to_route('hr.cases.show', $case)->with('success', 'Employee response recorded.');
    }

    public function decide(Request $request, HrAttendanceCase $case): RedirectResponse
    {
        abort_unless($case->status === 'response_received' || ($case->status === 'awaiting_response' && $case->response_due_on?->isPast()), 409);
        $data = $request->validate(['decision' => ['required', Rule::in(['no_action', 'substantiated', 'inconclusive'])],
            'decision_document' => ['required', 'string', 'min:20', 'max:30000'], 'consequence' => ['nullable', 'string', 'max:5000']]);
        abort_if($data['decision'] !== 'substantiated' && filled($data['consequence'] ?? null), 422, 'A consequence requires a substantiated decision.');
        DB::transaction(function () use ($case, $request, $data): void {
            abort_unless(in_array(HrAttendanceCase::query()->whereKey($case->id)->lockForUpdate()->value('status'), ['response_received', 'awaiting_response'], true), 409);
            $case->update($data + ['status' => 'decided', 'decided_by' => $request->user()->getAuthIdentifier(), 'decided_at' => now()]);
            $this->event($case, $request, 'decision_approved', ['decision' => $data['decision'], 'consequence' => $data['consequence'] ?? null]);
        });

        return to_route('hr.cases.show', $case)->with('success', 'Final decision recorded.');
    }

    public function evidence(Request $request, HrAttendanceCase $case): RedirectResponse
    {
        abort_if($case->status === 'decided', 409);
        $data = $request->validate(['evidence' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240']]);
        $file = $data['evidence'];
        $path = $file->store('hr-attendance-cases/'.$case->id, 'local');
        $id = DB::table('hr_attendance_case_evidence')->insertGetId(['hr_attendance_case_id' => $case->id,
            'added_by' => $request->user()->getAuthIdentifier(), 'filename' => $file->getClientOriginalName(),
            'path' => $path, 'created_at' => now(), 'updated_at' => now()]);
        $this->event($case, $request, 'evidence_added', ['evidence_id' => $id]);

        return to_route('hr.cases.show', $case)->with('success', 'Evidence added.');
    }

    public function downloadEvidence(HrAttendanceCase $case, int $evidence): StreamedResponse
    {
        $record = DB::table('hr_attendance_case_evidence')->where('hr_attendance_case_id', $case->id)
            ->where('id', $evidence)->first();
        abort_if($record === null, 404);

        return Storage::disk('local')->download($record->path, $record->filename);
    }

    public function document(HrAttendanceCase $case, string $type): View
    {
        abort_unless(in_array($type, ['nte', 'decision'], true), 404);
        abort_unless($type === 'nte' ? $case->nte_final !== null : $case->status === 'decided', 404);

        return view('hr.cases.document', ['case' => $case->load('employee'), 'type' => $type]);
    }

    /** @param array<string, mixed> $details */
    private function event(HrAttendanceCase $case, Request $request, string $action, array $details = []): void
    {
        DB::table('hr_attendance_case_events')->insert(['hr_attendance_case_id' => $case->id,
            'actor_id' => $request->user()->getAuthIdentifier(), 'action' => $action,
            'details' => $details ? json_encode($details) : null, 'created_at' => now()]);
    }
}
