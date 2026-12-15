<div class="overflow-x-auto">
    <table class="w-full text-left text-sm text-slate-700">
        <caption class="px-5 pb-3 text-left text-xs text-slate-500">{{ number_format($punches->total()) }} punches · Times shown as recorded on the terminal</caption>
        <thead class="bg-slate-50 text-xs text-slate-500">
            <tr>
                <th scope="col" class="whitespace-nowrap px-5 py-3">bio_ID</th>
                <th scope="col" class="whitespace-nowrap px-5 py-3">Employee ID</th>
                <th scope="col" class="px-5 py-3">Date</th>
                <th scope="col" class="px-5 py-3">Time</th>
                <th scope="col" class="px-5 py-3">Status</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($punches as $punch)
                @php
                    $bioId = (string) $punch->employee_id;
                    $company = preg_match('/^[0-9]{4,}$/D', $bioId) ? ($prefixes[substr($bioId, 0, 3)] ?? null) : null;
                    $recorded = new DateTimeImmutable($punch->punched_at, new DateTimeZone('Asia/Manila'));
                    [$label, $colors] = match ((int) $punch->punch_code) {
                        0 => ['IN', 'bg-emerald-50 text-emerald-700'],
                        1 => ['OUT', 'bg-amber-50 text-amber-700'],
                        4 => ['OT IN', 'bg-emerald-50 text-emerald-700'],
                        5 => ['OT OUT', 'bg-amber-50 text-amber-700'],
                        default => ['Code '.$punch->punch_code, 'bg-slate-100 text-slate-700'],
                    };
                @endphp
                <tr>
                    <td class="px-5 py-3 font-semibold">{{ $bioId }}</td>
                    <td class="whitespace-nowrap px-5 py-3">
                        {{ $company ? $company.' - '.substr($bioId, 3) : 'Unmapped' }}
                        @if (isset($employees[$bioId]))
                            <a href="{{ route('hr.employees.show', $employees[$bioId]) }}" class="block text-xs font-semibold text-blue-700">{{ $employees[$bioId]->full_name }}</a>
                        @elseif (ctype_digit($bioId))
                            <a href="{{ route('hr.employees.create', ['bio_id' => $bioId]) }}" class="block text-xs font-semibold text-blue-700">Add employee</a>
                        @endif
                    </td>
                    <td class="whitespace-nowrap px-5 py-3">{{ $recorded->format('M j, Y') }}</td>
                    <td class="whitespace-nowrap px-5 py-3 tabular-nums">{{ $recorded->format('h:i:s A') }}</td>
                    <td class="px-5 py-3">
                        <span class="inline-flex whitespace-nowrap rounded-full px-3 py-1 text-xs font-bold {{ $colors }}">{{ $label }}</span>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="p-6 text-center text-slate-500">No punches found.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
