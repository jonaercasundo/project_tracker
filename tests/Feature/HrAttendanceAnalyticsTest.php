<?php

use App\Models\HrApprovedLeave;
use App\Models\HrEmployee;
use Illuminate\Support\Facades\DB;
use Tests\MIWorkflowTestCase;

pest()->extend(MIWorkflowTestCase::class);

beforeEach(function () {
    $this->withoutVite();
    foreach (['2026_11_27_095415_create_mmc_biometric_connections_table',
        '2026_12_15_084309_create_mmc_attendance_punches_table',
        '2026_12_15_090637_create_mmc_attendance_prefixes_table',
        '2026_12_15_091346_create_hr_employees_table',
        '2026_12_15_095228_add_additional_positions_to_hr_employees_table',
        '2026_12_16_053125_add_work_schedule_to_hr_employees_table',
        '2026_12_16_055313_create_hr_attendance_policy_tables',
        '2026_12_17_065534_create_hr_holidays_table'] as $migration) {
        (require database_path("migrations/$migration.php"))->up();
    }
});

it('graphs weekly late, absence, and half day findings with an employee choice', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $employee = HrEmployee::factory()->create(['bio_id' => '220001', 'hire_date' => '2026-12-01',
        'scheduled_workdays' => ['Monday', 'Tuesday'], 'scheduled_start_time' => '08:00', 'scheduled_end_time' => '16:00']);
    HrEmployee::factory()->create(['bio_id' => '220002', 'hire_date' => '2026-12-01',
        'scheduled_workdays' => ['Monday'], 'scheduled_start_time' => '08:00', 'scheduled_end_time' => '16:00']);
    HrEmployee::factory()->create(['full_name' => 'Unscheduled Analytics Staff', 'bio_id' => null]);
    DB::table('mmc_attendance_punches')->insert([
        ['employee_id' => '220001', 'punched_at' => '2026-12-07 12:30:00', 'punch_code' => 0],
        ['employee_id' => '220001', 'punched_at' => '2026-12-07 16:00:00', 'punch_code' => 1],
        ['employee_id' => '220001', 'punched_at' => '2026-12-14 08:20:00', 'punch_code' => 0],
        ['employee_id' => '220001', 'punched_at' => '2026-12-14 16:00:00', 'punch_code' => 1],
        ['employee_id' => '220002', 'punched_at' => '2026-12-07 08:00:00', 'punch_code' => 0],
        ['employee_id' => '220002', 'punched_at' => '2026-12-07 16:00:00', 'punch_code' => 1],
        ['employee_id' => '220002', 'punched_at' => '2026-12-14 08:00:00', 'punch_code' => 0],
        ['employee_id' => '220002', 'punched_at' => '2026-12-14 11:00:00', 'punch_code' => 1],
    ]);
    HrApprovedLeave::query()->create(['hr_employee_id' => $employee->id,
        'starts_on' => '2026-12-15', 'ends_on' => '2026-12-15', 'reason' => 'Approved leave',
        'approved_by' => auth()->id()]);
    $dates = ['start_date' => '2026-12-07', 'end_date' => '2026-12-16'];

    $late = $this->get(route('hr.attendance-analytics.index', $dates + ['metric' => 'tardiness']))->assertOk()
        ->assertSee('Analytics report')->assertSee('Late trend')->assertSee('<polyline', false)
        ->assertDontSee('Unscheduled Analytics Staff');
    expect(array_column($late->viewData('periods'), 'count'))->toBe([1, 1]);
    $absence = $this->get(route('hr.attendance-analytics.index', $dates + ['metric' => 'absence']))->assertOk();
    expect(array_column($absence->viewData('periods'), 'count'))->toBe([1, 0]);
    $halfDay = $this->get(route('hr.attendance-analytics.index', $dates + ['metric' => 'half_day']))->assertOk();
    expect(array_column($halfDay->viewData('periods'), 'count'))->toBe([1, 1]);
    $oneEmployee = $this->get(route('hr.attendance-analytics.index', $dates + ['metric' => 'half_day', 'employee_id' => $employee->id]))->assertOk();
    expect(array_column($oneEmployee->viewData('periods'), 'count'))->toBe([1, 0]);
    expect($oneEmployee->viewData('total'))->toBe(1);
});

