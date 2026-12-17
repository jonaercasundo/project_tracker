<?php

use App\Models\HrApprovedLeave;
use App\Models\HrAttendanceCase;
use App\Models\HrAttendancePolicy;
use App\Models\HrEmployee;
use App\Models\HrHoliday;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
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

it('creates one draft case from scheduled attendance and preserves the incident evidence', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $employee = HrEmployee::factory()->create(['bio_id' => '200083', 'hire_date' => '2026-12-01',
        'scheduled_workdays' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'],
        'scheduled_start_time' => '08:00', 'scheduled_end_time' => '17:00']);
    HrAttendancePolicy::query()->create(['rule_type' => 'tardiness', 'enabled' => true,
        'threshold_minutes' => 10, 'threshold_occurrences' => 1, 'review_period_days' => 1,
        'escalation_level' => 2, 'response_deadline_days' => 3]);
    DB::table('mmc_attendance_punches')->insert([
        ['employee_id' => '200083', 'punched_at' => '2026-12-14 08:15:00', 'punch_code' => 0],
        ['employee_id' => '200083', 'punched_at' => '2026-12-14 17:02:00', 'punch_code' => 1],
    ]);

    $this->post(route('hr.cases.evaluate'), ['through' => '2026-12-14'])->assertSessionHasNoErrors();
    $this->post(route('hr.cases.evaluate'), ['through' => '2026-12-14'])->assertSessionHasNoErrors();

    $case = HrAttendanceCase::query()->sole();
    expect($case->status)->toBe('draft');
    expect($case->notice_approved_at)->toBeNull();
    expect($case->supporting_records[0]['minutes'])->toBe(15);
    expect($case->supporting_records[0]['punches'])->toHaveCount(2);
    $this->assertDatabaseCount('hr_attendance_cases', 1);
    $this->assertDatabaseCount('hr_attendance_case_events', 1);
    $this->get(route('hr.cases.show', $case))->assertOk()->assertSee($employee->full_name)->assertSee('DRAFT');
});

it('counts tardy occurrences within the configured review period', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    HrEmployee::factory()->create(['bio_id' => '200086', 'hire_date' => '2026-12-01',
        'scheduled_workdays' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'],
        'scheduled_start_time' => '08:00', 'scheduled_end_time' => '17:00']);
    HrAttendancePolicy::query()->create(['rule_type' => 'tardiness', 'enabled' => true,
        'threshold_minutes' => 10, 'threshold_occurrences' => 2, 'review_period_days' => 5,
        'escalation_level' => 2, 'response_deadline_days' => 5]);
    DB::table('mmc_attendance_punches')->insert([
        ['employee_id' => '200086', 'punched_at' => '2026-12-10 08:11:00', 'punch_code' => 0],
        ['employee_id' => '200086', 'punched_at' => '2026-12-14 08:12:00', 'punch_code' => 0],
    ]);

    $this->post(route('hr.cases.evaluate'), ['through' => '2026-12-14'])->assertSessionHasNoErrors();

    $case = HrAttendanceCase::query()->sole();
    expect($case->supporting_records)->toHaveCount(2);
    expect($case->incident_on->toDateString())->toBe('2026-12-14');
});

it('allows the full configured grace period before drafting a tardiness case', function (string $punchTime, int $expectedCases) {
    $this->signInMI($this->miUser('HR', 'MMC'));
    HrEmployee::factory()->create(['bio_id' => '200089', 'hire_date' => '2026-12-01',
        'scheduled_workdays' => ['Monday'], 'scheduled_start_time' => '08:00', 'scheduled_end_time' => '17:00']);
    HrAttendancePolicy::query()->create(['rule_type' => 'tardiness', 'enabled' => true,
        'threshold_minutes' => 10, 'threshold_occurrences' => 1, 'review_period_days' => 1,
        'escalation_level' => 1, 'response_deadline_days' => 5]);
    DB::table('mmc_attendance_punches')->insert(['employee_id' => '200089',
        'punched_at' => '2026-12-14 '.$punchTime.':00', 'punch_code' => 0]);

    $this->post(route('hr.cases.evaluate'), ['through' => '2026-12-14'])->assertSessionHasNoErrors();

    $this->assertDatabaseCount('hr_attendance_cases', $expectedCases);
})->with(['at the grace limit' => ['08:10', 0], 'after the grace limit' => ['08:11', 1]]);

