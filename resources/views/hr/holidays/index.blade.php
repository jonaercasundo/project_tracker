<x-project_app-layout>
    <div class="mx-auto max-w-6xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <div>
            <a href="{{ route('hr.index') }}" class="text-xs font-bold text-blue-700">← Human Resources</a>
            <h1 class="mt-4 text-2xl font-extrabold tracking-tight text-slate-900">Holidays config</h1>
            <p class="mt-1 text-sm text-slate-600">Manage dates used by attendance reports and case review. Regular, special non-working, and company holidays are excluded from attendance findings. Special working days remain scheduled workdays.</p>
        </div>

        @if (session('status'))
            <p role="status" class="rounded-xl bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="font-bold text-slate-900">{{ $editingHoliday ? 'Edit holiday' : 'Add holiday' }}</h2>
            <form method="POST" action="{{ $editingHoliday ? route('hr.holidays.update', $editingHoliday) : route('hr.holidays.store') }}" class="mt-4 flex flex-wrap items-end gap-3 text-sm">
                @csrf
                @if ($editingHoliday) @method('PUT') @endif
                <label class="font-semibold text-slate-700">Date
                    <input type="date" name="holiday_on" required value="{{ old('holiday_on', $editingHoliday?->holiday_on) }}" class="mt-1 block rounded-xl border-slate-200 text-sm font-normal">
                </label>
                <label class="min-w-48 flex-1 font-semibold text-slate-700">Name
                    <input type="text" name="name" required maxlength="255" value="{{ old('name', $editingHoliday?->name) }}" placeholder="Holiday name" class="mt-1 block w-full rounded-xl border-slate-200 text-sm font-normal">
                </label>
                <label class="font-semibold text-slate-700">Type
                    <select name="type" required class="mt-1 block rounded-xl border-slate-200 text-sm font-normal">
                        @foreach ($types as $value => $label)
                            <option value="{{ $value }}" @selected(old('type', $editingHoliday?->type ?? 'company') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="min-w-48 flex-1 font-semibold text-slate-700">Source or note (optional)
                    <input type="text" name="source_reference" maxlength="255" value="{{ old('source_reference', $editingHoliday?->source_reference) }}" placeholder="Proclamation or company memo" class="mt-1 block w-full rounded-xl border-slate-200 text-sm font-normal">
                </label>
                <button class="rounded-xl bg-blue-700 px-4 py-2.5 font-bold text-white hover:bg-blue-800">{{ $editingHoliday ? 'Save changes' : 'Add holiday' }}</button>
                @if ($editingHoliday)
                    <a href="{{ route('hr.holidays.index', ['year' => $year]) }}" class="px-2 py-2.5 font-semibold text-slate-600 hover:text-slate-900">Cancel</a>
                @endif
            </form>
        </section>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-end justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div>
                    <h2 class="font-bold text-slate-900">Holiday dates</h2>
                    <p class="mt-1 text-xs text-slate-500">National dates for 2026 and 2027 are seeded from the Philippine proclamations. Add local or company dates as needed. The 2027 Eid dates will be proclaimed separately.</p>
                </div>
                <div class="flex flex-wrap items-end gap-3">
                    <form method="POST" action="{{ route('hr.holidays.seed') }}">
                        @csrf
                        <button class="rounded-xl border border-blue-200 px-3 py-2.5 text-sm font-bold text-blue-700 hover:bg-blue-50">Load Philippine holidays</button>
                    </form>
                    <form method="GET" action="{{ route('hr.holidays.index') }}" class="flex items-end gap-2 text-sm">
                        <label class="font-semibold text-slate-700">Year
                            <input type="number" name="year" min="2000" max="2100" value="{{ $year }}" class="mt-1 block w-24 rounded-xl border-slate-200 text-sm font-normal">
                        </label>
                        <button class="rounded-xl border border-slate-200 px-3 py-2.5 font-bold text-slate-700 hover:bg-slate-50">Show</button>
                    </form>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm text-slate-700">
                    <thead class="bg-slate-50 text-xs font-bold uppercase tracking-wide text-slate-500">
                        <tr><th class="whitespace-nowrap px-5 py-3">Date</th><th class="px-5 py-3">Holiday</th><th class="px-5 py-3">Type</th><th class="px-5 py-3">Source</th><th class="px-5 py-3 text-right">Actions</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($holidays as $holiday)
                            <tr>
                                <td class="whitespace-nowrap px-5 py-3 font-semibold text-slate-900">{{ \Carbon\CarbonImmutable::parse($holiday->holiday_on)->format('M j, Y') }}</td>
                                <td class="px-5 py-3">{{ $holiday->name }}</td>
                                <td class="whitespace-nowrap px-5 py-3"><span class="rounded-full px-2 py-1 text-xs font-semibold {{ $holiday->type === 'special_working' ? 'bg-sky-50 text-sky-700' : 'bg-amber-50 text-amber-800' }}">{{ $types[$holiday->type] }}</span></td>
                                <td class="px-5 py-3 text-xs text-slate-500">{{ $holiday->source_reference ?? '—' }}</td>
                                <td class="px-5 py-3">
                                    <div class="flex items-center justify-end gap-3">
                                        <a href="{{ route('hr.holidays.edit', $holiday) }}" class="font-semibold text-blue-700 hover:underline">Edit</a>
                                        <form method="POST" action="{{ route('hr.holidays.destroy', $holiday) }}" onsubmit="return confirm('Delete this holiday?')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="font-semibold text-red-700 hover:underline">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-5 py-8 text-center text-slate-500">No holidays for {{ $year }}. Add one above.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-project_app-layout>
