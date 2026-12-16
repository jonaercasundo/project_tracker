<?php

use App\Models\HrAttendanceCase;
use App\Models\HrAttendancePolicy;
use App\Models\HrEmployee;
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
        '2026_12_16_055313_create_hr_attendance_policy_tables'] as $migration) {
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
    $this->signInMI($this->miUser($role, $company));

    $this->get(route('hr.compliance-report.index'))->assertForbidden();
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

it('shows the latest actionable attendance cases with the reason and next HR step', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $employee = HrEmployee::factory()->create(['full_name' => 'Case Review Staff']);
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

    $response = $this->get(route('hr.compliance-report.index'));

    $response->assertOk()->assertSee('Compliance report')->assertSee('Case Review Staff')
        ->assertSee('Possible AWOL review')->assertSee('This is a possible AWOL review only')
        ->assertSee('Review evidence and approve or dismiss the draft')
        ->assertSee(route('hr.cases.show', $open), false)
        ->assertDontSee('Older decided case');
    $this->get(route('hr.compliance-report.index', ['start_date' => '2026-12-12', 'end_date' => '2026-12-14']))
        ->assertOk()->assertSee('Dec 14, 2026')->assertDontSee('Dec 10, 2026')
        ->assertSee('value="2026-12-12"', false)->assertSee('value="2026-12-14"', false);
    $this->get(route('hr.compliance-report.index', ['start_date' => '2026-12-15', 'end_date' => '2026-12-14']))
        ->assertSessionHasErrors('end_date');
    $this->get(route('hr.index'))->assertOk()->assertSee('Compliance report');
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
