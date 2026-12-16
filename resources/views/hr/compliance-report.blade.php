<x-project_app-layout>
    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <div>
            <a href="{{ route('hr.index') }}" class="text-xs font-bold text-blue-700">← Human Resources</a>
            <h1 class="mt-4 text-2xl font-extrabold tracking-tight text-slate-900">Compliance report</h1>
            <p class="mt-1 text-sm text-slate-600">Attendance cases waiting for HR action. Findings are prompts to review the records, not final decisions.</p>
        </div>

        <form method="GET" action="{{ route('hr.compliance-report.index') }}" class="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-5 text-sm shadow-sm">
            <label class="font-semibold text-slate-700">Start Date
                <input type="date" name="start_date" value="{{ $filters['start_date'] ?? '' }}" class="mt-1 block rounded-xl border-slate-200 text-sm font-normal">
            </label>
            <label class="font-semibold text-slate-700">End Date
                <input type="date" name="end_date" value="{{ $filters['end_date'] ?? '' }}" min="{{ $filters['start_date'] ?? '' }}" class="mt-1 block rounded-xl border-slate-200 text-sm font-normal">
            </label>
            <button class="rounded-xl bg-blue-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-blue-800">Filter report</button>
            <a href="{{ route('hr.compliance-report.index') }}" class="px-2 py-2.5 font-semibold text-slate-600 hover:text-slate-900">Clear dates</a>
        </form>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="font-bold text-slate-900">Needs action</h2>
                <p class="text-xs text-slate-500">{{ number_format($cases->total()) }} open cases · Most recently updated first</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm text-slate-700">
                    <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th scope="col" class="whitespace-nowrap px-5 py-3">Employee</th>
                            <th scope="col" class="whitespace-nowrap px-5 py-3">Incident</th>
                            <th scope="col" class="whitespace-nowrap px-5 py-3">Finding</th>
                            <th scope="col" class="min-w-64 px-5 py-3">Why it needs review</th>
                            <th scope="col" class="whitespace-nowrap px-5 py-3">Latest status</th>
                            <th scope="col" class="min-w-44 px-5 py-3">Next HR action</th>
                            <th scope="col" class="whitespace-nowrap px-5 py-3">Updated</th>
                            <th scope="col" class="px-5 py-3"><span class="sr-only">Open case</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($cases as $row)
                            @php($case = $row['case'])
                            <tr>
                                <td class="whitespace-nowrap px-5 py-4 font-semibold text-slate-900">{{ $case->employee->full_name }}<span class="block text-xs font-normal text-slate-500">{{ $case->employee->employeeId() }}</span></td>
                                <td class="whitespace-nowrap px-5 py-4">{{ $case->incident_on->format('M j, Y') }}</td>
                                <td class="whitespace-nowrap px-5 py-4">{{ \App\Models\HrAttendancePolicy::TYPES[$case->policy->rule_type] }}</td>
                                <td class="px-5 py-4 leading-5">{{ $row['reason'] }}</td>
                                <td class="whitespace-nowrap px-5 py-4 font-semibold">{{ str_replace('_', ' ', ucfirst($case->status)) }}</td>
                                <td class="px-5 py-4 leading-5">{{ $row['nextAction'] }}</td>
                                <td class="whitespace-nowrap px-5 py-4 text-xs text-slate-500">{{ $case->updated_at->format('M j, Y g:i A') }}</td>
                                <td class="px-5 py-4"><a href="{{ route('hr.cases.show', $case) }}" class="whitespace-nowrap font-bold text-blue-700 hover:text-blue-900">Review case →</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-5 py-10 text-center text-slate-500">No attendance cases currently need HR action.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($cases->hasPages()) <div class="border-t border-slate-100 p-5">{{ $cases->links() }}</div> @endif
        </section>
    </div>
</x-project_app-layout>
