<?php

namespace App\Http\Controllers;

use App\Models\HrAttendancePolicy;
use App\Models\HrEmployee;
use App\Services\HrComplianceReportBuilder;
use App\Services\HrNteWordBuilder;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class HrComplianceReportController extends Controller
{
    public function index(Request $request, HrComplianceReportBuilder $builder): View
    {
        $cutoffSettings = DB::table('hr_compliance_cutoff_settings')->first();
        $firstCutoffDay = (int) ($cutoffSettings?->first_cutoff_day ?? 5);
        $secondCutoffDay = (int) ($cutoffSettings?->second_cutoff_day ?? 20);
        $cutoffSelection = $request->validate([
            'cutoff_type' => ['nullable', Rule::in(['first', 'second'])],
            'cutoff_month' => ['nullable', 'required_with:cutoff_type', 'integer', 'between:1,12'],
            'cutoff_year' => ['nullable', 'required_with:cutoff_type', 'integer', 'between:2000,2100'],
        ]);
        if (! empty($cutoffSelection['cutoff_type'])) {
            $month = (int) $cutoffSelection['cutoff_month'];
            $year = (int) $cutoffSelection['cutoff_year'];
            $periodMonth = CarbonImmutable::create($year, $month, 1, 0, 0, 0, 'Asia/Manila');
            $previousMonth = $periodMonth->subMonth();
            $request->merge($cutoffSelection['cutoff_type'] === 'first'
                ? ['start_date' => $previousMonth->setDay($secondCutoffDay + 1)->toDateString(),
                    'end_date' => $periodMonth->setDay($firstCutoffDay)->toDateString()]
                : ['start_date' => $periodMonth->setDay($firstCutoffDay + 1)->toDateString(),
                    'end_date' => $periodMonth->setDay($secondCutoffDay)->toDateString()]);
        }
        $filters = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before:today'],
            'finding_type' => ['nullable', 'required_with:frequency', Rule::in(['tardiness', 'absence', 'undertime', 'possible_awol'])],
            'frequency' => ['nullable', 'required_with:finding_type', 'integer', 'min:1', 'max:367'],
        ]);
        $filters = array_merge($filters, $cutoffSelection);
        $end = CarbonImmutable::parse($filters['end_date'] ?? now('Asia/Manila')->subDay()->toDateString());
        $start = CarbonImmutable::parse($filters['start_date'] ?? $end->subDays(29)->toDateString());
        abort_if($start->diffInDays($end) > 366, 422, 'Choose a date range of 366 days or less.');
        $employeeQuery = HrEmployee::query()->whereJsonLength('scheduled_workdays', '>', 0);
        if (! empty($filters['finding_type'])) {
            $matchingEmployeeIds = [];
            HrEmployee::query()->whereJsonLength('scheduled_workdays', '>', 0)
                ->chunkById(100, function (Collection $employeeChunk) use ($builder, $start, $end, $filters, &$matchingEmployeeIds): void {
                    $findings = $builder->build($employeeChunk, $start, $end);
                    foreach ($employeeChunk as $employee) {
                        if (count($findings[$employee->id][$filters['finding_type']]) >= (int) $filters['frequency']) {
                            $matchingEmployeeIds[] = $employee->id;
                        }
                    }
                });
            $employeeQuery->whereIn('id', $matchingEmployeeIds);
        }
        $employees = $employeeQuery->orderBy('full_name')->orderBy('id')->paginate(25)->appends($filters);

        return view('hr.compliance-report', [
            'employees' => $employees,
            'findings' => $builder->build($employees->getCollection(), $start, $end, true),
            'filters' => ['start_date' => $start->toDateString(), 'end_date' => $end->toDateString(),
                'finding_type' => $filters['finding_type'] ?? '', 'frequency' => $filters['frequency'] ?? '',
                'cutoff_type' => $filters['cutoff_type'] ?? '',
                'cutoff_month' => $filters['cutoff_month'] ?? now('Asia/Manila')->month,
                'cutoff_year' => $filters['cutoff_year'] ?? now('Asia/Manila')->year],
            'cutoffSettings' => ['first_cutoff_day' => $firstCutoffDay, 'second_cutoff_day' => $secondCutoffDay],
        ]);
    }

    public function updateCutoffSettings(Request $request): RedirectResponse
    {
        $settings = $request->validate([
            'first_cutoff_day' => ['required', 'integer', 'between:1,27'],
            'second_cutoff_day' => ['required', 'integer', 'gt:first_cutoff_day', 'between:2,28'],
        ]);
        DB::table('hr_compliance_cutoff_settings')->updateOrInsert(['id' => 1], $settings);

        return to_route('hr.compliance-report.index')->with('status', 'Cutoff days saved.');
    }

    public function nte(Request $request, HrEmployee $employee, HrComplianceReportBuilder $builder, HrNteWordBuilder $wordBuilder): Response
    {
        $data = $request->validate([
            'finding_type' => ['required', Rule::in(['tardiness', 'absence', 'undertime', 'possible_awol'])],
            'start_date' => ['required', 'date_format:Y-m-d', 'before:today'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before:today'],
            'format' => ['nullable', Rule::in(['pdf', 'word'])],
        ]);
        $start = CarbonImmutable::parse($data['start_date']);
        $end = CarbonImmutable::parse($data['end_date']);
        abort_if($start->diffInDays($end) > 366, 422, 'Choose a date range of 366 days or less.');
        $findings = $builder->build(collect([$employee]), $start, $end)[$employee->id][$data['finding_type']];
        abort_if($findings === [], 404);
        $responseDays = HrAttendancePolicy::query()->where('rule_type', $data['finding_type'])->value('response_deadline_days') ?? 5;
        $generatedOn = CarbonImmutable::now('Asia/Manila');
        $findingLabel = HrAttendancePolicy::TYPES[$data['finding_type']];
        $referenceNumber = 'HRDNTE_'.$generatedOn->format('mdY').'_'.str_pad((string) $employee->id, 3, '0', STR_PAD_LEFT);
        $filename = 'Draft-NTE-'.$employee->id.'-'.$data['finding_type'];

        if (($data['format'] ?? 'pdf') === 'word') {
            return response($wordBuilder->build($employee, $findings, $data['finding_type'], $findingLabel,
                (int) $responseDays, $generatedOn, $referenceNumber), 200, [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'Content-Disposition' => 'attachment; filename="'.$filename.'.docx"',
                ]);
        }

        return Pdf::loadView('hr.cases.nte-pdf', [
            'employee' => $employee,
            'findings' => $findings,
            'findingType' => $data['finding_type'],
            'findingLabel' => $findingLabel,
            'responseDays' => $responseDays,
            'generatedOn' => $generatedOn,
            'referenceNumber' => $referenceNumber,
        ])->setOption('fontDir', storage_path('framework/cache'))
            ->setOption('fontCache', storage_path('framework/cache'))
            ->setPaper('a4', 'portrait')->download($filename.'.pdf');
    }
}
