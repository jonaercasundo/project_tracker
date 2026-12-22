<?php

use App\Models\HrEmployee;
use App\Models\MmcBiometricConnection;
use App\Services\MmcAttendanceSync;
use App\Services\ZktecoConnection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\MIWorkflowTestCase;

pest()->extend(MIWorkflowTestCase::class);

beforeEach(function () {
    config(['services.zkteco.ip' => '192.168.0.12', 'services.zkteco.port' => 4370]);
    (require database_path('migrations/2026_11_27_095415_create_mmc_biometric_connections_table.php'))->up();
    (require database_path('migrations/2026_12_15_084309_create_mmc_attendance_punches_table.php'))->up();
    (require database_path('migrations/2026_12_15_090637_create_mmc_attendance_prefixes_table.php'))->up();
    (require database_path('migrations/2026_12_15_091346_create_hr_employees_table.php'))->up();
    (require database_path('migrations/2026_12_16_082201_create_hr_compliance_cutoff_settings_table.php'))->up();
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
    $this->put(route('hr.attendance.prefixes.update'))->assertForbidden();
    $this->get(route('hr.attendance.index'))->assertForbidden();
    $this->get(route('hr.attendance.export'))->assertForbidden();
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

it('maps the first three digits and keeps each original biometric ID', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $this->withoutVite();
    foreach (['100053', '200053', '300053', '999053', '200'] as $bioId) {
        DB::table('mmc_attendance_punches')->insert(['employee_id' => $bioId, 'punched_at' => '2026-12-15 08:00:00', 'punch_code' => 0]);
    }
    $this->get(route('hr.attendance.index'))->assertOk()->assertSee('ID settings')
        ->assertSee('bio_ID')->assertSee('200053')->assertSee('MI - 053')->assertSee('MMC - 053')
        ->assertSee('MPC - 053')->assertSee('Unmapped')->assertDontSee('MMC - </td>', false);

    $this->put(route('hr.attendance.prefixes.update'), ['mappings' => [
        ['prefix' => '200', 'company' => 'MPC'], ['prefix' => '002', 'company' => 'MI'],
    ]])->assertRedirectToRoute('hr.attendance.index')->assertSessionHasNoErrors();
    $this->assertDatabaseHas('mmc_attendance_prefixes', ['prefix' => '002', 'company' => 'MI']);
    $this->assertDatabaseCount('mmc_attendance_prefixes', 2);
    $this->assertDatabaseCount('mmc_attendance_punches', 5);
    $this->get(route('hr.attendance.index', ['employee_id' => 'MPC - 053']))->assertOk()
        ->assertSee('200053')->assertSee('MPC - 053')->assertDontSee('300053');
    $this->get(route('hr.attendance.index', ['bio_id' => '999053']))->assertOk()
        ->assertSee('Unmapped')->assertDontSee('MPC - 053</td>', false);
});

it('filters attendance by employee name before pagination', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $this->withoutVite();
    HrEmployee::factory()->create(['full_name' => 'Maria Santos', 'bio_id' => '200053']);
    HrEmployee::factory()->create(['full_name' => 'Jose Reyes', 'bio_id' => '200054']);
    foreach (['200053', '200054', '999053'] as $bioId) {
        DB::table('mmc_attendance_punches')->insert(['employee_id' => $bioId, 'punched_at' => '2026-12-15 08:00:00', 'punch_code' => 0]);
    }

    $this->get(route('hr.attendance.index', ['employee_name' => 'santos']))->assertOk()
        ->assertSee('Maria Santos')->assertSee('1 punches')->assertDontSee('Jose Reyes')->assertDontSee('999053');
});