it('excludes approved leave from absence and possible AWOL drafts', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $employee = HrEmployee::factory()->create(['bio_id' => '200084', 'hire_date' => '2026-12-01', 'scheduled_workdays' => ['Monday']]);
    foreach (['absence', 'possible_awol'] as $type) {
        HrAttendancePolicy::query()->create(['rule_type' => $type, 'enabled' => true, 'threshold_minutes' => 0,
            'threshold_occurrences' => 1, 'review_period_days' => 1, 'escalation_level' => 1, 'response_deadline_days' => 5]);
    }

    $this->post(route('hr.cases.leaves.save'), ['hr_employee_id' => $employee->id, 'starts_on' => '2026-12-14',
        'ends_on' => '2026-12-14', 'reason' => 'Approved leave reference 123'])->assertSessionHasNoErrors();
    $this->post(route('hr.cases.evaluate'), ['through' => '2026-12-14'])->assertSessionHasNoErrors();

    $this->assertDatabaseCount('hr_attendance_cases', 0);
});

it('creates one review case when absence and possible AWOL rules match the same day', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    HrEmployee::factory()->create(['bio_id' => '200087', 'hire_date' => '2026-12-01', 'scheduled_workdays' => ['Monday']]);
    foreach (['absence', 'possible_awol'] as $type) {
        HrAttendancePolicy::query()->create(['rule_type' => $type, 'enabled' => true,
            'threshold_minutes' => 0, 'threshold_occurrences' => 1, 'review_period_days' => 1,
            'escalation_level' => 1, 'response_deadline_days' => 5]);
    }

    $this->post(route('hr.cases.evaluate'), ['through' => '2026-12-14'])->assertSessionHasNoErrors();

    $case = HrAttendanceCase::query()->sole();
    expect($case->policy->rule_type)->toBe('possible_awol');
    expect($case->status)->toBe('draft');
});

it('blocks notice approval if approved leave is added after a draft is created', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $employee = HrEmployee::factory()->create(['bio_id' => '200088', 'hire_date' => '2026-12-01', 'scheduled_workdays' => ['Monday']]);
    HrAttendancePolicy::query()->create(['rule_type' => 'absence', 'enabled' => true,
        'threshold_minutes' => 0, 'threshold_occurrences' => 1, 'review_period_days' => 1,
        'escalation_level' => 1, 'response_deadline_days' => 5]);
    $this->post(route('hr.cases.evaluate'), ['through' => '2026-12-14'])->assertSessionHasNoErrors();
    $case = HrAttendanceCase::query()->sole();

    $this->post(route('hr.cases.leaves.save'), ['hr_employee_id' => $employee->id, 'starts_on' => '2026-12-14',
        'ends_on' => '2026-12-14', 'reason' => 'Approved after import'])->assertSessionHasNoErrors();
    $this->post(route('hr.cases.review', $case), ['nte' => 'Please explain this attendance record.'])->assertStatus(409);

    expect($case->fresh()->status)->toBe('draft');
    $this->get(route('hr.cases.show', $case))->assertOk()->assertSee('Approved leave recorded for this date');
});

it('keeps an HR dismissed finding closed when attendance is evaluated again', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $employee = HrEmployee::factory()->create(['bio_id' => '200085', 'hire_date' => '2026-12-01', 'scheduled_workdays' => ['Monday']]);
    HrAttendancePolicy::query()->create(['rule_type' => 'possible_awol', 'enabled' => true,
        'threshold_minutes' => 0, 'threshold_occurrences' => 1, 'review_period_days' => 1,
        'escalation_level' => 1, 'response_deadline_days' => 5]);

    $this->post(route('hr.cases.evaluate'), ['through' => '2026-12-14'])->assertSessionHasNoErrors();
    $case = HrAttendanceCase::query()->sole();
    $this->post(route('hr.cases.dismiss', $case), ['reason' => 'Attendance was manually verified.'])->assertSessionHasNoErrors();
    $this->post(route('hr.cases.evaluate'), ['through' => '2026-12-14'])->assertSessionHasNoErrors();

    expect($case->fresh()->status)->toBe('dismissed');
    expect($case->fresh()->decision)->toBeNull();
    $this->assertDatabaseCount('hr_attendance_cases', 1);
    $this->assertDatabaseCount('hr_attendance_case_events', 2);
});

