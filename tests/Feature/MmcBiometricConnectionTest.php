<?php

use App\Models\MmcBiometricConnection;
use App\Services\ZktecoConnection;
use Tests\MIWorkflowTestCase;

pest()->extend(MIWorkflowTestCase::class);

beforeEach(function () {
    config(['services.zkteco.ip' => '192.168.0.12', 'services.zkteco.port' => 4370]);
    (require database_path('migrations/2026_11_27_095415_create_mmc_biometric_connections_table.php'))->up();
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
