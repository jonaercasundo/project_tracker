<x-project_app-layout>
    <div class="mx-auto max-w-5xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <a href="{{ route('hr.index') }}" class="text-xs font-bold text-blue-700">← HR workspace</a>
                <h1 class="mt-4 text-2xl font-extrabold text-slate-900">Time and attendance</h1>
                <p class="mt-1 text-sm text-slate-500">ZKTeco G1 · Automatic sync at midnight, Manila time (UTC+8)</p>
            </div>
            @php($busy = in_array($latest?->status, ['pending', 'running'], true))
            <div class="flex flex-wrap items-center gap-3">
                <button type="button" x-data x-on:click="$dispatch('open-modal', 'attendance-prefixes')" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-50">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M3 7h4m4 0h10M3 17h10m4 0h4"/><circle cx="9" cy="7" r="2"/><circle cx="15" cy="17" r="2"/></svg>
                    ID settings
                </button>
                <form method="POST" action="{{ route('hr.attendance.sync') }}">
                    @csrf
                    <button @disabled($busy || ! $configured) class="rounded-xl bg-blue-700 px-5 py-2.5 text-sm font-bold text-white hover:bg-blue-800 disabled:opacity-50">Sync now</button>
                </form>
            </div>
        </div>
        @include('hr.prefix-settings')
        @if (session('success'))
            <p role="status" class="rounded-xl bg-emerald-50 p-4 text-sm text-emerald-700">{{ session('success') }}</p>
        @endif
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4 text-sm">
            <div role="status" class="font-semibold text-slate-700">
                @if (! $configured)
                    Save the terminal settings to start syncing.
                @elseif ($busy)
                    {{ $latest->status === 'pending' ? 'Queued for the next minute.' : 'Importing punches from the G1…' }}
                    <a class="text-blue-700" href="{{ route('hr.attendance.index', request()->only('bio_id', 'employee_id', 'employee_name', 'company', 'date', 'cutoff_type', 'cutoff_month', 'cutoff_year', 'start_date', 'end_date', 'page')) }}">Refresh status</a>
                @elseif ($latest?->status === 'failed')
                    <span class="text-rose-700">{{ $latest->message }}</span>
                @elseif ($latest)
                    Last sync {{ $latest->finished_at }} · {{ number_format($latest->imported) }} new punches
                @else
                    Ready for the first sync.
                @endif
            </div>
            <a class="text-xs font-bold text-blue-700" href="{{ route('hr.biometric.index') }}">Connection settings</a>
        </div>
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <form class="grid grid-cols-1 gap-3 p-5 text-xs font-semibold text-slate-700 sm:grid-cols-2 lg:grid-cols-5" method="GET" action="{{ route('hr.attendance.index') }}"
                  x-data="{
                      cutoffType: @js($filters['cutoff_type'] ?? ''),
                      cutoffMonth: @js($filters['cutoff_month'] ?? now('Asia/Manila')->month),
                      cutoffYear: @js($filters['cutoff_year'] ?? now('Asia/Manila')->year),
                      firstDay: @js($cutoffSettings['first_cutoff_day']),
                      secondDay: @js($cutoffSettings['second_cutoff_day']),
                      fillDates() {
                          if (!this.cutoffType || !this.cutoffMonth || !this.cutoffYear) return;
                          const date = (month, day) => new Date(Date.UTC(Number(this.cutoffYear), month, day)).toISOString().slice(0, 10);
                          const month = Number(this.cutoffMonth) - 1;
                          this.$refs.startDate.value = this.cutoffType === 'first'
                              ? date(month - 1, this.secondDay + 1) : date(month, this.firstDay + 1);
                          this.$refs.endDate.value = this.cutoffType === 'first'
                              ? date(month, this.firstDay) : date(month, this.secondDay);
                          this.$refs.punchDate.value = '';
                      }
                  }">
                <label class="min-w-0">bio_ID<input name="bio_id" maxlength="24" placeholder="200053" class="mt-1 block w-full min-w-0 rounded-xl border-slate-200 text-sm" value="{{ request('bio_id') }}"></label>
                <label class="min-w-0">Employee ID<input name="employee_id" maxlength="40" placeholder="MMC - 053" class="mt-1 block w-full min-w-0 rounded-xl border-slate-200 text-sm" value="{{ request('employee_id') }}"></label>
                <label class="min-w-0">Employee name<input name="employee_name" maxlength="150" placeholder="Search name" class="mt-1 block w-full min-w-0 rounded-xl border-slate-200 text-sm" value="{{ request('employee_name') }}"></label>
                <label class="min-w-0">Company
                    <select name="company" class="mt-1 block w-full min-w-0 rounded-xl border-slate-200 text-sm font-normal">
                        <option value="">All companies</option>
                        @foreach ($companies as $company)
                            <option value="{{ $company }}" @selected(($filters['company'] ?? '') === $company)>{{ $company }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="min-w-0">Cutoff
                    <select name="cutoff_type" x-model="cutoffType" x-on:change="fillDates()" class="mt-1 block w-full min-w-0 rounded-xl border-slate-200 text-sm font-normal">
                        <option value="">Custom dates</option>
                        <option value="first">1st cutoff</option>
                        <option value="second">2nd cutoff</option>
                    </select>
                </label>
                <label class="min-w-0">Month
                    <select name="cutoff_month" x-model="cutoffMonth" x-on:change="fillDates()" class="mt-1 block w-full min-w-0 rounded-xl border-slate-200 text-sm font-normal">
                        @foreach (range(1, 12) as $month)
                            <option value="{{ $month }}">{{ \Carbon\CarbonImmutable::create(2000, $month, 1)->format('F') }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="min-w-0">Year<input name="cutoff_year" x-model="cutoffYear" x-on:change="fillDates()" type="number" min="2000" max="2100" class="mt-1 block w-full min-w-0 rounded-xl border-slate-200 text-sm font-normal"></label>
                <label class="min-w-0">Date from<input name="start_date" x-ref="startDate" x-on:change="cutoffType = ''" type="date" class="mt-1 block w-full min-w-0 rounded-xl border-slate-200 text-sm font-normal" value="{{ $filters['start_date'] ?? '' }}"></label>
                <label class="min-w-0">Date to<input name="end_date" x-ref="endDate" x-on:change="cutoffType = ''" type="date" class="mt-1 block w-full min-w-0 rounded-xl border-slate-200 text-sm font-normal" value="{{ $filters['end_date'] ?? '' }}"></label>
                <label class="min-w-0">Punch date<input name="date" x-ref="punchDate" type="date" class="mt-1 block w-full min-w-0 rounded-xl border-slate-200 text-sm" value="{{ request('date') }}"></label>
                <div class="col-span-full flex flex-wrap items-center justify-start gap-3 pt-1 sm:justify-end">
                    <button class="rounded-xl bg-slate-100 px-4 py-2.5 hover:bg-slate-200">Filter</button>
                    <button type="submit" formaction="{{ route('hr.attendance.export') }}" class="rounded-xl bg-blue-700 px-4 py-2.5 text-white hover:bg-blue-800">Download Excel</button>
                    <a class="px-2 py-2.5 text-blue-700" href="{{ route('hr.attendance.index') }}">Reset</a>
                </div>
            </form>
            @if ($punches->isEmpty() && request()->hasAny(['bio_id', 'employee_id', 'employee_name', 'company', 'date', 'cutoff_type', 'start_date', 'end_date', 'page']))
                <a href="{{ route('hr.attendance.index') }}" class="block px-5 pb-3 text-sm font-semibold text-blue-700">Show all punches</a>
            @endif
            @include('hr.attendance-table')
            <div class="p-5">{{ $punches->links() }}</div>
        </section>
    </div>
</x-project_app-layout>