it('requires HR review, delivery and response before a final decision', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $employee = HrEmployee::factory()->create();
    $policy = HrAttendancePolicy::query()->create(['rule_type' => 'absence', 'enabled' => true,
        'threshold_minutes' => 0, 'threshold_occurrences' => 1, 'review_period_days' => 1,
        'escalation_level' => 1, 'response_deadline_days' => 5]);
    $case = HrAttendanceCase::query()->create(['hr_employee_id' => $employee->id,
        'hr_attendance_policy_id' => $policy->id, 'incident_on' => '2026-12-14',
        'status' => 'draft', 'supporting_records' => [['date' => '2026-12-14']],
        'policy_snapshot' => $policy->toArray(), 'nte_draft' => 'Draft for review']);
    Storage::fake('local');
    $this->post(route('hr.cases.evidence', $case), ['evidence' => UploadedFile::fake()->create('statement.pdf', 10, 'application/pdf')])->assertSessionHasNoErrors();
    $evidenceId = DB::table('hr_attendance_case_evidence')->where('hr_attendance_case_id', $case->id)->value('id');
    $this->get(route('hr.cases.evidence.download', [$case, $evidenceId]))->assertOk();

    $this->post(route('hr.cases.deliver', $case), ['delivered_on' => '2026-12-14', 'delivery_method' => 'Hand', 'delivery_reference' => 'Signed'])->assertStatus(409);
    $this->post(route('hr.cases.decide', $case), ['decision' => 'substantiated', 'decision_document' => str_repeat('x', 30)])->assertStatus(409);
    $this->get(route('hr.cases.document', [$case, 'nte']))->assertNotFound();
    $this->post(route('hr.cases.review', $case), ['nte' => 'Please explain the attendance concern.'])->assertSessionHasNoErrors();
    $this->get(route('hr.cases.document', [$case, 'nte']))->assertOk()->assertSee('Please explain');
    $this->post(route('hr.cases.deliver', $case), ['delivered_on' => '2026-12-14', 'delivery_method' => 'Hand', 'delivery_reference' => 'Signed'])->assertSessionHasNoErrors();
    $this->post(route('hr.cases.respond', $case), ['response' => 'I was present and have a witness.'])->assertSessionHasNoErrors();
    $this->post(route('hr.cases.decide', $case), ['decision' => 'no_action', 'decision_document' => 'No action after reviewing the evidence.', 'consequence' => 'Warning'])->assertStatus(422);
    $this->post(route('hr.cases.decide', $case), ['decision' => 'no_action', 'decision_document' => 'No action after reviewing the evidence.'])->assertSessionHasNoErrors();

    $case->refresh();
    expect($case->status)->toBe('decided');
    expect($case->consequence)->toBeNull();
    expect($case->nte_final)->not->toBe($case->decision_document);
    $this->get(route('hr.cases.document', [$case, 'decision']))->assertOk()->assertSee('No action after reviewing');
    $this->assertDatabaseCount('hr_attendance_case_events', 5);
});

it('restricts attendance cases to MMC HR users', function (string $role, string $company) {
    $employee = HrEmployee::factory()->create();
    $this->signInMI($this->miUser($role, $company));

    $this->get(route('hr.compliance-report.index'))->assertForbidden();
    $this->get(route('hr.compliance-report.nte', ['employee' => $employee, 'finding_type' => 'tardiness', 'start_date' => '2026-12-14', 'end_date' => '2026-12-14']))->assertForbidden();
    $this->put(route('hr.compliance-report.cutoff-settings.update'), ['first_cutoff_day' => 5, 'second_cutoff_day' => 20])->assertForbidden();
    $this->get(route('hr.cases.index'))->assertForbidden();
    $this->post(route('hr.cases.evaluate'), ['through' => '2026-12-14'])->assertForbidden();
    $this->post(route('hr.cases.policies.save'), [])->assertForbidden();
})->with([['user', 'MMC'], ['HR', 'MI']]);

