<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAttendancePrefixesRequest;
use App\Models\HrEmployee;
use App\Services\MmcAttendanceSync;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MmcAttendanceController extends Controller
{
    public function index(Request $request, MmcAttendanceSync $sync): View
    {
        $cutoffSettings = $this->cutoffSettings();
        $filters = $this->validatedFilters($request, $cutoffSettings);
        $mappings = DB::table('mmc_attendance_prefixes')->orderBy('prefix')->get();
        $page = $this->filteredPunches($filters, $mappings)->latest('punched_at')->latest('id')
            ->paginate(30)->withPath(route('hr.attendance.index'))->appends($filters);
        $employees = HrEmployee::query()->whereIn('bio_id', $page->pluck('employee_id'))
            ->get(['id', 'full_name', 'bio_id'])->keyBy('bio_id');

        return view('hr.attendance', [
            'employees' => $employees,
            'mappings' => $mappings,
            'companies' => HrEmployee::COMPANIES,
            'prefixes' => $mappings->pluck('company', 'prefix')->all(),
            'configured' => $sync->connection() !== null,
            'latest' => DB::table('mmc_attendance_syncs')->latest('id')->first(),
            'punches' => $page,
            'filters' => $filters,
            'cutoffSettings' => $cutoffSettings,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->validatedFilters($request, $this->cutoffSettings());
        $mappings = DB::table('mmc_attendance_prefixes')->orderBy('prefix')->get();
        $prefixes = $mappings->pluck('company', 'prefix')->all();
        $query = $this->filteredPunches($filters, $mappings)
            ->leftJoin('hr_employees', 'hr_employees.bio_id', '=', 'mmc_attendance_punches.employee_id')
            ->select('mmc_attendance_punches.*', 'hr_employees.full_name')
            ->orderBy('mmc_attendance_punches.employee_id')
            ->orderBy('mmc_attendance_punches.punched_at')->orderBy('mmc_attendance_punches.id');

        return response()->streamDownload(function () use ($query, $prefixes): void {
            $workbook = new Spreadsheet;
            try {
                $sheet = $workbook->getActiveSheet()->setTitle('Attendance');
                $headings = ['Company', 'bio_ID', 'Employee ID', 'Employee Name', 'Date', 'Time In', 'Time Out', 'Status'];
                foreach ($headings as $column => $heading) {
                    $sheet->setCellValueExplicit([$column + 1, 1], $heading, DataType::TYPE_STRING);
                }
                $rowNumber = 2;
                $currentDay = null;
                foreach ($query->cursor() as $punch) {
                    $bioId = (string) $punch->employee_id;
                    $recorded = CarbonImmutable::parse($punch->punched_at, 'Asia/Manila');
                    $date = $recorded->format('Y-m-d');
                    if ($currentDay !== null && ($currentDay['bio_id'] !== $bioId || $currentDay['date'] !== $date)) {
                        $this->writeExportRow($sheet, $rowNumber++, $currentDay, $prefixes);
                        $currentDay = null;
                    }
                    $currentDay ??= ['bio_id' => $bioId, 'employee_name' => $punch->full_name ?? '', 'date' => $date, 'time_in' => '', 'time_out' => ''];
                    if (in_array((int) $punch->punch_code, [0, 4], true) && $currentDay['time_in'] === '') {
                        $currentDay['time_in'] = $recorded->format('h:i:s A');
                    } elseif (in_array((int) $punch->punch_code, [1, 5], true)) {
                        $currentDay['time_out'] = $recorded->format('h:i:s A');
                    }
                }
                if ($currentDay !== null) {
                    $this->writeExportRow($sheet, $rowNumber++, $currentDay, $prefixes);
                }
                $sheet->freezePane('A2');
                $sheet->setAutoFilter('A1:H'.max(1, $rowNumber - 1));
                foreach (['A' => 17, 'B' => 17, 'C' => 22, 'D' => 32, 'E' => 17, 'F' => 17, 'G' => 17, 'H' => 26] as $column => $width) {
                    $sheet->getColumnDimension($column)->setWidth($width);
                }
                (new Xlsx($workbook))->save('php://output');
            } finally {
                $workbook->disconnectWorksheets();
            }
        }, 'attendance-'.now('Asia/Manila')->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /** @param array{bio_id: string, employee_name: string, date: string, time_in: string, time_out: string} $day
     * @param  array<string, string>  $prefixes
     */
    private function writeExportRow(Worksheet $sheet, int $rowNumber, array $day, array $prefixes): void
    {
        $bioId = $day['bio_id'];
        $company = ctype_digit($bioId) && strlen($bioId) >= 4 ? ($prefixes[substr($bioId, 0, 3)] ?? null) : null;
        $status = match (true) {
            $day['time_in'] === '' && $day['time_out'] === '' => 'Missing punch in and out',
            $day['time_in'] === '' => 'Missing punch in',
            $day['time_out'] === '' => 'Missing punch out',
            default => '',
        };
        $values = [$company ?? 'Unmapped', $bioId, $company ? $company.' - '.substr($bioId, 3) : 'Unmapped', $day['employee_name'], $day['date'], $day['time_in'], $day['time_out'], $status];
        foreach ($values as $column => $value) {
            $sheet->setCellValueExplicit([$column + 1, $rowNumber], $value, DataType::TYPE_STRING);
        }
    }

    /** @return array{first_cutoff_day: int, second_cutoff_day: int} */
    private function cutoffSettings(): array
    {
        $settings = DB::table('hr_compliance_cutoff_settings')->first();

        return ['first_cutoff_day' => (int) ($settings?->first_cutoff_day ?? 5), 'second_cutoff_day' => (int) ($settings?->second_cutoff_day ?? 20)];
    }

    /** @param array{first_cutoff_day: int, second_cutoff_day: int} $cutoffSettings
     * @return array<string, mixed>
     */
    private function validatedFilters(Request $request, array $cutoffSettings): array
    {
        $filters = $request->validate([
            'bio_id' => ['nullable', 'string', 'max:24'],
            'employee_id' => ['nullable', 'string', 'max:40'],
            'employee_name' => ['nullable', 'string', 'max:150'],
            'company' => ['nullable', Rule::in(HrEmployee::COMPANIES)],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'cutoff_type' => ['nullable', Rule::in(['first', 'second'])],
            'cutoff_month' => ['nullable', 'required_with:cutoff_type', 'integer', 'between:1,12'],
            'cutoff_year' => ['nullable', 'required_with:cutoff_type', 'integer', 'between:2000,2100'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);
        if (filled($filters['cutoff_type'] ?? null)) {
            $periodMonth = CarbonImmutable::create((int) $filters['cutoff_year'], (int) $filters['cutoff_month'], 1, 0, 0, 0, 'Asia/Manila');
            $filters['start_date'] = ($filters['cutoff_type'] === 'first' ? $periodMonth->subMonth()->setDay($cutoffSettings['second_cutoff_day'] + 1) : $periodMonth->setDay($cutoffSettings['first_cutoff_day'] + 1))->toDateString();
            $filters['end_date'] = $periodMonth->setDay($filters['cutoff_type'] === 'first' ? $cutoffSettings['first_cutoff_day'] : $cutoffSettings['second_cutoff_day'])->toDateString();
        }

        return $filters;
    }

    /** @param array<string, mixed> $filters
     * @param  Collection<int, object>  $mappings
     */
    private function filteredPunches(array $filters, Collection $mappings): Builder
    {
        $punches = DB::table('mmc_attendance_punches');
        if (filled($filters['bio_id'] ?? null)) {
            $punches->where('employee_id', $filters['bio_id']);
        }
        if (filled($filters['employee_id'] ?? null)) {
            $search = strtoupper(trim($filters['employee_id']));
            $ids = [];
            if (preg_match('/^(?:([A-Z]+)\s*-\s*)?([0-9]+)$/D', $search, $matches)) {
                foreach ($mappings as $mapping) {
                    if ($matches[1] === '' || $matches[1] === $mapping->company) {
                        $ids[] = $mapping->prefix.$matches[2];
                    }
                }
                if ($matches[1] === '') {
                    $ids[] = $search;
                }
            }
            $punches->whereIn('employee_id', $ids);
        }
        if (filled($filters['employee_name'] ?? null)) {
            $punches->whereIn('employee_id', HrEmployee::query()
                ->select('bio_id')->where('full_name', 'like', '%'.trim($filters['employee_name']).'%')
                ->whereNotNull('bio_id'));
        }
        if (filled($filters['company'] ?? null)) {
            $companyPrefixes = $mappings->where('company', $filters['company'])->pluck('prefix');
            if ($companyPrefixes->isEmpty()) {
                $punches->whereIn('employee_id', []);
            } else {
                $punches->where(function (Builder $query) use ($companyPrefixes): void {
                    foreach ($companyPrefixes as $prefix) {
                        $query->orWhere('employee_id', 'like', $prefix.'_%');
                    }
                });
            }
        }
        if (filled($filters['date'] ?? null)) {
            $punches->whereBetween('punched_at', [$filters['date'].' 00:00:00', $filters['date'].' 23:59:59']);
        }
        if (filled($filters['start_date'] ?? null)) {
            $punches->where('punched_at', '>=', $filters['start_date'].' 00:00:00');
        }
        if (filled($filters['end_date'] ?? null)) {
            $punches->where('punched_at', '<=', $filters['end_date'].' 23:59:59');
        }

        return $punches;
    }

    public function updatePrefixes(UpdateAttendancePrefixesRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            DB::table('mmc_attendance_prefixes')->delete();
            DB::table('mmc_attendance_prefixes')->insert($request->validated('mappings'));
        });

        return to_route('hr.attendance.index')->with('success', 'Company prefixes saved.');
    }

    public function sync(MmcAttendanceSync $sync): RedirectResponse
    {
        if (! $sync->connection()) {
            return to_route('hr.biometric.index')->with('error', 'Save the G1 settings before syncing attendance.');
        }

        Cache::lock('mmc-g1-attendance', 900)->get(function (): void {
            $latest = DB::table('mmc_attendance_syncs')->latest('id')->first();
            if (! in_array($latest?->status, ['pending', 'running'], true)) {
                DB::table('mmc_attendance_syncs')->insert(['status' => 'pending']);
            }
        });

        return to_route('hr.attendance.index');
    }
}
