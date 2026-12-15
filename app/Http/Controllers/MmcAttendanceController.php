<?php

namespace App\Http\Controllers;

use App\Services\MmcAttendanceSync;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class MmcAttendanceController extends Controller
{
    public function index(Request $request, MmcAttendanceSync $sync): View
    {
        $filters = $request->validate([
            'employee_id' => ['nullable', 'string', 'max:24'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $punches = DB::table('mmc_attendance_punches');
        if (filled($filters['employee_id'] ?? null)) {
            $punches->where('employee_id', $filters['employee_id']);
        }
        if (filled($filters['date'] ?? null)) {
            $punches->whereBetween('punched_at', [$filters['date'].' 00:00:00', $filters['date'].' 23:59:59']);
        }

        return view('hr.attendance', [
            'configured' => $sync->connection() !== null,
            'latest' => DB::table('mmc_attendance_syncs')->latest('id')->first(),
            'punches' => $punches->latest('punched_at')->latest('id')->paginate(30)->withPath(route('hr.attendance.index'))->appends($filters),
        ]);
    }

    public function sync(MmcAttendanceSync $sync): RedirectResponse
    {
        if (! $sync->connection()) {
            return to_route('hr.biometric.index')->with('error', 'Save the G1 settings before syncing attendance.');
        }

        Cache::lock('mmc-g1-attendance', 900)->get(function (): void {
            $latest = DB::table('mmc_attendance_syncs')->latest('id')->first();
            if (! in_array($latest?->status, ['pending', 'running'], true)) {
                DB::table('mmc_attendance_syncs')->insert(['status' => 'pending']);
            }
        });

        return to_route('hr.attendance.index');
    }
}