it('lets MMC HR configure a rule and view the case workspace', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));

    $this->post(route('hr.cases.policies.save'), ['rule_type' => 'missed_punch', 'enabled' => '1',
        'threshold_minutes' => '0', 'threshold_occurrences' => '2', 'review_period_days' => '7',
        'escalation_level' => '2', 'response_deadline_days' => '5'])->assertSessionHasNoErrors();

    $this->get(route('hr.cases.index'))->assertOk()->assertSee('Missed punch')->assertSee('Approved leave');
    expect(HrAttendancePolicy::query()->where('rule_type', 'missed_punch')->sole()->enabled)->toBeTrue();
});

it('shows employees and possible AWOL findings with case actions in the modal data', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $employee = HrEmployee::factory()->create(['full_name' => 'Case Review Staff', 'bio_id' => '200090',
        'hire_date' => '2026-12-01', 'scheduled_workdays' => ['Monday', 'Thursday']]);
    HrEmployee::factory()->create(['full_name' => 'Another Staff', 'bio_id' => null]);
    $policy = HrAttendancePolicy::query()->create(['rule_type' => 'possible_awol', 'enabled' => true,
        'threshold_minutes' => 0, 'threshold_occurrences' => 1, 'review_period_days' => 1,
        'escalation_level' => 1, 'response_deadline_days' => 5]);
    $open = HrAttendanceCase::query()->create(['hr_employee_id' => $employee->id,
        'hr_attendance_policy_id' => $policy->id, 'incident_on' => '2026-12-14',
        'status' => 'draft', 'supporting_records' => [['date' => '2026-12-14', 'punches' => []]],
        'policy_snapshot' => $policy->toArray(), 'nte_draft' => 'Draft for review']);
    HrAttendanceCase::query()->create(['hr_employee_id' => $employee->id,
        'hr_attendance_policy_id' => $policy->id, 'incident_on' => '2026-12-10',
        'status' => 'awaiting_response', 'supporting_records' => [['date' => '2026-12-10', 'punches' => []]],
        'policy_snapshot' => $policy->toArray(), 'nte_draft' => 'Older open case']);
    HrAttendanceCase::query()->create(['hr_employee_id' => $employee->id,
        'hr_attendance_policy_id' => $policy->id, 'incident_on' => '2026-12-07',
        'status' => 'decided', 'supporting_records' => [['date' => '2026-12-07', 'punches' => []]],
        'policy_snapshot' => $policy->toArray(), 'nte_draft' => 'Older decided case']);

    $response = $this->get(route('hr.compliance-report.index', ['start_date' => '2026-12-10', 'end_date' => '2026-12-14']));

    $response->assertOk()->assertSee('Compliance report')->assertSee('Case Review Staff')
        ->assertDontSee('Another Staff')->assertSee('Possible AWOL')
        ->assertSee('x-ref="findingDialog"', false)->assertSee('x-text="finding.time_in', false)
        ->assertSee('x-text="finding.time_out', false)->assertSee('Download draft NTE')
        ->assertSee('Word (.docx)');
    $findings = $response->viewData('findings')[$employee->id];
    expect($findings['absence'])->toHaveCount(2);
    expect($findings['possible_awol'])->toHaveCount(2);
    expect($findings['possible_awol'][1]['action'])->toBe('Review NTE draft');
    expect($findings['possible_awol'][1]['action_url'])->toBe(route('hr.cases.show', $open));
    expect($findings['possible_awol'][0]['action'])->toBe('Record employee response');
    $filtered = $this->get(route('hr.compliance-report.index', ['start_date' => '2026-12-12', 'end_date' => '2026-12-14']))
        ->assertOk()->assertSee('value="2026-12-12"', false)->assertSee('value="2026-12-14"', false);
    expect($filtered->viewData('findings')[$employee->id]['absence'])->toHaveCount(1);
    $this->get(route('hr.compliance-report.index', ['start_date' => '2026-12-15', 'end_date' => '2026-12-14']))
        ->assertSessionHasErrors('end_date');
    $this->get(route('hr.index'))->assertOk()->assertSee('Compliance report');
});

