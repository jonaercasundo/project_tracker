<?php

use App\Models\HrAttendanceCase;
use App\Models\HrAttendancePolicy;
use App\Models\HrEmployee;
use App\Models\HrHoliday;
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
        '2026_12_16_082201_create_hr_compliance_cutoff_settings_table',
        '2026_12_17_065534_create_hr_holidays_table'] as $migration) {
        (require database_path("migrations/$migration.php"))->up();
    }
});

it('seeds the proclaimed Philippine holiday dates without overwriting HR edits', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $this->post(route('hr.holidays.seed'))->assertRedirect(route('hr.holidays.index', ['year' => 2026]));

    expect(HrHoliday::query()->count())->toBe(40);
    expect(HrHoliday::query()->whereDate('holiday_on', '2026-03-20')->value('name'))->toBe("Eid'l Fitr");
    expect(HrHoliday::query()->whereDate('holiday_on', '2027-02-25')->value('type'))->toBe('special_working');
    expect(HrHoliday::query()->whereDate('holiday_on', '2027-03-20')->exists())->toBeFalse();
    HrHoliday::query()->whereDate('holiday_on', '2026-12-25')->update(['name' => 'Edited Christmas name']);

    $this->post(route('hr.holidays.seed'))->assertRedirect();

    expect(HrHoliday::query()->count())->toBe(40);
    expect(HrHoliday::query()->whereDate('holiday_on', '2026-12-25')->value('name'))->toBe('Edited Christmas name');
});

it('lets MMC HR add edit and delete a holiday and validates unique dates', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $this->get(route('hr.holidays.index', ['year' => 2026]))->assertOk()->assertSee('Holidays config');
    $data = ['holiday_on' => '2026-12-14', 'name' => 'Company Rest Day', 'type' => 'company', 'source_reference' => 'HR memo'];

    $this->post(route('hr.holidays.store'), $data)->assertRedirect(route('hr.holidays.index', ['year' => 2026]));
    $holiday = HrHoliday::query()->sole();
    expect($holiday->name)->toBe('Company Rest Day');
    $this->post(route('hr.holidays.store'), $data)->assertSessionHasErrors('holiday_on');
    $this->put(route('hr.holidays.update', $holiday), $data)->assertRedirect();
    $this->put(route('hr.holidays.update', $holiday), array_replace($data, ['name' => 'Revised Rest Day', 'type' => 'special_working']))->assertRedirect();
    expect($holiday->fresh()->name)->toBe('Revised Rest Day');
    expect($holiday->fresh()->type)->toBe('special_working');
    $this->get(route('hr.holidays.edit', $holiday))->assertOk()->assertSee('Revised Rest Day');
    $this->put(route('hr.holidays.update', $holiday), array_replace($data, ['name' => '<script>alert(1)</script>']))->assertRedirect();
    $this->get(route('hr.holidays.index', ['year' => 2026]))->assertOk()
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<script>alert(1)</script>', false);

    $this->delete(route('hr.holidays.destroy', $holiday))->assertRedirect(route('hr.holidays.index', ['year' => 2026]));
    $this->assertDatabaseMissing('hr_holidays', ['id' => $holiday->id]);
});

it('excludes non-working holidays from reports and case drafts but keeps special working days', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $employee = HrEmployee::factory()->create(['bio_id' => '220301', 'hire_date' => '2026-12-01',
        'scheduled_workdays' => ['Monday'], 'scheduled_start_time' => '08:00', 'scheduled_end_time' => '17:00']);
    $policy = HrAttendancePolicy::query()->create(['rule_type' => 'absence', 'enabled' => true,
        'threshold_minutes' => 0, 'threshold_occurrences' => 1, 'review_period_days' => 1,
        'escalation_level' => 1, 'response_deadline_days' => 5]);
    $holiday = HrHoliday::query()->create(['holiday_on' => '2026-12-14', 'name' => 'Company Rest Day', 'type' => 'company']);

    $report = $this->get(route('hr.compliance-report.index', ['start_date' => '2026-12-14', 'end_date' => '2026-12-14']))->assertOk();
    expect($report->viewData('findings')[$employee->id]['absence'])->toBeEmpty();
    $this->post(route('hr.cases.evaluate'), ['through' => '2026-12-14'])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('hr_attendance_cases', 0);

    $holiday->update(['type' => 'special_working']);
    $report = $this->get(route('hr.compliance-report.index', ['start_date' => '2026-12-14', 'end_date' => '2026-12-14']))->assertOk();
    expect($report->viewData('findings')[$employee->id]['absence'])->toHaveCount(1);
    $this->post(route('hr.cases.evaluate'), ['through' => '2026-12-14'])->assertSessionHasNoErrors();
    $case = HrAttendanceCase::query()->sole();
    expect($case->hr_attendance_policy_id)->toBe($policy->id);

    $holiday->update(['type' => 'regular']);
    $this->post(route('hr.cases.review', $case), ['nte' => 'Please explain the missed scheduled workday.'])->assertStatus(409);
});

it('restricts holiday configuration to MMC HR users', function (string $role, string $company) {
    $this->signInMI($this->miUser($role, $company));

    $this->get(route('hr.holidays.index'))->assertForbidden();
    $this->post(route('hr.holidays.store'), ['holiday_on' => '2026-12-14', 'name' => 'Rest', 'type' => 'company'])->assertForbidden();
    $this->post(route('hr.holidays.seed'))->assertForbidden();
})->with([['user', 'MMC'], ['HR', 'MI']]);
