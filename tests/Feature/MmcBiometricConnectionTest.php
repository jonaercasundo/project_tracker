<?php

use App\Models\MmcBiometricConnection;
use App\Services\MmcAttendanceSync;
use App\Services\ZktecoConnection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Tests\MIWorkflowTestCase;

pest()->extend(MIWorkflowTestCase::class);

beforeEach(function () {
    config(['services.zkteco.ip' => '192.168.0.12', 'services.zkteco.port' => 4370]);
    (require database_path('migrations/2026_11_27_095415_create_mmc_biometric_connections_table.php'))->up();
    (require database_path('migrations/2026_12_15_084309_create_mmc_attendance_punches_table.php'))->up();
});

it('returns the terminal result without flashing or saving the entered key', function (string $status) {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $this->mock(ZktecoConnection::class)->shouldReceive('test')->once()
        ->with('192.168.0.12', 4370, '012345')->andReturn(['status' => $status, 'message' => 'Result']);

    $this->post(route('hr.biometric.test'), [
        'device_ip' => '192.168.0.12', 'tcp_port' => '4370', 'device_id' => 1, 'password' => '012345',
    ])->assertRedirectToRoute('hr.biometric.index')->assertSessionHas('connection_test.status', $status)
        ->assertSessionHasInput('device_ip', '192.168.0.12')->assertSessionMissing('_old_input.password');

    $this->assertDatabaseCount('mmc_biometric_connections', 0);
})->with(['success', 'failure']);

it('encrypts the saved key and uses it when testing with a blank key', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $details = ['device_ip' => '192.168.0.12', 'tcp_port' => 4370, 'device_id' => 1];
    $this->post(route('hr.biometric.update'), $details + ['password' => '123456'])->assertSessionHasNoErrors();
    expect(MmcBiometricConnection::sole()->getRawOriginal('comm_key'))->not->toBe('123456');

    $this->mock(ZktecoConnection::class)->shouldReceive('test')->once()
        ->with('192.168.0.12', 4370, '123456')->andReturn(['status' => 'success', 'message' => 'Result']);
    $this->post(route('hr.biometric.test'), $details)->assertSessionHas('connection_test.status', 'success');
});

it('rejects a different target before opening a connection', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $this->mock(ZktecoConnection::class)->shouldNotReceive('test');
    $this->post(route('hr.biometric.test'), [
        'device_ip' => '192.168.0.13', 'tcp_port' => 80, 'device_id' => 1,
    ])->assertSessionHasErrors(['device_ip', 'tcp_port']);
});

it('restricts the terminal to MMC HR', function (string $role, string $company) {
    $this->signInMI($this->miUser($role, $company));
    $this->mock(ZktecoConnection::class)->shouldNotReceive('test');
    $this->post(route('hr.biometric.test'))->assertForbidden();
})->with([['user', 'MMC'], ['HR', 'MI']]);

it('does not transfer a saved key to a different terminal address', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    MmcBiometricConnection::factory()->create(['device_ip' => '192.168.0.13']);

    $this->post(route('hr.biometric.update'), [
        'device_ip' => '192.168.0.12', 'tcp_port' => '4370', 'device_id' => 1,
    ])->assertSessionHasNoErrors();

    expect(MmcBiometricConnection::sole()->comm_key)->toBeNull();
});

it('queues a manual attendance import and deduplicates the midnight replay', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    MmcBiometricConnection::factory()->create(['device_ip' => '192.168.0.12', 'comm_key' => '0']);
    $this->travelTo(Carbon::parse('2026-12-15 23:59:00', 'Asia/Manila'));
    $this->mock(ZktecoConnection::class)->shouldReceive('attendance')->twice()
        ->with('192.168.0.12', 4370, '0')->andReturn(pack('Vva24CVCx8', 40, 1, '007', 1, 86401, 1));
    $sync = app(MmcAttendanceSync::class);
    expect($sync->run(true))->toBeNull();
    $this->post(route('hr.attendance.sync'))->assertRedirectToRoute('hr.attendance.index');
    $this->post(route('hr.attendance.sync'))->assertRedirectToRoute('hr.attendance.index');
    $this->assertDatabaseCount('mmc_attendance_syncs', 1);
    expect($sync->run(true))->toBe(1);
    $this->travel(1)->minute();
    expect($sync->run(true))->toBe(0);
    expect($sync->run(true))->toBeNull();
    $this->assertDatabaseCount('mmc_attendance_punches', 1);
    $this->assertDatabaseHas('mmc_attendance_punches', ['employee_id' => '007', 'punched_at' => '2000-01-02 00:00:01']);
    $this->assertDatabaseHas('mmc_attendance_syncs', ['status' => 'completed', 'imported' => 0]);
});

it('rolls back the whole import when a later record is invalid', function () {
    MmcBiometricConnection::factory()->create(['device_ip' => '192.168.0.12']);
    $data = str_repeat(pack('va24CVCx8', 1, '007', 1, 86401, 1), 250).str_repeat("\0", 40);
    $this->mock(ZktecoConnection::class)->shouldReceive('attendance')->once()->andReturn(pack('V', strlen($data)).$data);
    expect(fn () => app(MmcAttendanceSync::class)->run())->toThrow(DomainException::class);
    $this->assertDatabaseCount('mmc_attendance_punches', 0);
    $this->assertDatabaseHas('mmc_attendance_syncs', ['status' => 'failed']);
});

it('requires saved settings before queueing attendance', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $this->post(route('hr.attendance.sync'))->assertRedirectToRoute('hr.biometric.index');
    $this->assertDatabaseCount('mmc_attendance_syncs', 0);
});

it('keeps attendance viewing and syncing within MMC HR', function (string $role, string $company) {
    $this->signInMI($this->miUser($role, $company));
    $this->get(route('hr.attendance.index'))->assertForbidden();
    $this->post(route('hr.attendance.sync'))->assertForbidden();
    $this->assertDatabaseCount('mmc_attendance_syncs', 0);
})->with([['user', 'MMC'], ['HR', 'MI']]);

it('shows separate local date, time and terminal status for each attendance punch', function () {
    $rows = collect([0, 1, 4, 5, 99])->map(fn (int $code): object => (object) [
        'employee_id' => '007',
        'punched_at' => $code === 0 ? '2026-12-15 00:03:07' : '2026-12-15 17:20:59',
        'punch_code' => $code,
    ]);

    $this->view('hr.attendance-table', [
        'punches' => new LengthAwarePaginator($rows, 5, 30),
    ])->assertSeeInOrder(['>Date<', '>Time<', '>Status<', 'Dec 15, 2026', '12:03:07 AM', '>IN<',
        '05:20:59 PM', '>OUT<', '>OT IN<', '>OT OUT<', '>Code 99<'], false);
});