it('filters attendance by configured company prefixes', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $this->withoutVite();
    foreach (['100053', '200053', '300053', '999053'] as $bioId) {
        DB::table('mmc_attendance_punches')->insert(['employee_id' => $bioId, 'punched_at' => '2026-12-15 08:00:00', 'punch_code' => 0]);
    }

    $this->get(route('hr.attendance.index', ['company' => 'MMC']))->assertOk()
        ->assertSee('1 punches')->assertSee('200053')->assertDontSee('100053')->assertDontSee('300053')->assertDontSee('999053');
    DB::table('mmc_attendance_prefixes')->where('prefix', '200')->update(['company' => 'MPC']);
    $this->get(route('hr.attendance.index', ['company' => 'MPC']))->assertOk()
        ->assertSee('2 punches')->assertSee('200053')->assertSee('300053')->assertDontSee('100053');
    $this->get(route('hr.attendance.index', ['company' => 'OTHER']))->assertSessionHasErrors('company');
});

it('downloads every matching attendance punch as an Excel workbook', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    HrEmployee::factory()->create(['full_name' => '=HYPERLINK("bad")', 'bio_id' => '200053']);
    foreach (range(1, 31) as $day) {
        DB::table('mmc_attendance_punches')->insert(['employee_id' => '200053', 'punched_at' => sprintf('2026-12-%02d 08:00:00', $day), 'punch_code' => 0]);
    }
    DB::table('mmc_attendance_punches')->insert(['employee_id' => '100053', 'punched_at' => '2026-12-15 08:00:00', 'punch_code' => 0]);

    $response = $this->get(route('hr.attendance.export', ['company' => 'MMC', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31']))
        ->assertOk()->assertDownload('attendance-'.now('Asia/Manila')->format('Y-m-d').'.xlsx')
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    $path = tempnam(sys_get_temp_dir(), 'attendance-');
    try {
        file_put_contents($path, $response->streamedContent());
        $workbook = IOFactory::createReader('Xlsx')->load($path);
        $sheet = $workbook->getActiveSheet();
        expect($sheet->getHighestDataRow())->toBe(32)
            ->and($sheet->getCell('A2')->getValue())->toBe('MMC')
            ->and($sheet->getCell('B2')->getValue())->toBe('200053')
            ->and($sheet->getCell('D2')->getValue())->toBe('=HYPERLINK("bad")')
            ->and($sheet->getCell('D2')->getDataType())->toBe(DataType::TYPE_STRING)
            ->and($sheet->getCell('E32')->getValue())->toBe('2026-12-31')
            ->and($sheet->getCell('F1')->getValue())->toBe('Time In')
            ->and($sheet->getCell('G1')->getValue())->toBe('Time Out')
            ->and($sheet->getCell('H2')->getValue())->toBe('Missing punch out');
        $workbook->disconnectWorksheets();
    } finally {
        unlink($path);
    }
});

it('combines daily in and out punches and flags incomplete days in the Excel download', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    foreach ([
        ['2026-12-07 08:00:00', 0], ['2026-12-07 08:30:00', 4],
        ['2026-12-07 17:00:00', 1], ['2026-12-07 18:00:00', 5],
        ['2026-12-08 17:00:00', 1], ['2026-12-09 08:00:00', 0],
        ['2026-12-10 12:00:00', 99],
    ] as [$punchedAt, $punchCode]) {
        DB::table('mmc_attendance_punches')->insert(['employee_id' => '200053', 'punched_at' => $punchedAt, 'punch_code' => $punchCode]);
    }

    $response = $this->get(route('hr.attendance.export', ['bio_id' => '200053']))->assertOk();
    $path = tempnam(sys_get_temp_dir(), 'attendance-');
    try {
        file_put_contents($path, $response->streamedContent());
        $workbook = IOFactory::createReader('Xlsx')->load($path);
        $sheet = $workbook->getActiveSheet();
        expect($sheet->getHighestDataRow())->toBe(5)
            ->and($sheet->getCell('E2')->getValue())->toBe('2026-12-07')
            ->and($sheet->getCell('F2')->getValue())->toBe('08:00:00 AM')
            ->and($sheet->getCell('G2')->getValue())->toBe('06:00:00 PM')
            ->and($sheet->getCell('H2')->getValue())->toBeNull()
            ->and($sheet->getCell('F3')->getValue())->toBeNull()
            ->and($sheet->getCell('G3')->getValue())->toBe('05:00:00 PM')
            ->and($sheet->getCell('H3')->getValue())->toBe('Missing punch in')
            ->and($sheet->getCell('F4')->getValue())->toBe('08:00:00 AM')
            ->and($sheet->getCell('G4')->getValue())->toBeNull()
            ->and($sheet->getCell('H4')->getValue())->toBe('Missing punch out')
            ->and($sheet->getCell('H5')->getValue())->toBe('Missing punch in and out');
        $workbook->disconnectWorksheets();
    } finally {
        unlink($path);
    }
});

it('filters attendance by configured cutoff dates including both boundary days', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $this->withoutVite();
    DB::table('hr_compliance_cutoff_settings')->insert(['first_cutoff_day' => 6, 'second_cutoff_day' => 20]);
    foreach (['2026-11-20 23:59:59', '2026-11-21 00:00:00', '2026-12-06 23:59:59', '2026-12-07 00:00:00', '2026-12-20 23:59:59', '2026-12-21 00:00:00'] as $punchedAt) {
        DB::table('mmc_attendance_punches')->insert(['employee_id' => '200053', 'punched_at' => $punchedAt, 'punch_code' => 0]);
    }

    $this->get(route('hr.attendance.index', ['cutoff_type' => 'first', 'cutoff_month' => 12, 'cutoff_year' => 2026]))
        ->assertOk()->assertSee('2 punches')->assertSee('Nov 21, 2026')->assertSee('Dec 6, 2026')
        ->assertDontSee('Dec 7, 2026');
    $this->get(route('hr.attendance.index', ['cutoff_type' => 'second', 'cutoff_month' => 12, 'cutoff_year' => 2026]))
        ->assertOk()->assertSee('2 punches')->assertSee('Dec 7, 2026')->assertSee('Dec 20, 2026')
        ->assertDontSee('Dec 6, 2026')->assertDontSee('Dec 21, 2026');
});

