<x-project_app-layout>
    <div class="mx-auto max-w-3xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <a href="{{ route('hr.employees.index') }}" class="text-xs font-bold text-blue-700">← Employee records</a>
        @if (session('success'))
            <p role="status" class="rounded-xl bg-emerald-50 p-4 text-sm text-emerald-700">{{ session('success') }}</p>
        @endif
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <p class="text-xs font-bold text-blue-700">{{ $employee->employeeId() }} · {{ ucfirst($employee->status) }}</p>
                <h1 class="mt-1 break-words text-2xl font-extrabold tracking-tight text-slate-900">{{ $employee->full_name }}</h1>
            </div>
            <a href="{{ route('hr.employees.edit', $employee) }}" class="rounded-xl bg-blue-700 px-5 py-2.5 text-sm font-bold text-white hover:bg-blue-800">Edit employee</a>
        </div>
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="font-bold text-slate-900">Work and contact</h2>
            <dl class="mt-5 grid gap-5 sm:grid-cols-2">
                @foreach (['Company' => $employee->company, 'Hire date' => $employee->hire_date?->format('M j, Y'), 'Department' => $employee->department, 'Positions' => implode(', ', $employee->positions()) ?: null, 'Work email' => $employee->email, 'Phone' => $employee->phone] as $label => $value)
                    <div class="min-w-0">
                        <dt class="text-xs font-semibold text-slate-500">{{ $label }}</dt>
                        <dd class="mt-1 break-words text-sm text-slate-900">{{ $value ?? '—' }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
        <section class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div>
                <h2 class="font-bold text-slate-900">Time and attendance</h2>
                <p class="mt-1 text-sm text-slate-600">bio_ID · {{ $employee->bio_id ?? 'Not linked' }}</p>
                @if ($employee->bio_id !== null)
                    <p class="mt-1 text-xs text-slate-500">{{ $lastPunch ? 'Last punch · '.$lastPunch.' (Manila)' : 'No matching punches yet.' }}</p>
                @endif
            </div>
            @if ($employee->bio_id !== null)
                <a href="{{ route('hr.attendance.index', ['bio_id' => $employee->bio_id]) }}" class="text-sm font-bold text-blue-700">View attendance →</a>
            @else
                <a href="{{ route('hr.employees.edit', $employee) }}" class="text-sm font-bold text-blue-700">Link bio_ID →</a>
            @endif
        </section>
    </div>
</x-project_app-layout>
