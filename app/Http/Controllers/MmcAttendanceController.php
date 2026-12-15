<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAttendancePrefixesRequest;
use App\Models\HrEmployee;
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
            'bio_id' => ['nullable', 'string', 'max:24'],
            'employee_id' => ['nullable', 'string', 'max:40'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $mappings = DB::table('mmc_attendance_prefixes')->orderBy('prefix')->get();
        $punches = DB::table('mmc_attendance_punches');
        if (filled($filters['bio_id'] ?? null)) {
            $punches->where('employee_id', $filters['bio_id']);
        }
        if (filled($filters['employee_id'] ?? null)) {
            $search = strtoupper(trim($filters['employee_id']));
            $ids = [];
            if (preg_match('/^(?:([A-Z]+)\s*-\s*)?([0-9]+)$/D', $search, $matches)) {
                foreach ($mappings as $mapping) {
                    if ($matches[1] === '' || $matches[1] === $mapping->company) {
                        $ids[] = $mapping->prefix.$matches[2];
                    }
                }
                if ($matches[1] === '') {
                    $ids[] = $search;
                }
            }
            $punches->whereIn('employee_id', $ids);
        }
        if (filled($filters['date'] ?? null)) {
            $punches->whereBetween('punched_at', [$filters['date'].' 00:00:00', $filters['date'].' 23:59:59']);
        }

        $page = $punches->latest('punched_at')->latest('id')->paginate(30)->withPath(route('hr.attendance.index'))->appends($filters);
        $employees = HrEmployee::query()->whereIn('bio_id', $page->pluck('employee_id'))
            ->get(['id', 'full_name', 'bio_id'])->keyBy('bio_id');

        return view('hr.attendance', [
            'employees' => $employees,
            'mappings' => $mappings,
            'companies' => HrEmployee::COMPANIES,
            'prefixes' => $mappings->pluck('company', 'prefix')->all(),
            'configured' => $sync->connection() !== null,
            'latest' => DB::table('mmc_attendance_syncs')->latest('id')->first(),
            'punches' => $page,
        ]);
    }

    public function updatePrefixes(UpdateAttendancePrefixesRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            DB::table('mmc_attendance_prefixes')->delete();
            DB::table('mmc_attendance_prefixes')->insert($request->validated('mappings'));
        });

        return to_route('hr.attendance.index')->with('success', 'Company prefixes saved.');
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
