<x-project_app-layout>
    <div class="mx-auto max-w-6xl space-y-6 px-4 py-6 sm:px-6">
        <a href="{{ route('hr.index') }}" class="text-sm font-semibold text-blue-700">← Human Resources</a>
        <div><h1 class="text-2xl font-extrabold text-slate-900">Attendance policies and cases</h1><p class="text-sm text-slate-600">Findings create drafts for HR review. No notice or consequence is issued automatically.</p></div>
        @if (session('success')) <p role="status" class="rounded-xl bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('success') }}</p> @endif
        @if ($errors->any()) <div role="alert" class="rounded-xl bg-rose-50 p-4 text-sm text-rose-800">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div> @endif
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="font-bold text-slate-900">Rules</h2>
            <p class="mt-1 text-sm text-slate-600">Only enabled rules generate drafts. Approver: any MMC HR user. The grace period applies to tardiness and undertime; a finding occurs only after that many minutes. Occurrences are counted within the review period.</p>
            <div class="mt-4 space-y-4">
                @foreach (\App\Models\HrAttendancePolicy::TYPES as $type => $label)
                    @php($policy = $policies->get($type))
                    <form method="POST" action="{{ route('hr.cases.policies.save') }}" class="grid gap-3 rounded-xl border border-slate-100 p-4 text-sm sm:grid-cols-3 lg:grid-cols-7">
                        @csrf <input type="hidden" name="rule_type" value="{{ $type }}">
                        <div class="font-bold text-slate-900 lg:col-span-7">{{ $label }}</div>
                        <label class="flex items-center gap-2"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked($policy?->enabled) class="rounded border-slate-300"> Enabled</label>
                        <label>Grace Period Time (minutes) <input type="number" name="threshold_minutes" min="0" max="1440" required value="{{ $policy?->threshold_minutes ?? 0 }}" class="mt-1 w-full rounded-lg border-slate-200 text-sm"></label>
                        <label>Occurrences <input type="number" name="threshold_occurrences" min="1" max="90" required value="{{ $policy?->threshold_occurrences ?? 1 }}" class="mt-1 w-full rounded-lg border-slate-200 text-sm"></label>
                        <label>Review days <input type="number" name="review_period_days" min="1" max="90" required value="{{ $policy?->review_period_days ?? 1 }}" class="mt-1 w-full rounded-lg border-slate-200 text-sm"></label>
                        <label>Escalation level <input type="number" name="escalation_level" min="1" max="10" required value="{{ $policy?->escalation_level ?? 1 }}" class="mt-1 w-full rounded-lg border-slate-200 text-sm"></label>
                        <label>Response days <input type="number" name="response_deadline_days" min="1" max="90" required value="{{ $policy?->response_deadline_days ?? 5 }}" class="mt-1 w-full rounded-lg border-slate-200 text-sm"></label>
                        <button class="self-end rounded-lg bg-blue-700 px-3 py-2 font-bold text-white">Save rule</button>
                    </form>
                @endforeach
            </div>
        </section>
        <div class="grid gap-6 lg:grid-cols-2">
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="font-bold text-slate-900">Approved leave</h2>
                <form method="POST" action="{{ route('hr.cases.leaves.save') }}" class="mt-4 space-y-3 text-sm">@csrf
                    <label class="block">Employee <select name="hr_employee_id" required class="mt-1 w-full rounded-lg border-slate-200 text-sm"><option value="">Select employee</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->full_name }} ({{ $employee->company }} - {{ $employee->employee_number }})</option>@endforeach</select></label>
                    <div class="grid gap-3 sm:grid-cols-2"><label>From <input type="date" name="starts_on" required class="mt-1 w-full rounded-lg border-slate-200 text-sm"></label><label>Through <input type="date" name="ends_on" required class="mt-1 w-full rounded-lg border-slate-200 text-sm"></label></div>
                    <label class="block">Approval reference or reason <textarea name="reason" required rows="2" class="mt-1 w-full rounded-lg border-slate-200 text-sm"></textarea></label>
                    <button class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-bold text-white">Record approved leave</button>
                </form>
                <ul class="mt-4 space-y-2 text-sm text-slate-600">@foreach ($leaves as $leave)<li>Employee #{{ $leave->hr_employee_id }} · {{ $leave->starts_on->toDateString() }} to {{ $leave->ends_on->toDateString() }} · {{ $leave->reason }}</li>@endforeach</ul>
            </section>
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="font-bold text-slate-900">Evaluate attendance</h2>
                <p class="mt-1 text-sm text-slate-600">Checks the selected completed day and its policy review period using schedules, approved leave, and saved punches. Drafts require HR review.</p>
                <form method="POST" action="{{ route('hr.cases.evaluate') }}" class="mt-4 flex flex-wrap items-end gap-3 text-sm">@csrf
                    <label>Evaluation date <input type="date" name="through" max="{{ now('Asia/Manila')->subDay()->toDateString() }}" value="{{ now('Asia/Manila')->subDay()->toDateString() }}" required class="mt-1 block rounded-lg border-slate-200 text-sm"></label>
                    <button class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-bold text-white">Create draft cases</button>
                </form>
            </section>
        </div>
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"><h2 class="font-bold text-slate-900">Cases</h2>
            <div class="mt-4 divide-y divide-slate-100">@forelse ($cases as $case)<a href="{{ route('hr.cases.show', $case) }}" class="flex flex-wrap justify-between gap-2 py-3 text-sm hover:text-blue-700"><span>{{ $case->employee->full_name }} · {{ \App\Models\HrAttendancePolicy::TYPES[$case->policy->rule_type] }} · {{ $case->incident_on->toDateString() }}</span><span class="font-semibold">{{ str_replace('_', ' ', ucfirst($case->status)) }}</span></a>@empty<p class="py-4 text-sm text-slate-500">No cases yet.</p>@endforelse</div>
            {{ $cases->links() }}
        </section>
    </div>
</x-project_app-layout>
