<?php

use App\Models\HrEmployee;
use Illuminate\Support\Facades\DB;
use Tests\MIWorkflowTestCase;

pest()->extend(MIWorkflowTestCase::class);

beforeEach(function () {
    $this->withoutVite();
    foreach ([
        '2026_11_27_095415_create_mmc_biometric_connections_table',
        '2026_12_15_084309_create_mmc_attendance_punches_table',
        '2026_12_15_090637_create_mmc_attendance_prefixes_table',
        '2026_12_15_091346_create_hr_employees_table',
        '2026_12_15_095228_add_additional_positions_to_hr_employees_table',
        '2026_12_16_053125_add_work_schedule_to_hr_employees_table',
    ] as $migration) {
        (require database_path("migrations/$migration.php"))->up();
    }
});

it('creates a profile manually from a punch and keeps attendance and login accounts intact', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    DB::table('mmc_attendance_punches')->insert([
        ['employee_id' => '200053', 'punched_at' => '2026-12-01 12:12:12', 'punch_code' => 0],
        ['employee_id' => '100053', 'punched_at' => '2026-12-02 13:13:13', 'punch_code' => 1],
    ]);
    $this->get(route('hr.employees.index'))->assertOk()->assertSee('Add your first employee');
    $this->get(route('hr.employees.create', ['bio_id' => '200053']))->assertOk()
        ->assertViewHas('employee', fn (HrEmployee $employee): bool => $employee->employeeId() === 'MMC - 053');
    $this->assertDatabaseCount('hr_employees', 0);
    $payload = ['full_name' => 'Test Staff', 'company' => 'MMC', 'employee_number' => '053',
        'bio_id' => '200053', 'hire_date' => '2026-10-12', 'status' => 'active', 'department' => 'Operations', 'scheduled_workdays' => ['Monday']];
    $response = $this->post(route('hr.employees.store'), $payload);
    $response->assertSessionHasNoErrors();
    $employee = HrEmployee::sole();
    $response->assertRedirectToRoute('hr.employees.show', $employee);
    $this->get(route('hr.employees.show', $employee))->assertOk()->assertSee('MMC - 053')
        ->assertSee('12:12:12')->assertDontSee('13:13:13')->assertSee('Oct 12, 2026');
    $this->get(route('hr.attendance.index', ['bio_id' => '200053']))->assertOk()->assertSee('Test Staff');
    $this->get(route('hr.attendance.index', ['bio_id' => '100053']))->assertOk()->assertDontSee('Test Staff');
    $this->get(route('hr.employees.edit', $employee))->assertOk()->assertSee('Test Staff');
    $payload['status'] = 'inactive';
    $this->put(route('hr.employees.update', $employee), $payload)->assertSessionHasNoErrors()->assertRedirectToRoute('hr.employees.show', $employee);
    expect($employee->fresh()->status)->toBe('inactive');
    $this->get(route('hr.employees.index', ['q' => '200053', 'status' => 'inactive']))->assertOk()->assertSee('Test Staff');
    $payload['bio_id'] = '';
    $this->put(route('hr.employees.update', $employee), $payload)->assertSessionHasNoErrors();
    expect($employee->fresh()->bio_id)->toBeNull();
    $this->get(route('hr.attendance.index', ['bio_id' => '200053']))->assertOk()->assertDontSee('Test Staff');
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('mmc_attendance_punches', 2);
});

it('supports separate companies with the same number and an optional attendance link', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    HrEmployee::factory()->create(['company' => 'MI', 'employee_number' => '053', 'full_name' => 'Other Staff']);
    $this->post(route('hr.employees.store'), [
        'company' => 'MPC', 'employee_number' => '053', 'full_name' => 'Directory Test', 'status' => 'active', 'scheduled_workdays' => ['Monday'],
    ])->assertSessionHasNoErrors();
    $this->get(route('hr.employees.index', ['q' => 'MPC - 053']))->assertOk()->assertSee('Directory Test')
        ->assertSee('Not linked')->assertDontSee('Other Staff');
    $this->get(route('hr.employees.index', ['company' => 'MI', 'status' => 'active']))->assertOk()
        ->assertSee('Other Staff')->assertDontSee('Directory Test');
});