it('shows only scheduled employees and classifies holidays days off and missing biometric records', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $employee = HrEmployee::factory()->create(['full_name' => 'Scheduled No Biometric Staff',
        'bio_id' => null, 'hire_date' => '2026-12-01',
        'scheduled_workdays' => ['Monday', 'Tuesday'],
        'scheduled_start_time' => '08:00', 'scheduled_end_time' => '17:00']);
    HrEmployee::factory()->create(['full_name' => 'Unscheduled Staff', 'bio_id' => null, 'scheduled_workdays' => null]);
    HrHoliday::query()->create(['holiday_on' => '2026-12-14', 'name' => 'Company Rest Day', 'type' => 'company']);
    HrAttendancePolicy::query()->create(['rule_type' => 'possible_awol', 'enabled' => true,
        'threshold_minutes' => 0, 'threshold_occurrences' => 1, 'review_period_days' => 1,
        'escalation_level' => 1, 'response_deadline_days' => 5]);

    $response = $this->get(route('hr.compliance-report.index', [
        'start_date' => '2026-12-14', 'end_date' => '2026-12-16',
    ]))->assertOk()->assertSee('View daily status')->assertDontSee('Unscheduled Staff');

    expect($response->viewData('employees')->pluck('id')->all())->toBe([$employee->id]);
    $findings = $response->viewData('findings')[$employee->id];
    expect(array_column($findings['daily_status'], 'status'))->toBe(['Holiday', 'Absent', 'Day off']);
    expect($findings['daily_status'][0]['reason'])->toBe('Company Rest Day');
    expect($findings['absence'])->toHaveCount(1);
    expect($findings['absence'][0]['date'])->toBe('2026-12-15');
    expect($findings['absence'][0]['reason'])->toContain('No biometric ID');
    expect($findings['possible_awol'])->toBeEmpty();
    $analytics = $this->get(route('hr.attendance-analytics.index', [
        'metric' => 'absence', 'interval' => 'daily', 'employee_id' => $employee->id,
        'start_date' => '2026-12-14', 'end_date' => '2026-12-16',
    ]))->assertOk();
    expect(array_column($analytics->viewData('periods'), 'count'))->toBe([0, 1, 0]);
});

it('fills report dates from the selected cutoff month and year', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 12:00:00', 'Asia/Manila'));
    $this->signInMI($this->miUser('HR', 'MMC'));

    $first = $this->get(route('hr.compliance-report.index', [
        'cutoff_type' => 'first', 'cutoff_month' => 12, 'cutoff_year' => 2026,
    ]))->assertOk()->assertSee('Set cutoff days');
    expect($first->viewData('filters')['start_date'])->toBe('2026-11-21');
    expect($first->viewData('filters')['end_date'])->toBe('2026-12-05');
    $second = $this->get(route('hr.compliance-report.index', [
        'cutoff_type' => 'second', 'cutoff_month' => 11, 'cutoff_year' => 2026,
    ]))->assertOk();
    expect($second->viewData('filters')['start_date'])->toBe('2026-11-06');
    expect($second->viewData('filters')['end_date'])->toBe('2026-11-20');
    $this->get(route('hr.compliance-report.index', [
        'cutoff_type' => 'second', 'cutoff_month' => 12, 'cutoff_year' => 2026,
    ]))->assertSessionHasErrors('end_date');
});

it('saves shared cutoff days and uses them for subsequent report periods', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));

    $this->put(route('hr.compliance-report.cutoff-settings.update'), [
        'first_cutoff_day' => 7, 'second_cutoff_day' => 22,
    ])->assertRedirect(route('hr.compliance-report.index'));
    $this->assertDatabaseHas('hr_compliance_cutoff_settings', [
        'id' => 1, 'first_cutoff_day' => 7, 'second_cutoff_day' => 22,
    ]);
    $response = $this->get(route('hr.compliance-report.index', [
        'cutoff_type' => 'first', 'cutoff_month' => 12, 'cutoff_year' => 2026,
    ]))->assertOk();
    expect($response->viewData('filters')['start_date'])->toBe('2026-11-23');
    expect($response->viewData('filters')['end_date'])->toBe('2026-12-07');
    $this->put(route('hr.compliance-report.cutoff-settings.update'), [
        'first_cutoff_day' => 23, 'second_cutoff_day' => 22,
    ])->assertSessionHasErrors('second_cutoff_day');
    $this->assertDatabaseHas('hr_compliance_cutoff_settings', [
        'id' => 1, 'first_cutoff_day' => 7, 'second_cutoff_day' => 22,
    ]);
});