it('groups the same findings by day, week, month, or year', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    HrEmployee::factory()->create(['bio_id' => '220003', 'hire_date' => '2025-01-01',
        'scheduled_workdays' => ['Monday', 'Wednesday', 'Thursday'],
        'scheduled_start_time' => '08:00', 'scheduled_end_time' => '17:00']);
    DB::table('mmc_attendance_punches')->insert([
        ['employee_id' => '220003', 'punched_at' => '2025-12-31 08:30:00', 'punch_code' => 0],
        ['employee_id' => '220003', 'punched_at' => '2026-01-01 08:30:00', 'punch_code' => 0],
        ['employee_id' => '220003', 'punched_at' => '2026-01-05 08:30:00', 'punch_code' => 0],
    ]);
    $dates = ['metric' => 'tardiness', 'start_date' => '2025-12-30', 'end_date' => '2026-01-06'];

    $daily = $this->get(route('hr.attendance-analytics.index', $dates + ['interval' => 'daily']))->assertOk()->assertSee('Daily findings');
    expect(array_column($daily->viewData('periods'), 'count'))->toBe([1, 1, 1]);
    expect(array_column($daily->viewData('periods'), 'start'))->toBe(['2025-12-31', '2026-01-01', '2026-01-05']);
    $weekly = $this->get(route('hr.attendance-analytics.index', $dates + ['interval' => 'weekly']))->assertOk()->assertSee('Weekly findings');
    expect(array_column($weekly->viewData('periods'), 'count'))->toBe([2, 1]);
    $monthly = $this->get(route('hr.attendance-analytics.index', $dates + ['interval' => 'monthly']))->assertOk()->assertSee('Monthly findings');
    expect(array_column($monthly->viewData('periods'), 'count'))->toBe([1, 2]);
    $yearly = $this->get(route('hr.attendance-analytics.index', $dates + ['interval' => 'yearly']))->assertOk()->assertSee('Yearly findings');
    expect(array_column($yearly->viewData('periods'), 'count'))->toBe([1, 2]);
    expect(array_column($yearly->viewData('periods'), 'label'))->toBe(['2025', '2026']);
});

it('omits periods without punches for late trends but keeps them for absences', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    HrEmployee::factory()->create(['bio_id' => '220004', 'hire_date' => '2026-10-01',
        'scheduled_workdays' => ['Monday'], 'scheduled_start_time' => '08:00', 'scheduled_end_time' => '17:00']);
    DB::table('mmc_attendance_punches')->insert([
        ['employee_id' => '220004', 'punched_at' => '2026-11-02 08:00:00', 'punch_code' => 0],
        ['employee_id' => '220004', 'punched_at' => '2026-11-16 08:30:00', 'punch_code' => 0],
    ]);
    $dates = ['interval' => 'weekly', 'start_date' => '2026-11-02', 'end_date' => '2026-11-22'];

    $late = $this->get(route('hr.attendance-analytics.index', $dates + ['metric' => 'tardiness']))->assertOk();
    expect(array_column($late->viewData('periods'), 'start'))->toBe(['2026-11-02', '2026-11-16']);
    expect(array_column($late->viewData('periods'), 'count'))->toBe([0, 1]);

    $absence = $this->get(route('hr.attendance-analytics.index', $dates + ['metric' => 'absence']))->assertOk();
    expect(array_column($absence->viewData('periods'), 'start'))->toBe(['2026-11-02', '2026-11-09', '2026-11-16']);
    expect(array_column($absence->viewData('periods'), 'count'))->toBe([0, 1, 0]);
});

it('restricts attendance analytics to MMC HR users', function (string $role, string $company) {
    $this->signInMI($this->miUser($role, $company));

    $this->get(route('hr.attendance-analytics.index'))->assertForbidden();
})->with([['user', 'MMC'], ['HR', 'MI']]);

it('validates attendance analytics choices and the report date range', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));

    $this->get(route('hr.attendance-analytics.index', ['metric' => 'unknown']))->assertSessionHasErrors('metric');
    $this->get(route('hr.attendance-analytics.index', ['interval' => 'hourly']))->assertSessionHasErrors('interval');
    $this->get(route('hr.attendance-analytics.index', ['employee_id' => 999999]))->assertSessionHasErrors('employee_id');
    $this->get(route('hr.attendance-analytics.index', ['start_date' => '2026-12-16', 'end_date' => '2026-12-15']))->assertSessionHasErrors('end_date');
    $this->get(route('hr.attendance-analytics.index', ['interval' => 'daily', 'start_date' => '2025-12-01', 'end_date' => '2026-12-16']))->assertStatus(422);
});
