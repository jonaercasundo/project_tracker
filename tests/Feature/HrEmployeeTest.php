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
        'bio_id' => '200053', 'hire_date' => '2026-10-12', 'status' => 'active', 'department' => 'Operations'];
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
        'company' => 'MPC', 'employee_number' => '053', 'full_name' => 'Directory Test', 'status' => 'active',
    ])->assertSessionHasNoErrors();
    $this->get(route('hr.employees.index', ['q' => 'MPC - 053']))->assertOk()->assertSee('Directory Test')
        ->assertSee('Not linked')->assertDontSee('Other Staff');
    $this->get(route('hr.employees.index', ['company' => 'MI', 'status' => 'active']))->assertOk()
        ->assertSee('Other Staff')->assertDontSee('Directory Test');
});

it('rejects duplicate identifiers, mismatched prefixes and invalid employment details', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    HrEmployee::factory()->create(['company' => 'MMC', 'employee_number' => '053', 'bio_id' => '200053']);
    $payload = ['full_name' => 'Second Staff', 'company' => 'MMC', 'employee_number' => '053', 'bio_id' => '200053', 'status' => 'active'];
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
        'status' => 'active', 'department' => 'Design & Planning', 'position' => 'New Coordinator'];
    $this->post(route('hr.employees.store'), $payload)->assertSessionHasNoErrors();
    $edit = $this->get(route('hr.employees.edit', $employee))->assertOk()->assertSee('value="Design Lead"', false);
    expect($edit->viewData('suggestions')['position'])->toContain('New Coordinator');
    expect($edit->viewData('suggestions')['department']->duplicates())->toBeEmpty();
    $new = HrEmployee::where('company', 'MI')->sole();
    $this->put(route('hr.employees.update', $new), array_replace($payload, ['department' => '', 'position' => '']))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('hr_employees', ['id' => $new->id, 'department' => null, 'position' => null]);
});
