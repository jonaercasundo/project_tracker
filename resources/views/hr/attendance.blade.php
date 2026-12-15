<x-project_app-layout>
    <div class="mx-auto max-w-5xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <a href="{{ route('hr.index') }}" class="text-xs font-bold text-blue-700">← HR workspace</a>
                <h1 class="mt-4 text-2xl font-extrabold text-slate-900">Time and attendance</h1>
                <p class="mt-1 text-sm text-slate-500">ZKTeco G1 · Automatic sync at midnight, Manila time (UTC+8)</p>
            </div>
            @php($busy = in_array($latest?->status, ['pending', 'running'], true))
            <form method="POST" action="{{ route('hr.attendance.sync') }}">
                @csrf
                <button @disabled($busy || ! $configured) class="rounded-xl bg-blue-700 px-5 py-2.5 text-sm font-bold text-white hover:bg-blue-800 disabled:opacity-50">Sync now</button>
            </form>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4 text-sm">
            <div role="status" class="font-semibold text-slate-700">
                @if (! $configured)
                    Save the terminal settings to start syncing.
                @elseif ($busy)
                    {{ $latest->status === 'pending' ? 'Queued for the next minute.' : 'Importing punches from the G1…' }}
                    <a class="text-blue-700" href="{{ route('hr.attendance.index', request()->only('employee_id', 'date', 'page')) }}">Refresh status</a>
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
                <label>Employee ID<input name="employee_id" maxlength="24" class="mt-1 block w-full rounded-xl border-slate-200 text-sm" value="{{ request('employee_id') }}"></label>
                <label>Punch date<input name="date" type="date" class="mt-1 block w-full rounded-xl border-slate-200 text-sm" value="{{ request('date') }}"></label>
                <button class="rounded-xl bg-slate-100 px-4 py-3">Filter</button>
                <a class="py-3 text-blue-700" href="{{ route('hr.attendance.index') }}">Reset</a>
            </form>
            @include('hr.attendance-table')
            <div class="p-5">{{ $punches->links() }}</div>
        </section>
    </div>
</x-project_app-layout>
