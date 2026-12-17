<?php

namespace App\Http\Controllers;

use App\Models\HrHoliday;
use Carbon\CarbonImmutable;
use Database\Seeders\PhilippineHolidaySeeder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class HrHolidayController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['year' => ['nullable', 'integer', 'between:2000,2100']]);

        return $this->view((int) ($filters['year'] ?? now('Asia/Manila')->year));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateHoliday($request);
        HrHoliday::query()->create($data);

        return to_route('hr.holidays.index', ['year' => substr($data['holiday_on'], 0, 4)])
            ->with('status', 'Holiday added.');
    }

    public function seedDefaults(PhilippineHolidaySeeder $seeder): RedirectResponse
    {
        $seeder->run();

        return to_route('hr.holidays.index', ['year' => now('Asia/Manila')->year])
            ->with('status', 'Missing Philippine holidays for 2026 and 2027 loaded.');
    }

    public function edit(HrHoliday $holiday): View
    {
        return $this->view(CarbonImmutable::parse($holiday->holiday_on)->year, $holiday);
    }

    public function update(Request $request, HrHoliday $holiday): RedirectResponse
    {
        $data = $this->validateHoliday($request, $holiday);
        $holiday->update($data);

        return to_route('hr.holidays.index', ['year' => substr($data['holiday_on'], 0, 4)])
            ->with('status', 'Holiday updated.');
    }

    public function destroy(HrHoliday $holiday): RedirectResponse
    {
        $year = CarbonImmutable::parse($holiday->holiday_on)->year;
        $holiday->delete();

        return to_route('hr.holidays.index', ['year' => $year])->with('status', 'Holiday deleted.');
    }

    /** @return array{holiday_on:string,name:string,type:string,source_reference?:string|null} */
    private function validateHoliday(Request $request, ?HrHoliday $holiday = null): array
    {
        $uniqueDate = Rule::unique('hr_holidays', 'holiday_on');
        if ($holiday) {
            $uniqueDate->ignore($holiday);
        }

        return $request->validate([
            'holiday_on' => ['required', 'date_format:Y-m-d', $uniqueDate],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(array_keys(HrHoliday::TYPES))],
            'source_reference' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function view(int $year, ?HrHoliday $editingHoliday = null): View
    {
        return view('hr.holidays.index', [
            'holidays' => HrHoliday::query()->whereYear('holiday_on', $year)->orderBy('holiday_on')->get(),
            'year' => $year,
            'editingHoliday' => $editingHoliday,
            'types' => HrHoliday::TYPES,
        ]);
    }
}