it('filters employees with at least the selected finding frequency across all report pages', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    HrEmployee::factory()->count(26)->create(['bio_id' => null]);
    $lateFourEmployee = HrEmployee::factory()->create(['full_name' => 'Late Four Staff', 'bio_id' => '200101',
        'hire_date' => '2026-12-01', 'scheduled_workdays' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday'],
        'scheduled_start_time' => '08:00', 'scheduled_end_time' => '17:00']);
    $absentEmployee = HrEmployee::factory()->create(['full_name' => 'Absent Four Staff', 'bio_id' => '200102',
        'hire_date' => '2026-12-01', 'scheduled_workdays' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday']]);
    $lateFiveEmployee = HrEmployee::factory()->create(['full_name' => 'Late Five Staff', 'bio_id' => '200103',
        'hire_date' => '2026-12-01', 'scheduled_workdays' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'],
        'scheduled_start_time' => '08:00', 'scheduled_end_time' => '17:00']);
    foreach (['07', '08', '09', '10'] as $day) {
        DB::table('mmc_attendance_punches')->insert(['employee_id' => '200101',
            'punched_at' => "2026-12-$day 08:15:00", 'punch_code' => 0]);
    }
    foreach (['07', '08', '09', '10', '11'] as $day) {
        DB::table('mmc_attendance_punches')->insert(['employee_id' => '200103',
            'punched_at' => "2026-12-$day 08:15:00", 'punch_code' => 0]);
    }

    $dates = ['start_date' => '2026-12-07', 'end_date' => '2026-12-11'];
    $lateResponse = $this->get(route('hr.compliance-report.index', $dates + ['finding_type' => 'tardiness', 'frequency' => 4]))->assertOk();
    expect($lateResponse->viewData('employees')->pluck('id')->all())->toHaveCount(2)->toContain($lateFourEmployee->id, $lateFiveEmployee->id);
    expect($lateResponse->viewData('findings')[$lateFourEmployee->id]['tardiness'])->toHaveCount(4);
    expect($lateResponse->viewData('findings')[$lateFiveEmployee->id]['tardiness'])->toHaveCount(5);
    $absentResponse = $this->get(route('hr.compliance-report.index', $dates + ['finding_type' => 'absence', 'frequency' => 4]))->assertOk();
    expect($absentResponse->viewData('employees')->pluck('id')->all())->toBe([$absentEmployee->id]);
    $fiveOrMore = $this->get(route('hr.compliance-report.index', $dates + ['finding_type' => 'tardiness', 'frequency' => 5]))->assertOk();
    expect($fiveOrMore->viewData('employees')->pluck('id')->all())->toBe([$lateFiveEmployee->id]);
});

it('requires a finding and a positive frequency together', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));

    $this->get(route('hr.compliance-report.index', ['finding_type' => 'tardiness']))->assertSessionHasErrors('frequency');
    $this->get(route('hr.compliance-report.index', ['frequency' => 4]))->assertSessionHasErrors('finding_type');
    $this->get(route('hr.compliance-report.index', ['finding_type' => 'absence', 'frequency' => 0]))->assertSessionHasErrors('frequency');
});

