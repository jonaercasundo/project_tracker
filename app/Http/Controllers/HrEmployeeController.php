<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveHrEmployeeRequest;
use App\Models\HrEmployee;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class HrEmployeeController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'company' => ['nullable', 'string', Rule::in(HrEmployee::COMPANIES)],
            'status' => ['nullable', 'string', Rule::in(HrEmployee::STATUSES)],
        ]);
        $employees = HrEmployee::query();
        foreach (['company', 'status'] as $field) {
            if (filled($filters[$field] ?? null)) {
                $employees->where($field, $filters[$field]);
            }
        }
        if (filled($filters['q'] ?? null)) {
            $search = $filters['q'];
            $employees->where(function (Builder $query) use ($search): void {
                foreach (['full_name', 'employee_number', 'bio_id', 'department', 'position', 'additional_positions'] as $field) {
                    $query->orWhere($field, 'like', '%'.$search.'%');
                }
                if (preg_match('/^([a-z]+)\s*-\s*([0-9]+)$/iD', $search, $match)) {
                    $query->orWhere(function (Builder $identity) use ($match): void {
                        $identity->where('company', strtoupper($match[1]))->where('employee_number', $match[2]);
                    });
                }
            });
        }

        return view('hr.employees.index', [
            'companies' => HrEmployee::COMPANIES,
            'employees' => $employees->orderBy('full_name')->orderBy('id')->paginate(25)
                ->withPath(route('hr.employees.index'))->appends($filters),
        ]);
    }

    public function create(Request $request): View
    {
        $data = $request->validate(['bio_id' => ['nullable', 'string', 'regex:/^[0-9]{1,24}$/D']]);
        $employee = new HrEmployee(['status' => 'active', 'bio_id' => $data['bio_id'] ?? null]);
        if (strlen($employee->bio_id ?? '') > 3) {
            $employee->company = DB::table('mmc_attendance_prefixes')->where('prefix', substr($employee->bio_id, 0, 3))->value('company');
            if ($employee->company) {
                $employee->employee_number = substr($employee->bio_id, 3);
            }
        }

        return $this->form($employee);
    }

    public function store(SaveHrEmployeeRequest $request): RedirectResponse
    {
        $employee = HrEmployee::create($request->employeeData());

        return to_route('hr.employees.show', $employee)->with('success', 'Employee record created.');
    }

    public function show(HrEmployee $employee): View
    {
        $lastPunch = $employee->bio_id === null ? null : DB::table('mmc_attendance_punches')
            ->where('employee_id', $employee->bio_id)->max('punched_at');

        return view('hr.employees.show', compact('employee', 'lastPunch'));
    }

    public function edit(HrEmployee $employee): View
    {
        return $this->form($employee);
    }

    private function form(HrEmployee $employee): View
    {
        $suggestions = [
            'department' => ['Accounting', 'Administration', 'Construction', 'Engineering', 'Finance', 'Human Resources', 'IT', 'Logistics', 'Operations', 'Purchasing', 'Sales', 'Warehouse'],
            'position' => ['Accountant', 'Administrative Assistant', 'Department Head', 'Driver', 'HR Officer', 'Manager', 'Project Engineer', 'Project Manager', 'Sales Executive', 'Staff', 'Supervisor', 'Warehouse Officer'],
        ];
        $extraTitles = HrEmployee::query()->whereNotNull('additional_positions')->get(['additional_positions'])
            ->flatMap(fn (HrEmployee $employee): array => $employee->additional_positions);
        $suggestions['position'] = $extraTitles->concat($suggestions['position']);
        foreach ($suggestions as $field => $defaults) {
            $suggestions[$field] = HrEmployee::query()->whereNotNull($field)->distinct()->pluck($field)
                ->concat($defaults)->filter(fn (string $value): bool => filled($value))
                ->unique(fn (string $value): string => mb_strtolower($value))
                ->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
        }

        return view('hr.employees.form', [
            'suggestions' => $suggestions,
            'itPositions' => HrEmployee::IT_POSITIONS,
            'employee' => $employee,
            'companies' => HrEmployee::COMPANIES,
            'prefixes' => DB::table('mmc_attendance_prefixes')->pluck('company', 'prefix'),
        ]);
    }

    public function update(SaveHrEmployeeRequest $request, HrEmployee $employee): RedirectResponse
    {
        $employee->update($request->employeeData());

        return to_route('hr.employees.show', $employee)->with('success', 'Employee record updated.');
    }
}
