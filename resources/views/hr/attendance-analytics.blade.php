<x-project_app-layout>
    @php
        $chartColor = ['tardiness' => '#dc2626', 'absence' => '#ea580c', 'half_day' => '#ca8a04'][$filters['metric']];
    @endphp
    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <div>
            <a href="{{ route('hr.index') }}" class="text-xs font-bold text-blue-700">← Human Resources</a>
            <h1 class="mt-4 text-2xl font-extrabold tracking-tight text-slate-900">Attendance analytics</h1>
            <p class="mt-1 text-sm text-slate-600">See how attendance findings change week by week for all employees or one employee.</p>
        </div>

        <form method="GET" action="{{ route('hr.attendance-analytics.index') }}" class="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-5 text-sm shadow-sm">
            <label class="font-semibold text-slate-700">Finding
                <select name="metric" class="mt-1 block min-w-36 rounded-xl border-slate-200 text-sm font-normal">
                    <option value="tardiness" @selected($filters['metric'] === 'tardiness')>Late</option>
                    <option value="absence" @selected($filters['metric'] === 'absence')>Absences</option>
                    <option value="half_day" @selected($filters['metric'] === 'half_day')>Half day</option>
                </select>
            </label>
            <label class="font-semibold text-slate-700">Employee
                <select name="employee_id" class="mt-1 block max-w-64 rounded-xl border-slate-200 text-sm font-normal">
                    <option value="">All employees</option>
                    @foreach ($employees as $employee)
                        <option value="{{ $employee->id }}" @selected((string) $filters['employee_id'] === (string) $employee->id)>{{ $employee->full_name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="font-semibold text-slate-700">Start date
                <input type="date" name="start_date" value="{{ $filters['start_date'] }}" class="mt-1 block rounded-xl border-slate-200 text-sm font-normal">
            </label>
            <label class="font-semibold text-slate-700">End date
                <input type="date" name="end_date" value="{{ $filters['end_date'] }}" class="mt-1 block rounded-xl border-slate-200 text-sm font-normal">
            </label>
            <button class="rounded-xl bg-blue-700 px-4 py-2.5 font-bold text-white hover:bg-blue-800">View trend</button>
            @if ($errors->any())
                <p class="w-full text-xs font-semibold text-red-600">Choose a valid finding, employee, and date range before today.</p>
            @endif
        </form>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Weekly findings</p>
                    <h2 class="mt-1 text-xl font-extrabold text-slate-900">{{ $metricLabel }} trend</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ $filters['start_date'] }} to {{ $filters['end_date'] }} · {{ $filters['employee_id'] ? $employees->firstWhere('id', $filters['employee_id'])?->full_name : 'All employees' }}</p>
                </div>
                <div class="flex items-center gap-2 rounded-xl bg-slate-50 px-4 py-2 text-sm text-slate-700">
                    <span class="h-2.5 w-2.5 rounded-full" style="background-color: {{ $chartColor }}"></span>
                    <span class="font-bold">{{ number_format($total) }}</span> findings in range
                </div>
            </div>

            @if ($previousFour !== null)
                <div class="mt-5 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700">
                    <span class="font-bold {{ $recentFour < $previousFour ? 'text-emerald-700' : ($recentFour > $previousFour ? 'text-red-700' : 'text-slate-700') }}">
                        {{ $recentFour < $previousFour ? 'Fewer findings' : ($recentFour > $previousFour ? 'More findings' : 'No change') }}
                    </span>
                    in the latest four chart weeks: {{ $recentFour }} versus {{ $previousFour }} in the four weeks before them.
                </div>
            @endif

            <div class="mt-6 overflow-x-auto" role="img" aria-label="Line graph of weekly {{ strtolower($metricLabel) }} findings from {{ $filters['start_date'] }} to {{ $filters['end_date'] }}">
                <svg width="{{ $chartWidth }}" height="280" viewBox="0 0 {{ $chartWidth }} 280" class="max-w-none" aria-hidden="true">
                    <line x1="56" y1="46" x2="{{ $chartWidth - 32 }}" y2="46" stroke="#e2e8f0" />
                    <line x1="56" y1="136" x2="{{ $chartWidth - 32 }}" y2="136" stroke="#e2e8f0" />
                    <line x1="56" y1="226" x2="{{ $chartWidth - 32 }}" y2="226" stroke="#cbd5e1" />
                    <text x="48" y="50" text-anchor="end" fill="#64748b" font-size="11">{{ $axisMaximum }}</text>
                    <text x="48" y="140" text-anchor="end" fill="#64748b" font-size="11">{{ number_format($axisMaximum / 2, 1) }}</text>
                    <text x="48" y="230" text-anchor="end" fill="#64748b" font-size="11">0</text>
                    <polyline points="{{ $pointString }}" fill="none" stroke="{{ $chartColor }}" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />
                    @foreach ($points as $point)
                        <circle cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="5" fill="white" stroke="{{ $chartColor }}" stroke-width="3">
                            <title>Week of {{ $point['label'] }}: {{ $point['count'] }} findings</title>
                        </circle>
                        <text x="{{ $point['x'] }}" y="252" text-anchor="middle" fill="#64748b" font-size="11">{{ $point['label'] }}</text>
                    @endforeach
                </svg>
            </div>
            @if ($total === 0)
                <p class="mt-2 text-sm text-slate-500">No {{ strtolower($metricLabel) }} findings were recorded in this selection.</p>
            @endif
            <p class="mt-4 text-xs text-slate-500">Counts are review indicators based on scheduled workdays, recorded punches, and approved leave. Lower counts suggest improvement; verify records before making an HR decision. Half day means clocking in at or after noon for a morning shift, or recording less than half the scheduled shift.</p>
        </section>

        <details class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <summary class="cursor-pointer font-bold text-slate-900">Weekly figures</summary>
            <div class="mt-4 max-h-72 overflow-y-auto">
                <table class="w-full text-left text-sm text-slate-700">
                    <thead class="sticky top-0 bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-3 py-2">Week starting</th><th class="px-3 py-2 text-right">Findings</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($weeks as $week)
                            <tr><td class="px-3 py-2">{{ $week['start'] }}</td><td class="px-3 py-2 text-right font-semibold">{{ $week['count'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    </div>
</x-project_app-layout>
