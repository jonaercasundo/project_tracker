@php
    $workdays = \App\Models\HrEmployee::WORKDAYS;
    $selectedWorkdays = old('scheduled_workdays', $errors->has('scheduled_workdays') ? [] : ($employee->scheduled_workdays ?? ($employee->exists ? [] : array_slice($workdays, 0, 5))));
    $selectedWorkdays = is_array($selectedWorkdays) ? array_values(array_intersect($workdays, array_filter($selectedWorkdays, 'is_string'))) : [];
@endphp
<section class="space-y-4 border-t border-slate-100 p-6"
         x-data="{
             days: @js($selectedWorkdays),
             weekdays: @js(array_slice($workdays, 0, 5)),
             withSaturday: @js(array_slice($workdays, 0, 6)),
             pattern: 'flexible',
             syncPattern() {
                 this.pattern = this.days.length === 5 && this.weekdays.every(day => this.days.includes(day))
                     ? 'weekdays'
                     : (this.days.length === 6 && this.withSaturday.every(day => this.days.includes(day)) ? 'with-saturday' : 'flexible');
             },
             applyPattern() {
                 if (this.pattern === 'weekdays') this.days = [...this.weekdays];
                 if (this.pattern === 'with-saturday') this.days = [...this.withSaturday];
             }
         }"
         x-init="syncPattern()">
    <h2 class="font-bold text-slate-900">Work schedule</h2>
    <div class="grid gap-4 text-sm font-semibold text-slate-700 sm:grid-cols-2">
        @foreach (['scheduled_start_time' => 'Scheduled Start Time', 'scheduled_end_time' => 'Scheduled End Time'] as $name => $label)
            <label>{{ $label }}
                <input type="time" name="{{ $name }}" value="{{ old($name, substr($employee->{$name} ?? '', 0, 5)) }}" class="mt-1 block w-full rounded-xl border-slate-200 text-sm font-normal">
            </label>
        @endforeach
        <label class="sm:col-span-2">Workweek Pattern
            <select x-model="pattern" x-on:change="applyPattern()" class="mt-1 block w-full rounded-xl border-slate-200 text-sm font-normal">
                <option value="weekdays">Weekdays (Monday–Friday)</option>
                <option value="with-saturday">With Saturday (Monday–Saturday)</option>
                <option value="flexible">Flexible</option>
            </select>
        </label>
        <fieldset class="sm:col-span-2" aria-describedby="scheduled-workdays-help">
            <legend>Scheduled Workdays</legend>
            <div class="mt-2 flex flex-wrap gap-4">
                @foreach ($workdays as $day)
                    <label class="flex items-center gap-2 font-normal">
                        <input type="checkbox" name="scheduled_workdays[]" value="{{ $day }}"
                               x-model="days" x-on:change="$nextTick(() => syncPattern())"
                               @checked(in_array($day, $selectedWorkdays, true))
                               @if ($loop->first) :required="days.length === 0" @endif
                               class="rounded border-slate-300 text-blue-700 focus:ring-blue-500">
                        {{ $day }}
                    </label>
                @endforeach
            </div>
            <p id="scheduled-workdays-help" class="mt-2 text-xs font-normal text-slate-500">Select at least one workday. Changing days updates the workweek pattern.</p>
        </fieldset>
    </div>
</section>
