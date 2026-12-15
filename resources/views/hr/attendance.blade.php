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
                    <a class="text-blue-700" href="{{ route('hr.attendance.index', request()->only('bio_id', 'employee_id', 'date', 'page')) }}">Refresh status</a>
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
            <form class="flex flex-wrap items-end gap-3 p-5 text-xs font-semibold text-slate-700" method="GET" action="{{ route('hr.attendance.index') }}">
                <label>bio_ID<input name="bio_id" maxlength="24" placeholder="200053" class="mt-1 block w-full rounded-xl border-slate-200 text-sm" value="{{ request('bio_id') }}"></label>
                <label>Employee ID<input name="employee_id" maxlength="40" placeholder="MMC - 053" class="mt-1 block w-full rounded-xl border-slate-200 text-sm" value="{{ request('employee_id') }}"></label>
                <label>Punch date<input name="date" type="date" class="mt-1 block w-full rounded-xl border-slate-200 text-sm" value="{{ request('date') }}"></label>
                <button class="rounded-xl bg-slate-100 px-4 py-3">Filter</button>
                <a class="py-3 text-blue-700" href="{{ route('hr.attendance.index') }}">Reset</a>
            </form>
            @if ($punches->isEmpty() && request()->hasAny(['bio_id', 'employee_id', 'date', 'page']))
                <a href="{{ route('hr.attendance.index') }}" class="block px-5 pb-3 text-sm font-semibold text-blue-700">Show all punches</a>
            @endif
            @include('hr.attendance-table')
            <div class="p-5">{{ $punches->links() }}</div>
        </section>
    </div>
</x-project_app-layout>