it('filters attendance by a custom date range and rejects an invalid range', function () {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $this->withoutVite();
    foreach (['2026-12-05 23:59:59', '2026-12-06 00:00:00', '2026-12-20 23:59:59', '2026-12-21 00:00:00'] as $punchedAt) {
        DB::table('mmc_attendance_punches')->insert(['employee_id' => '200053', 'punched_at' => $punchedAt, 'punch_code' => 0]);
    }

    $this->get(route('hr.attendance.index', ['start_date' => '2026-12-06', 'end_date' => '2026-12-20']))
        ->assertOk()->assertSee('2 punches')->assertSee('Dec 6, 2026')->assertSee('Dec 20, 2026')
        ->assertDontSee('Dec 5, 2026')->assertDontSee('Dec 21, 2026');
    $this->get(route('hr.attendance.index', ['start_date' => '2026-12-20', 'end_date' => '2026-12-06']))
        ->assertSessionHasErrors('end_date');
});

it('keeps assigned prefixes when invalid mappings are submitted', function (string $prefix, string $company) {
    $this->signInMI($this->miUser('HR', 'MMC'));
    $this->put(route('hr.attendance.prefixes.update'), ['mappings' => [
        ['prefix' => '100', 'company' => 'MMC'], compact('prefix', 'company'),
    ]])->assertSessionHasErrors();
    $this->assertDatabaseHas('mmc_attendance_prefixes', ['prefix' => '100', 'company' => 'MI']);
    $this->assertDatabaseCount('mmc_attendance_prefixes', 3);
})->with([['100', 'MI'], ['1a0', 'MI'], ['12', 'MMC'], ['301', 'invalid']]);
