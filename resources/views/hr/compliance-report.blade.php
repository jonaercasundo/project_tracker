<x-project_app-layout>
    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8"
         x-data="{ selected: [], selectedType: '', employeeName: '', nteUrl: '', nteFormat: 'pdf', settingsOpen: @js($errors->has('first_cutoff_day') || $errors->has('second_cutoff_day')) }">
        <div>
            <a href="{{ route('hr.index') }}" class="text-xs font-bold text-blue-700">← Human Resources</a>
            <h1 class="mt-4 text-2xl font-extrabold tracking-tight text-slate-900">Compliance report</h1>
            <p class="mt-1 text-sm text-slate-600">Attendance findings by employee. Counts are review prompts based on scheduled days, punches, approved leave, configured holidays, and the selected dates.</p>
        </div>

        <form method="GET" action="{{ route('hr.compliance-report.index') }}"
              x-data="{
                  findingType: @js($filters['finding_type']),
                  cutoffType: @js($filters['cutoff_type']),
                  cutoffMonth: @js($filters['cutoff_month']),
                  cutoffYear: @js($filters['cutoff_year']),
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
                  }
              }" class="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-5 text-sm shadow-sm">
            <label class="font-semibold text-slate-700">Cutoff
                <select name="cutoff_type" x-model="cutoffType" x-on:change="fillDates()" class="mt-1 block rounded-xl border-slate-200 text-sm font-normal">
                    <option value="">Custom dates</option>
                    <option value="first">1st cutoff</option>
                    <option value="second">2nd cutoff</option>
                </select>
            </label>
            <label class="font-semibold text-slate-700">Month
                <select name="cutoff_month" x-model="cutoffMonth" x-on:change="fillDates()" class="mt-1 block rounded-xl border-slate-200 text-sm font-normal">
                    @foreach (range(1, 12) as $month)
                        <option value="{{ $month }}">{{ \Carbon\CarbonImmutable::create(2000, $month, 1)->format('F') }}</option>
                    @endforeach
                </select>
            </label>
            <label class="font-semibold text-slate-700">Year
                <input type="number" name="cutoff_year" x-model="cutoffYear" x-on:change="fillDates()" min="2000" max="2100" class="mt-1 block w-24 rounded-xl border-slate-200 text-sm font-normal">
            </label>
            <label class="font-semibold text-slate-700">Start Date
                <input type="date" name="start_date" x-ref="startDate" x-on:change="cutoffType = ''" value="{{ $filters['start_date'] }}" class="mt-1 block rounded-xl border-slate-200 text-sm font-normal">
            </label>
            <label class="font-semibold text-slate-700">End Date
                <input type="date" name="end_date" x-ref="endDate" x-on:change="cutoffType = ''" value="{{ $filters['end_date'] }}" class="mt-1 block rounded-xl border-slate-200 text-sm font-normal">
            </label>
            <label class="font-semibold text-slate-700">Finding
                <select name="finding_type" x-model="findingType" x-on:change="$refs.frequency.value = ''" class="mt-1 block rounded-xl border-slate-200 text-sm font-normal">
                    <option value="">All findings</option>
                    <option value="tardiness" @selected($filters['finding_type'] === 'tardiness')>Late</option>
                    <option value="absence" @selected($filters['finding_type'] === 'absence')>Absent</option>
                    <option value="undertime" @selected($filters['finding_type'] === 'undertime')>Undertime</option>
                    <option value="possible_awol" @selected($filters['finding_type'] === 'possible_awol')>Possible AWOL</option>
                </select>
            </label>
            <label class="font-semibold text-slate-700">Frequency
                <select name="frequency" x-ref="frequency" x-bind:disabled="!findingType" x-bind:required="!!findingType" class="mt-1 block rounded-xl border-slate-200 text-sm font-normal disabled:bg-slate-100 disabled:text-slate-400">
                    <option value="">Select minimum</option>
                    @for ($count = 1; $count <= 367; $count++)
                        <option value="{{ $count }}" @selected((string) $filters['frequency'] === (string) $count)>{{ $count }} or more</option>
                    @endfor
                </select>
            </label>
            @if ($errors->has('finding_type') || $errors->has('frequency'))
                <p class="w-full text-xs font-semibold text-red-600">Select a finding and frequency to filter the report.</p>
            @endif
            <button class="rounded-xl bg-blue-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-blue-800">Filter report</button>
            <a href="{{ route('hr.compliance-report.index') }}" class="px-2 py-2.5 font-semibold text-slate-600 hover:text-slate-900">Last 30 days</a>
            <button type="button" x-on:click="settingsOpen = !settingsOpen" aria-label="Set cutoff days" x-bind:aria-expanded="settingsOpen.toString()" class="rounded-xl border border-slate-200 p-2.5 text-slate-600 hover:bg-slate-50 hover:text-slate-900">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 3.5 13.5 5l2-.5 1 2 2 .5v2l1.5 1.5-1 2 1 2L18.5 16v2l-2 .5-1 2-2-.5L12 21.5 10.5 20l-2 .5-1-2-2-.5v-2L4 14.5l1-2-1-2L5.5 9V7l2-.5 1-2 2 .5L12 3.5Z"/><circle cx="12" cy="12.5" r="3"/></svg>
            </button>
            @if ($errors->has('cutoff_type') || $errors->has('cutoff_month') || $errors->has('cutoff_year') || $errors->has('start_date') || $errors->has('end_date'))
                <p class="w-full text-xs font-semibold text-red-600">Choose a valid cutoff period and date range that ends before today.</p>
            @endif
        </form>
        <form method="POST" action="{{ route('hr.compliance-report.cutoff-settings.update') }}" x-show="settingsOpen" x-cloak class="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-5 text-sm shadow-sm">
            @csrf
            @method('PUT')
            <div class="w-full"><h2 class="font-bold text-slate-900">Cutoff days</h2><p class="text-xs text-slate-500">The 1st period starts after the previous month's 2nd cutoff. The 2nd period starts after the 1st cutoff.</p></div>
            <label class="font-semibold text-slate-700">1st cutoff ends on
                <input type="number" name="first_cutoff_day" value="{{ old('first_cutoff_day', $cutoffSettings['first_cutoff_day']) }}" min="1" max="27" required class="mt-1 block w-28 rounded-xl border-slate-200 text-sm font-normal">
            </label>
            <label class="font-semibold text-slate-700">2nd cutoff ends on
                <input type="number" name="second_cutoff_day" value="{{ old('second_cutoff_day', $cutoffSettings['second_cutoff_day']) }}" min="2" max="28" required class="mt-1 block w-28 rounded-xl border-slate-200 text-sm font-normal">
            </label>
            <button class="rounded-xl bg-blue-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-blue-800">Save cutoff days</button>
            @if ($errors->has('first_cutoff_day') || $errors->has('second_cutoff_day'))
                <p class="w-full text-xs font-semibold text-red-600">Enter days from 1 to 28, with the 2nd cutoff after the 1st.</p>
            @endif
        </form>
        @if (session('status'))
            <p class="text-sm font-semibold text-green-700">{{ session('status') }}</p>
        @endif

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="font-bold text-slate-900">Employee attendance</h2>
                <p class="text-xs text-slate-500">{{ number_format($employees->total()) }} employees with work schedules · Select an icon for findings or view each day’s status.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm text-slate-700">
                    <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th scope="col" class="whitespace-nowrap px-5 py-3">Employee</th>
                            <th scope="col" class="whitespace-nowrap px-5 py-3">Late</th>
                            <th scope="col" class="whitespace-nowrap px-5 py-3">Absent</th>
                            <th scope="col" class="whitespace-nowrap px-5 py-3">Undertime</th>
                            <th scope="col" class="whitespace-nowrap px-5 py-3">Possible AWOL</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($employees as $employee)
                            <tr>
                                <td class="whitespace-nowrap px-5 py-4 font-semibold text-slate-900">
                                    <a href="{{ route('hr.employees.show', $employee) }}" class="hover:text-blue-700">{{ $employee->full_name }}</a>
                                    <span class="block text-xs font-normal text-slate-500">{{ $employee->employeeId() }}{{ $employee->bio_id ? '' : ' · No biometric ID' }}</span>
                                    <button type="button" class="mt-1 text-xs font-semibold text-blue-700 hover:underline"
                                            x-on:click="selected = @js($findings[$employee->id]['daily_status']); selectedType = 'Daily status'; employeeName = @js($employee->full_name); nteUrl = ''; $refs.findingDialog.showModal()">View daily status</button>
                                </td>
                                @foreach ([
                                    ['tardiness', 'Late', 'bg-amber-50 text-amber-700 ring-amber-200 hover:bg-amber-100'],
                                    ['absence', 'Absent', 'bg-orange-100 text-orange-800 ring-orange-200 hover:bg-orange-200'],
                                    ['undertime', 'Undertime', 'bg-orange-50 text-orange-600 ring-orange-100 hover:bg-orange-100'],
                                    ['possible_awol', 'Possible AWOL review', 'bg-rose-50 text-rose-700 ring-rose-200 hover:bg-rose-100'],
                                ] as [$type, $label, $colors])
                                    <td class="px-5 py-4">
                                        <button type="button" aria-label="{{ $label }}: {{ count($findings[$employee->id][$type]) }} findings for {{ $employee->full_name }}"
                                                x-on:click="selected = @js($findings[$employee->id][$type]); selectedType = @js($label); employeeName = @js($employee->full_name); nteUrl = @js(route('hr.compliance-report.nte', ['employee' => $employee, 'finding_type' => $type, 'start_date' => $filters['start_date'], 'end_date' => $filters['end_date']])); $refs.findingDialog.showModal()"
                                                class="inline-flex min-w-16 items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-sm font-bold ring-1 {{ $colors }}">
                                            @switch($type)
                                                @case('tardiness')
                                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 3 2 20h20L12 3Z"/><path d="M12 9v5m0 3h.01"/></svg>
                                                    @break
                                                @case('absence')
                                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18m-13 4 8 5m0-5-8 5"/></svg>
                                                    @break
                                                @case('undertime')
                                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l-3 3m8 0h4"/></svg>
                                                    @break
                                                @default
                                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 3 20 6v5c0 5-3 8-8 10-5-2-8-5-8-10V6l8-3Z"/><path d="M12 8v5m0 3h.01"/></svg>
                                            @endswitch
                                            {{ count($findings[$employee->id][$type]) }}
                                        </button>
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-5 py-10 text-center text-slate-500">No employees found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($employees->hasPages()) <div class="border-t border-slate-100 p-5">{{ $employees->links() }}</div> @endif
        </section>

        <dialog x-ref="findingDialog" x-on:click="if ($event.target === $el) $el.close()" x-on:close="selected = []"
                class="w-[min(96vw,56rem)] rounded-2xl border border-slate-200 p-0 shadow-2xl backdrop:bg-slate-900/50">
            <div class="flex items-start justify-between gap-4 border-b border-slate-100 px-6 py-5">
                <div><h2 class="text-lg font-extrabold text-slate-900" x-text="employeeName + ' · ' + selectedType"></h2><p class="mt-1 text-xs text-slate-500" x-text="selected.length + (selectedType === 'Daily status' ? ' days in the selected dates' : ' findings in the selected dates')"></p></div>
                <button type="button" x-on:click="$refs.findingDialog.close()" aria-label="Close findings" class="rounded-lg px-2 py-1 text-xl text-slate-500 hover:bg-slate-100">×</button>
            </div>
            <div class="max-h-[65vh] overflow-y-auto px-6 py-5">
                <template x-if="selected.length === 0"><p class="text-sm text-slate-500" x-text="selectedType === 'Daily status' ? 'No days for this employee in the selected dates.' : 'No findings for this employee and category in the selected dates.'"></p></template>
                <div x-show="selected.length > 0" class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="min-w-full text-left text-sm text-slate-700">
                        <thead class="bg-slate-50 text-xs font-bold uppercase tracking-wide text-slate-600">
                            <tr><th class="whitespace-nowrap px-4 py-3">Date</th><th class="whitespace-nowrap px-4 py-3">Time In</th><th class="whitespace-nowrap px-4 py-3">Time Out</th><th class="px-4 py-3" x-text="selectedType === 'Daily status' ? 'Status' : 'Finding'"></th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="finding in selected" :key="finding.date">
                                <tr>
                                    <td class="whitespace-nowrap px-4 py-3 font-semibold" x-text="finding.date"></td>
                                    <td class="whitespace-nowrap px-4 py-3" x-text="finding.time_in || '—'"></td>
                                    <td class="whitespace-nowrap px-4 py-3" x-text="finding.time_out || '—'"></td>
                                    <td class="min-w-64 px-4 py-3">
                                        <span x-show="selectedType === 'Daily status'" class="inline-flex rounded-full px-2 py-0.5 font-semibold ring-1 ring-inset"
                                              x-bind:class="finding.status === 'Absent' ? 'bg-red-50 text-red-700 ring-red-200' : finding.status === 'Holiday' ? 'bg-violet-50 text-violet-700 ring-violet-200' : finding.status === 'Day off' ? 'bg-sky-50 text-sky-700 ring-sky-200' : finding.status === 'Approved leave' ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : 'bg-slate-50 text-slate-700 ring-slate-200'"
                                              x-text="finding.status"></span>
                                        <span x-show="selectedType !== 'Daily status'" class="flex flex-wrap items-center gap-2">
                                            <span x-show="selectedType === 'Late'" class="inline-flex items-center gap-1 rounded-full bg-red-50 px-2 py-0.5 font-semibold text-red-700 ring-1 ring-inset ring-red-200">
                                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 3 2 20h20L12 3Z"/><path d="M12 9v5m0 3h.01"/></svg>
                                                Late
                                            </span>
                                            <span x-show="selectedType !== 'Late'" class="font-semibold" x-text="selectedType"></span>
                                            <span x-show="finding.is_half_day" class="inline-flex items-center gap-1 rounded-full bg-yellow-50 px-2 py-0.5 font-semibold text-yellow-800 ring-1 ring-inset ring-yellow-200">
                                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 3v18M12 3a9 9 0 0 1 0 18Z" fill="currentColor" stroke="none"/></svg>
                                                Half day
                                            </span>
                                        </span>
                                        <span class="block mt-1" x-text="finding.reason"></span>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
            <div x-show="selected.length > 0 && selectedType !== 'Daily status'" class="border-t border-slate-100 px-6 py-4">
                <div class="flex flex-wrap items-center gap-3">
                    <label for="nte-format" class="text-sm font-semibold text-slate-700">Format</label>
                    <select id="nte-format" x-model="nteFormat" class="rounded-xl border-slate-200 text-sm">
                        <option value="pdf">PDF</option>
                        <option value="word">Word (.docx)</option>
                    </select>
                    <a x-bind:href="nteUrl + '&format=' + nteFormat" class="inline-flex rounded-xl bg-blue-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-blue-800">Download draft NTE</a>
                </div>
                <p class="mt-2 text-xs text-slate-500">Draft for HR review. This does not approve or deliver a notice.</p>
            </div>
        </dialog>
    </div>
</x-project_app-layout>