it('rejects duplicate identifiers, mismatched prefixes and invalid employment details', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    HrEmployee::factory()->create(['company' => 'MMC', 'employee_number' => '053', 'bio_id' => '200053']);
    $payload = ['full_name' => 'Second Staff', 'company' => 'MMC', 'employee_number' => '053', 'bio_id' => '200053', 'status' => 'active', 'scheduled_workdays' => ['Monday']];
    $this->post(route('hr.employees.store'), $payload)->assertSessionHasErrors(['employee_number', 'bio_id']);
    $this->post(route('hr.employees.store'), array_replace($payload, ['company' => 'MI', 'bio_id' => '300053']))->assertSessionHasErrors('bio_id');
    $this->post(route('hr.employees.store'), ['company' => 'X', 'status' => 'invalid', 'email' => 'x', 'hire_date' => '2026-02-30'])
        ->assertSessionHasErrors(['company', 'full_name', 'employee_number', 'status', 'email', 'hire_date']);
    $this->assertDatabaseCount('hr_employees', 1);
});

it('forbids directory access and changes outside MMC HR', function (string $role, string $company) {
    $this->signInMI($this->miUser($role, $company));
    $employee = HrEmployee::factory()->create();
    $this->get(route('hr.employees.index'))->assertForbidden();
    $this->get(route('hr.employees.show', $employee))->assertForbidden();
    $this->get(route('hr.employees.edit', $employee))->assertForbidden();
    $this->get(route('hr.employees.create'))->assertForbidden();
    $this->post(route('hr.employees.store'))->assertForbidden();
    $this->put(route('hr.employees.update', $employee))->assertForbidden();
    $this->assertDatabaseCount('hr_employees', 1);
})->with([['user', 'MMC'], ['HR', 'MI']]);

it('suggests saved work details on both forms and accepts new or empty values', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $employee = HrEmployee::factory()->create(['department' => 'Design & Planning', 'position' => 'Design Lead']);
    $create = $this->get(route('hr.employees.create'))->assertOk();
    $create->assertSee('role="combobox"', false);
    expect($create->viewData('suggestions')['department'])->toContain('Design & Planning', 'Accounting');
    $payload = ['company' => 'MI', 'employee_number' => '071', 'full_name' => 'Example Staff',
        'status' => 'active', 'department' => 'Design & Planning', 'position' => 'New Coordinator', 'scheduled_workdays' => ['Monday']];
    $this->post(route('hr.employees.store'), $payload)->assertSessionHasNoErrors();
    $edit = $this->get(route('hr.employees.edit', $employee))->assertOk()->assertViewHas('employee', fn (HrEmployee $profile): bool => $profile->positions() === ['Design Lead']);
    expect($edit->viewData('suggestions')['position'])->toContain('New Coordinator');
    expect($edit->viewData('suggestions')['department']->duplicates())->toBeEmpty();
    $new = HrEmployee::where('company', 'MI')->sole();
    $this->put(route('hr.employees.update', $new), array_replace($payload, ['department' => '', 'position' => '']))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('hr_employees', ['id' => $new->id, 'department' => null, 'position' => null]);
});

it('saves multiple IT positions and lets HR find, edit and clear them', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $payload = ['company' => 'MMC', 'employee_number' => '030', 'full_name' => 'IT Example',
        'status' => 'active', 'department' => 'IT', 'positions_present' => '1', 'scheduled_workdays' => ['Monday'],
        'positions' => ['IT Manager', 'Web Developer', 'Technical Support']];
    $this->post(route('hr.employees.store'), $payload)->assertSessionHasNoErrors();
    $employee = HrEmployee::sole();
    expect($employee->positions())->toBe($payload['positions']);
    $this->get(route('hr.employees.show', $employee))->assertOk()->assertSee('IT Manager, Web Developer, Technical Support');
    $this->get(route('hr.employees.index', ['q' => 'Web Developer']))->assertOk()->assertSee('IT Example');
    $this->get(route('hr.employees.edit', $employee))->assertOk()
        ->assertViewHas('itPositions', ['IT Staff', 'IT Manager', 'Web Developer', 'Technical Support'])
        ->assertSee('type="checkbox"', false);
    $payload['positions'] = ['IT Staff', 'Technical Support'];
    $this->put(route('hr.employees.update', $employee), $payload)->assertSessionHasNoErrors();
    expect($employee->fresh()->positions())->toBe($payload['positions']);
    unset($payload['positions']);
    $this->put(route('hr.employees.update', $employee), $payload)->assertSessionHasNoErrors();
    expect($employee->fresh()->positions())->toBeEmpty();
});

it('rejects invalid or repeated job titles without changing existing positions', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $employee = HrEmployee::factory()->create(['department' => 'IT', 'position' => 'IT Staff']);
    $this->put(route('hr.employees.update', $employee), [
        ...$employee->only('company', 'employee_number', 'full_name', 'status', 'department'),
        'positions' => ['Web Developer', 'web developer', str_repeat('x', 101)],
    ])->assertSessionHasErrors(['positions.0', 'positions.2']);
    expect($employee->fresh()->positions())->toBe(['IT Staff']);
});

