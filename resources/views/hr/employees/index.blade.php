<x-project_app-layout>
    <div class="mx-auto max-w-6xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <a href="{{ route('hr.index') }}" class="text-xs font-bold text-blue-700">← HR workspace</a>
                <h1 class="mt-4 text-2xl font-extrabold tracking-tight text-slate-900">Employee records</h1>
                <p class="mt-1 text-sm text-slate-500">Manage profiles and attendance links for MI, MMC and MPC.</p>
            </div>
            <a href="{{ route('hr.employees.create') }}" class="inline-flex items-center gap-2 rounded-xl bg-blue-700 px-5 py-2.5 text-sm font-bold text-white hover:bg-blue-800">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                Add employee
            </a>
        </div>
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <form action="{{ route('hr.employees.index') }}" method="GET" class="flex flex-wrap items-end gap-3 p-5 text-xs font-semibold text-slate-700">
                <label class="w-full sm:flex-1">Search directory
                    <input type="search" name="q" value="{{ request('q') }}" maxlength="150" placeholder="Name, employee ID, bio_ID or role" class="mt-1 block w-full rounded-xl border-slate-200 text-sm">
                </label>
                <label>Company
                    <select name="company" class="mt-1 block rounded-xl border-slate-200 text-sm">
                        <option value="">All companies</option>
                        @foreach ($companies as $company)
                            <option @selected(request('company') === $company)>{{ $company }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Status
                    <select name="status" class="mt-1 block rounded-xl border-slate-200 text-sm">
                        <option value="">All statuses</option>
                        <option value="active" @selected(request('status') === 'active')>Active</option>
                        <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
                    </select>
                </label>
                <button class="rounded-xl bg-slate-100 px-4 py-3 hover:bg-slate-200">Filter</button>
                <a class="py-3 text-blue-700" href="{{ route('hr.employees.index') }}">Reset</a>
            </form>
            @if ($employees->isNotEmpty())
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-slate-700">
                        <caption class="px-5 pb-3 text-left text-xs text-slate-500">{{ number_format($employees->total()) }} {{ Str::plural('employee', $employees->total()) }}</caption>
                        <thead class="bg-slate-50 text-xs text-slate-500">
                            <tr>
                                @foreach (['Employee', 'Employee ID', 'bio_ID', 'Department', 'Status', 'Profile'] as $heading)
                                    <th scope="col" class="whitespace-nowrap px-5 py-3">{{ $heading }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($employees as $employee)
                                <tr class="hover:bg-slate-50">
                                    <td class="px-5 py-4">
                                        <a class="font-bold text-slate-900 hover:text-blue-700" href="{{ route('hr.employees.show', $employee) }}">{{ $employee->full_name }}</a>
                                        <p class="text-xs text-slate-500">{{ implode(', ', $employee->positions()) }}</p>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3">{{ $employee->employeeId() }}</td>
                                    <td class="px-5 py-3">{{ $employee->bio_id ?? 'Not linked' }}</td>
                                    <td class="px-5 py-3">{{ $employee->department ?? '—' }}</td>
                                    <td class="px-5 py-3"><span class="rounded-full px-3 py-1 text-xs font-semibold {{ $employee->status === 'active' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">{{ ucfirst($employee->status) }}</span></td>
                                    <td class="px-5 py-3"><a href="{{ route('hr.employees.show', $employee) }}" class="font-semibold text-blue-700">View</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="p-5">{{ $employees->links() }}</div>
            @else
                <div class="border-t border-slate-100 px-5 py-12 text-center">
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-xl bg-blue-50 text-blue-700">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="10" r="2"/><path d="M5.5 17a3.5 3.5 0 0 1 7 0M15 9h3m-3 4h3"/></svg>
                    </div>
                    @if (request()->anyFilled(['q', 'company', 'status', 'page']))
                        <h2 class="mt-4 font-bold text-slate-900">No matching employees</h2>
                        <a class="mt-2 inline-block text-sm font-semibold text-blue-700" href="{{ route('hr.employees.index') }}">Clear filters</a>
                    @else
                        <h2 class="mt-4 font-bold text-slate-900">Add your first employee</h2>
                        <p class="mx-auto mt-2 max-w-md text-sm text-slate-500">Start with a name, company and employee number. You can link a biometric ID now or later.</p>
                        <a class="mt-4 inline-block text-sm font-semibold text-blue-700" href="{{ route('hr.attendance.index') }}">Choose a bio_ID from attendance →</a>
                    @endif
                </div>
            @endif
        </section>
    </div>
</x-project_app-layout>