it('counts late and undertime punches beyond grace while excluding approved leave', function () {
    $user = $this->miUser('HR', 'MMC');
    $this->signInMI($user);
    $employee = HrEmployee::factory()->create(['bio_id' => '200091', 'hire_date' => '2026-12-01',
        'scheduled_workdays' => ['Monday', 'Tuesday'], 'scheduled_start_time' => '08:00', 'scheduled_end_time' => '17:00']);
    foreach (['tardiness', 'undertime'] as $type) {
        HrAttendancePolicy::query()->create(['rule_type' => $type, 'enabled' => true,
            'threshold_minutes' => 10, 'threshold_occurrences' => 1, 'review_period_days' => 1,
            'escalation_level' => 1, 'response_deadline_days' => 5]);
    }
    DB::table('mmc_attendance_punches')->insert([
        ['employee_id' => '200091', 'punched_at' => '2026-12-14 08:11:00', 'punch_code' => 0],
        ['employee_id' => '200091', 'punched_at' => '2026-12-14 16:49:00', 'punch_code' => 1],
    ]);
    HrApprovedLeave::query()->create(['hr_employee_id' => $employee->id,
        'starts_on' => '2026-12-15', 'ends_on' => '2026-12-15', 'reason' => 'Approved leave', 'approved_by' => $user->getKey()]);

    $response = $this->get(route('hr.compliance-report.index', ['start_date' => '2026-12-14', 'end_date' => '2026-12-15']))->assertOk();

    $findings = $response->viewData('findings')[$employee->id];
    expect($findings['tardiness'])->toHaveCount(1);
    expect($findings['undertime'])->toHaveCount(1);
    expect($findings['absence'])->toBeEmpty();
    expect($findings['tardiness'][0]['time'])->toBe('08:11 IN');
    expect($findings['tardiness'][0]['time_in'])->toBe('08:11');
    expect($findings['tardiness'][0]['time_out'])->toBe('16:49');
    expect($findings['undertime'][0]['time_in'])->toBe('08:11');
    expect($findings['undertime'][0]['time_out'])->toBe('16:49');
    expect($findings['tardiness'][0]['action'])->toBe('No case yet — open case management');
    expect($findings['tardiness'][0]['action_url'])->toBe(route('hr.cases.index', ['evaluate_date' => '2026-12-14']));
    $this->get($findings['tardiness'][0]['action_url'])->assertOk()->assertSee('value="2026-12-14"', false);
});

it('marks short recorded work as half day and keeps an exact half shift below noon unmarked', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $employee = HrEmployee::factory()->create(['bio_id' => '200110', 'hire_date' => '2026-12-01',
        'scheduled_workdays' => ['Monday', 'Tuesday', 'Wednesday'],
        'scheduled_start_time' => '08:00', 'scheduled_end_time' => '16:00']);
    DB::table('mmc_attendance_punches')->insert([
        ['employee_id' => '200110', 'punched_at' => '2026-12-14 12:01:00', 'punch_code' => 0],
        ['employee_id' => '200110', 'punched_at' => '2026-12-14 16:00:00', 'punch_code' => 1],
        ['employee_id' => '200110', 'punched_at' => '2026-12-15 11:59:00', 'punch_code' => 0],
        ['employee_id' => '200110', 'punched_at' => '2026-12-15 15:59:00', 'punch_code' => 1],
        ['employee_id' => '200110', 'punched_at' => '2026-12-16 08:20:00', 'punch_code' => 0],
        ['employee_id' => '200110', 'punched_at' => '2026-12-16 16:00:00', 'punch_code' => 1],
    ]);

    $response = $this->get(route('hr.compliance-report.index', ['start_date' => '2026-12-14', 'end_date' => '2026-12-16']))
        ->assertOk()->assertSee('bg-red-50')->assertSee('bg-yellow-50')->assertSee('Half day');

    $lateFindings = $response->viewData('findings')[$employee->id]['tardiness'];
    expect($lateFindings)->toHaveCount(3);
    expect($lateFindings[0]['is_half_day'])->toBeTrue();
    expect($lateFindings[1]['is_half_day'])->toBeFalse();
    expect($lateFindings[2]['is_half_day'])->toBeFalse();
});

it('marks noon or later clock ins as half day for morning shifts even when recorded work exceeds half the shift', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $employee = HrEmployee::factory()->create(['bio_id' => '200111', 'hire_date' => '2026-12-01',
        'scheduled_workdays' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday'],
        'scheduled_start_time' => '08:00', 'scheduled_end_time' => '18:00']);
    DB::table('mmc_attendance_punches')->insert([
        ['employee_id' => '200111', 'punched_at' => '2026-12-07 11:59:00', 'punch_code' => 0],
        ['employee_id' => '200111', 'punched_at' => '2026-12-07 18:00:00', 'punch_code' => 1],
        ['employee_id' => '200111', 'punched_at' => '2026-12-08 12:00:00', 'punch_code' => 0],
        ['employee_id' => '200111', 'punched_at' => '2026-12-08 18:00:00', 'punch_code' => 1],
        ['employee_id' => '200111', 'punched_at' => '2026-12-09 12:45:00', 'punch_code' => 0],
        ['employee_id' => '200111', 'punched_at' => '2026-12-09 18:04:00', 'punch_code' => 1],
        ['employee_id' => '200111', 'punched_at' => '2026-12-10 12:45:00', 'punch_code' => 0],
    ]);

    $response = $this->get(route('hr.compliance-report.index', [
        'start_date' => '2026-12-07', 'end_date' => '2026-12-10',
    ]))->assertOk();

    $findings = $response->viewData('findings')[$employee->id];
    expect(array_column($findings['tardiness'], 'is_half_day'))->toBe([false, true, true, true]);
    expect(array_column($findings['half_day'], 'date'))->toBe(['2026-12-08', '2026-12-09', '2026-12-10']);
});

