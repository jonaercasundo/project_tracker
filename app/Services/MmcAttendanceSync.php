<?php

namespace App\Services;

use App\Models\MmcBiometricConnection;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class MmcAttendanceSync
{
    public function __construct(private ZktecoConnection $terminal, private ZktecoAttendanceReader $reader) {}

    public function connection(): ?MmcBiometricConnection
    {
        return MmcBiometricConnection::query()->whereKey('MMC')
            ->where('device_ip', config('services.zkteco.ip'))
            ->where('tcp_port', config('services.zkteco.port'))->first();
    }

    public function run(bool $scheduled = false): ?int
    {
        $lock = Cache::lock('mmc-g1-attendance', 900);
        if (! $lock->get()) {
            return null;
        }

        try {
            $now = now('Asia/Manila');
            $runs = DB::table('mmc_attendance_syncs');
            $runs->where('status', 'running')->where('started_at', '<', $now->copy()->subMinutes(15))
                ->update(['status' => 'failed', 'message' => 'Sync interrupted. Please retry.']);
            $latest = DB::table('mmc_attendance_syncs')->latest('id')->first();
            if ($latest?->status === 'running') {
                return null;
            }
            $queued = $latest?->status === 'pending';
            if ($scheduled && ! $queued && ($now->format('H:i') !== '00:00'
                || ($latest && $latest->started_at >= $now->copy()->startOfDay()->toDateTimeString()))) {
                return null;
            }

            $state = ['status' => 'running', 'started_at' => $now];
            if ($queued) {
                $id = $latest->id;
                DB::table('mmc_attendance_syncs')->where('id', $id)->update($state);
            } else {
                $id = DB::table('mmc_attendance_syncs')->insertGetId($state);
            }

            try {
                $device = $this->connection() ?? throw new DomainException('Save the G1 connection settings before syncing.');
                $buffer = $this->terminal->attendance($device->device_ip, $device->tcp_port, $device->comm_key);

                return DB::transaction(function () use ($buffer, $id): int {
                    $count = 0;
                    $batch = [];
                    foreach ($this->reader->records($buffer) as $record) {
                        $batch[] = $record;
                        if (count($batch) === 250) {
                            $count += DB::table('mmc_attendance_punches')->insertOrIgnore($batch);
                            $batch = [];
                        }
                    }
                    if ($batch) {
                        $count += DB::table('mmc_attendance_punches')->insertOrIgnore($batch);
                    }
                    DB::table('mmc_attendance_syncs')->where('id', $id)->update([
                        'status' => 'completed', 'finished_at' => now('Asia/Manila'), 'imported' => $count,
                    ]);

                    return $count;
                });
            } catch (Throwable $e) {
                $message = $e instanceof DomainException ? $e->getMessage() : 'Attendance import failed. Check the server logs.';
                DB::table('mmc_attendance_syncs')->where('id', $id)->update([
                    'status' => 'failed', 'finished_at' => now('Asia/Manila'), 'message' => $message,
                ]);
                if (! $e instanceof DomainException) {
                    report(new \RuntimeException('G1 sync failed: '.$e::class.' at '.$e->getFile().':'.$e->getLine()));
                }
                throw new DomainException($message);
            }
        } finally {
            $lock->release();
        }
    }
}
