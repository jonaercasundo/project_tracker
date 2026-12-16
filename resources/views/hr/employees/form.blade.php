<x-project_app-layout>
    @php($back = $employee->exists ? route('hr.employees.show', $employee) : route('hr.employees.index'))
    <div class="mx-auto max-w-3xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <div>
            <a href="{{ $back }}" class="text-xs font-bold text-blue-700">← {{ $employee->exists ? 'Employee profile' : 'Employee records' }}</a>
            <h1 class="mt-4 text-2xl font-extrabold tracking-tight text-slate-900">{{ $employee->exists ? 'Edit employee' : 'Add employee' }}</h1>
            <p class="mt-1 text-sm text-slate-500">This HR profile does not grant a Tracker login.</p>
        </div>
        <form action="{{ $employee->exists ? route('hr.employees.update', $employee) : route('hr.employees.store') }}" method="POST"
              class="rounded-2xl border border-slate-200 bg-white shadow-sm"
              x-data="{ department: @js(old('department', $employee->department) ?? ''), bio: @js(old('bio_id', $employee->bio_id) ?? ''), prefixes: @js($prefixes) }">
            @csrf
            @if ($employee->exists)
                @method('PUT')
            @endif
            @if ($errors->any())
                <div role="alert" class="bg-rose-50 px-6 py-4 text-sm text-rose-700">
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif
            <section class="space-y-4 p-6">
                <h2 class="font-bold text-slate-900">Employee details</h2>
                <div class="grid gap-4 text-sm font-semibold text-slate-700 sm:grid-cols-2">
                    <label class="sm:col-span-2">Full name
                        <input required name="full_name" maxlength="150" value="{{ old('full_name', $employee->full_name) }}" class="mt-1 block w-full rounded-xl border-slate-200 text-sm font-normal">
                    </label>
                    <label>Company
                        <select required name="company" class="mt-1 block w-full rounded-xl border-slate-200 text-sm font-normal">
                            <option value="">Select company</option>
                            @foreach ($companies as $company)
                                <option @selected(old('company', $employee->company) === $company)>{{ $company }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Employee number
                        <input required name="employee_number" maxlength="24" inputmode="numeric" pattern="[0-9]+" placeholder="053" value="{{ old('employee_number', $employee->employee_number) }}" class="mt-1 block w-full rounded-xl border-slate-200 text-sm font-normal">
                        <span class="mt-1 block text-xs font-normal text-slate-500">Keep leading zeros, as in MMC - 053.</span>
                    </label>
                    <label>bio_ID <span class="text-xs font-normal text-slate-500">(optional)</span>
                        <input name="bio_id" x-model="bio" maxlength="24" inputmode="numeric" pattern="[0-9]+" placeholder="200053" value="{{ old('bio_id', $employee->bio_id) }}" class="mt-1 block w-full rounded-xl border-slate-200 text-sm font-normal">
                        <span class="mt-1 block text-xs font-normal text-slate-500" x-text="bio.length > 3 && prefixes[bio.slice(0,3)] ? 'Attendance ID: ' + prefixes[bio.slice(0,3)] + ' - ' + bio.slice(3) : 'Links punches with this exact terminal ID.'">Links punches with this exact terminal ID.</span>
                    </label>
                    <label>Status
                        <select name="status" required class="mt-1 block w-full rounded-xl border-slate-200 text-sm font-normal">
                            @foreach (['active', 'inactive'] as $status)
                                <option value="{{ $status }}" @selected(old('status', $employee->status) === $status)>{{ ucfirst($status) }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
            </section>
            <section class="space-y-4 border-t border-slate-100 p-6">
                <h2 class="font-bold text-slate-900">Work and contact <span class="text-xs font-normal text-slate-500">(optional)</span></h2>
                <div class="grid gap-4 text-sm font-semibold text-slate-700 sm:grid-cols-2">
                    @include('hr.employees.work-dropdown', ['name' => 'department', 'label' => 'Department', 'options' => $suggestions['department']])
                    @include('hr.employees.positions')
                    @foreach ([
                        ['email', 'Work email', 'email', 255], ['phone', 'Phone', 'tel', 40],
                    ] as [$name, $label, $type, $limit])
                        <label>{{ $label }}
                            <input name="{{ $name }}" type="{{ $type }}" maxlength="{{ $limit }}" value="{{ old($name, $employee->{$name}) }}" class="mt-1 block w-full rounded-xl border-slate-200 text-sm font-normal">
                        </label>
                    @endforeach
                    <label>Hire date
                        <input type="date" name="hire_date" min="1900-01-01" value="{{ old('hire_date', $employee->hire_date?->toDateString()) }}" class="mt-1 block w-full rounded-xl border-slate-200 text-sm font-normal">
                    </label>
                </div>
            </section>
            @include('hr.employees.schedule')
            <div class="flex items-center justify-end gap-4 rounded-b-2xl border-t border-slate-100 bg-slate-50 px-6 py-4">
                <a href="{{ $back }}" class="text-sm font-bold text-slate-600">Cancel</a>
                <button class="rounded-xl bg-blue-700 px-5 py-2.5 text-sm font-bold text-white hover:bg-blue-800">{{ $employee->exists ? 'Save changes' : 'Create employee' }}</button>
            </div>
        </form>
    </div>
</x-project_app-layout>
