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
        '2026_12_16_055313_create_hr_attendance_policy_tables'] as $migration) {
        (require database_path("migrations/$migration.php"))->up();
    }
});

it('graphs weekly late, absence, and half day findings with an employee choice', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $employee = HrEmployee::factory()->create(['bio_id' => '220001', 'hire_date' => '2026-12-01',
        'scheduled_workdays' => ['Monday', 'Tuesday'], 'scheduled_start_time' => '08:00', 'scheduled_end_time' => '16:00']);
    HrEmployee::factory()->create(['bio_id' => '220002', 'hire_date' => '2026-12-01',
        'scheduled_workdays' => ['Monday'], 'scheduled_start_time' => '08:00', 'scheduled_end_time' => '16:00']);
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
        ->assertSee('Analytics report')->assertSee('Late trend')->assertSee('<polyline', false);
    expect(array_column($late->viewData('weeks'), 'count'))->toBe([1, 1]);
    $absence = $this->get(route('hr.attendance-analytics.index', $dates + ['metric' => 'absence']))->assertOk();
    expect(array_column($absence->viewData('weeks'), 'count'))->toBe([1, 0]);
    $halfDay = $this->get(route('hr.attendance-analytics.index', $dates + ['metric' => 'half_day']))->assertOk();
    expect(array_column($halfDay->viewData('weeks'), 'count'))->toBe([1, 1]);
    $oneEmployee = $this->get(route('hr.attendance-analytics.index', $dates + ['metric' => 'half_day', 'employee_id' => $employee->id]))->assertOk();
    expect(array_column($oneEmployee->viewData('weeks'), 'count'))->toBe([1, 0]);
    expect($oneEmployee->viewData('total'))->toBe(1);
});

it('restricts attendance analytics to MMC HR users', function (string $role, string $company) {
    $this->signInMI($this->miUser($role, $company));

    $this->get(route('hr.attendance-analytics.index'))->assertForbidden();
})->with([['user', 'MMC'], ['HR', 'MI']]);

it('validates attendance analytics choices and the report date range', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));

    $this->get(route('hr.attendance-analytics.index', ['metric' => 'unknown']))->assertSessionHasErrors('metric');
    $this->get(route('hr.attendance-analytics.index', ['employee_id' => 999999]))->assertSessionHasErrors('employee_id');
    $this->get(route('hr.attendance-analytics.index', ['start_date' => '2026-12-16', 'end_date' => '2026-12-15']))->assertSessionHasErrors('end_date');
    $this->get(route('hr.attendance-analytics.index', ['start_date' => '2025-12-01', 'end_date' => '2026-12-16']))->assertStatus(422);
});