it('saves and edits employee workdays and scheduled times', function (array $days) {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $payload = ['company' => 'MMC', 'employee_number' => '083', 'full_name' => 'Scheduled Staff',
        'status' => 'active', 'scheduled_workdays' => $days,
        'scheduled_start_time' => '08:30', 'scheduled_end_time' => '17:45'];

    $this->post(route('hr.employees.store'), $payload)->assertSessionHasNoErrors();

    $employee = HrEmployee::sole();
    expect($employee->scheduled_workdays)->toBe($days);
    $edit = $this->get(route('hr.employees.edit', $employee))->assertOk()
        ->assertSee('Scheduled Start Time')->assertSee('Scheduled End Time')
        ->assertSee('value="08:30"', false)->assertSee('value="17:45"', false);
    $document = new DOMDocument;
    $document->loadHTML($edit->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $checkboxes = (new DOMXPath($document))->query('//input[@name="scheduled_workdays[]"]');
    foreach ($checkboxes as $checkbox) {
        expect($checkbox->hasAttribute('checked'))->toBe(in_array($checkbox->getAttribute('value'), $days, true), $document->saveHTML($checkbox));
    }

    $payload = array_replace($payload, ['scheduled_workdays' => ['Sunday'],
        'scheduled_start_time' => '22:00', 'scheduled_end_time' => '06:00']);
    $this->put(route('hr.employees.update', $employee), $payload)->assertSessionHasNoErrors();
    expect($employee->fresh()->scheduled_workdays)->toBe(['Sunday']);
    $this->get(route('hr.employees.edit', $employee))->assertOk()
        ->assertSee('value="22:00"', false)->assertSee('value="06:00"', false);

    $this->put(route('hr.employees.update', $employee), array_replace($payload, [
        'scheduled_start_time' => '', 'scheduled_end_time' => '',
    ]))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('hr_employees', ['id' => $employee->id, 'scheduled_start_time' => null, 'scheduled_end_time' => null]);
})->with([
    'weekdays' => [['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday']],
    'with Saturday' => [['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']],
    'flexible' => [['Tuesday', 'Thursday', 'Sunday']],
]);

it('rejects invalid schedules without creating or changing an employee', function (array $schedule, string $error) {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $employee = HrEmployee::factory()->create(['scheduled_workdays' => ['Monday'],
        'scheduled_start_time' => '08:00', 'scheduled_end_time' => '17:00']);
    $payload = array_replace($employee->only('company', 'employee_number', 'full_name', 'status'), $schedule);

    $this->put(route('hr.employees.update', $employee), $payload)->assertSessionHasErrors($error);
    expect($employee->fresh()->scheduled_workdays)->toBe(['Monday']);
    expect(substr($employee->fresh()->scheduled_start_time, 0, 5))->toBe('08:00');

    $this->post(route('hr.employees.store'), array_replace($payload, ['employee_number' => '999999']))->assertSessionHasErrors($error);
    $this->assertDatabaseCount('hr_employees', 1);
})->with([
    'missing days' => [[], 'scheduled_workdays'],
    'empty days' => [['scheduled_workdays' => []], 'scheduled_workdays'],
    'invalid day' => [['scheduled_workdays' => ['Holiday']], 'scheduled_workdays.0'],
    'duplicate days' => [['scheduled_workdays' => ['Monday', 'Monday']], 'scheduled_workdays.0'],
    'non-list days' => [['scheduled_workdays' => ['day' => 'Monday']], 'scheduled_workdays'],
    'invalid time' => [['scheduled_workdays' => ['Monday'], 'scheduled_start_time' => '25:00', 'scheduled_end_time' => '17:00'], 'scheduled_start_time'],
    'missing end' => [['scheduled_workdays' => ['Monday'], 'scheduled_start_time' => '08:00'], 'scheduled_end_time'],
    'missing start' => [['scheduled_workdays' => ['Monday'], 'scheduled_end_time' => '17:00'], 'scheduled_start_time'],
]);

it('keeps empty workday selections after validation instead of restoring saved days', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $employee = HrEmployee::factory()->create(['scheduled_workdays' => ['Monday']]);

    $this->from(route('hr.employees.edit', $employee))->put(route('hr.employees.update', $employee),
        $employee->only('company', 'employee_number', 'full_name', 'status'))
        ->assertSessionHasErrors(['scheduled_workdays' => 'Select at least one scheduled workday.']);

    $edit = $this->get(route('hr.employees.edit', $employee))->assertOk();
    $document = new DOMDocument;
    $document->loadHTML($edit->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    expect((new DOMXPath($document))->query('//input[@name="scheduled_workdays[]"][@checked]')->length)->toBe(0);
});