it('downloads a draft NTE PDF for the selected finding dates', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $employee = HrEmployee::factory()->create(['bio_id' => '200109', 'hire_date' => '2026-12-01',
        'scheduled_workdays' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'],
        'scheduled_start_time' => '08:00', 'scheduled_end_time' => '17:00']);
    foreach (['07', '08', '09', '10', '11'] as $day) {
        DB::table('mmc_attendance_punches')->insert([
            ['employee_id' => '200109', 'punched_at' => "2026-12-$day 08:20:00", 'punch_code' => 0],
            ['employee_id' => '200109', 'punched_at' => "2026-12-$day 17:05:00", 'punch_code' => 1],
        ]);
    }

    $url = route('hr.compliance-report.nte', ['employee' => $employee,
        'finding_type' => 'tardiness', 'start_date' => '2026-12-07', 'end_date' => '2026-12-11']);
    $response = $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF');
    $wordResponse = $this->get($url.'&format=word')->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    expect($wordResponse->getContent())->toStartWith('PK');
    $temporaryPath = tempnam(sys_get_temp_dir(), 'nte_test_');
    file_put_contents($temporaryPath, $wordResponse->getContent());
    $archive = new ZipArchive;
    try {
        expect($archive->open($temporaryPath))->toBeTrue();
        $documentXml = $archive->getFromName('word/document.xml');
        expect($documentXml)->toContain($employee->full_name, 'December 07, 2026', 'December 11, 2026')
            ->not->toContain('JONAER CASUNDO', 'November 26, 2026');
        expect($archive->getFromName('word/media/image1.png'))->not->toBeFalse();
    } finally {
        $archive->close();
        unlink($temporaryPath);
    }
    $this->assertDatabaseCount('hr_attendance_cases', 0);
    $this->get($url.'&format=doc')->assertSessionHasErrors('format');
    $this->get(route('hr.compliance-report.nte', ['employee' => $employee,
        'finding_type' => 'undertime', 'start_date' => '2026-12-07', 'end_date' => '2026-12-11']))->assertNotFound();
});

it('uses earlier scheduled absences for a possible AWOL review within a filtered period', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $employee = HrEmployee::factory()->create(['bio_id' => '200092', 'hire_date' => '2026-12-01',
        'scheduled_workdays' => ['Monday', 'Thursday']]);
    HrAttendancePolicy::query()->create(['rule_type' => 'possible_awol', 'enabled' => true,
        'threshold_minutes' => 0, 'threshold_occurrences' => 2, 'review_period_days' => 5,
        'escalation_level' => 1, 'response_deadline_days' => 5]);

    $response = $this->get(route('hr.compliance-report.index', ['start_date' => '2026-12-14', 'end_date' => '2026-12-14']))->assertOk();

    $findings = $response->viewData('findings')[$employee->id];
    expect($findings['absence'])->toHaveCount(1);
    expect($findings['possible_awol'])->toHaveCount(1);
    expect($findings['possible_awol'][0]['reason'])->toContain('2 unverified scheduled days');
});

it('retries the policy migration without replacing tables from a partial run', function () {
    HrAttendancePolicy::query()->create(['rule_type' => 'absence', 'enabled' => true,
        'threshold_minutes' => 0, 'threshold_occurrences' => 1, 'review_period_days' => 1,
        'escalation_level' => 1, 'response_deadline_days' => 5]);
    Schema::dropIfExists('hr_attendance_case_evidence');
    Schema::dropIfExists('hr_attendance_case_events');
    Schema::dropIfExists('hr_attendance_cases');

    (require database_path('migrations/2026_12_16_055313_create_hr_attendance_policy_tables.php'))->up();

    expect(HrAttendancePolicy::query()->count())->toBe(1);
    expect(Schema::hasTable('hr_attendance_cases'))->toBeTrue();
});
