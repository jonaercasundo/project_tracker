@php
    $lotData = is_array($lot) ? $lot : $lot->toArray();
    $legacyItems = is_array($lotData['legacy_items'] ?? null) ? $lotData['legacy_items'] : [];
    $schoolRows = is_array($lotData['school_rows'] ?? null) ? $lotData['school_rows'] : [];
    $linkedSchoolRows = $savedLotSnapshots[(string) ($lotData['id'] ?? '')]['linked_school_rows'] ?? [];
@endphp
<div data-bidding-lot data-entry-index="{{ $index }}" data-name-prefix="{{ $namePrefix }}" data-school-scan-endpoint="{{ route($biddingRoutePrefix.'.schools.workspace') }}" data-school-search-endpoint="{{ route($biddingRoutePrefix.'.schools.search') }}" data-project-id="{{ $project->id ?? '' }}" class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 bg-slate-50 px-5 py-3">
        <div class="flex min-w-0 flex-wrap items-center gap-3"><label for="{{ $uid }}-number" class="shrink-0 text-xs font-semibold text-slate-600">Lot number</label><input id="{{ $uid }}-number" name="{{ $namePrefix }}[lot_no]" value="{{ $fieldValue($dotPrefix.'.lot_no', $lotData['lot_no'] ?? '') }}" required maxlength="50" inputmode="numeric" pattern="[0-9]+" data-lot-number class="w-40 rounded-lg border-slate-200 bg-white py-1.5 text-sm focus:border-blue-500 focus:ring-blue-500"><label data-status-section="Awarded" @if($currentStatus !== 'Awarded') hidden @endif class="flex items-center gap-2 text-xs font-semibold text-blue-700"><input type="checkbox" data-disabled-when-hidden @disabled($currentStatus !== 'Awarded') name="{{ $namePrefix }}[is_awarded]" value="1" @checked(filter_var(old($dotPrefix.'.is_awarded', $lotData['is_awarded'] ?? false), FILTER_VALIDATE_BOOLEAN)) class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">Award this lot</label></div>
        <button type="button" data-bidding-action="remove-lot" class="rounded-lg px-3 py-2 text-xs font-semibold text-red-600 hover:bg-red-50">Remove lot</button>
    </div>
    <div class="space-y-5 p-5">
        @if(!empty($lotData['id']) && is_scalar($lotData['id']))<input type="hidden" name="{{ $namePrefix }}[id]" value="{{ $lotData['id'] }}">@endif
        <input type="hidden" name="{{ $namePrefix }}[legacy_items_present]" value="1">
        <x-input-error :messages="$errors->get($dotPrefix.'.lot_no')" class="text-xs" />
        <textarea name="{{ $namePrefix }}[school_ids]" data-school-ids rows="1" maxlength="100000" class="hidden" aria-hidden="true">{{ $fieldValue($dotPrefix.'.school_ids', $lotData['school_ids'] ?? '') }}</textarea>
        <section data-school-table data-school-edit-url-template="{{ route('schools.edit', ['school' => '__SCHOOL_ID__']) }}" @if($linkedSchoolRows) data-linked-schools="{{ json_encode($linkedSchoolRows, JSON_INVALID_UTF8_SUBSTITUTE) }}" @endif class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" data-school-action="bulk-open" class="rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white hover:bg-blue-700">Manual bulk School IDs</button>
                    <button type="button" data-school-action="upload-open" class="rounded-lg border border-blue-200 px-3 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-50">Upload school list</button>
                    <input type="file" data-school-list-file accept=".pdf,application/pdf" hidden>
                    <button type="button" data-bidding-action="scan-school-list" hidden class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700">Read PDF</button>
                    <span data-school-file-name class="text-xs text-slate-500"></span>
                </div>
                <label class="w-full sm:w-72"><span class="sr-only">Search by School ID or school name</span><input type="search" data-school-search placeholder="Search School ID or name" class="w-full rounded-lg border-slate-200 py-2 text-sm focus:border-blue-500 focus:ring-blue-500"></label>
            </div>
            <p data-school-scan-message role="status" aria-live="polite" class="text-xs text-slate-600"></p>
            <div data-school-bulk-panel hidden class="space-y-3 rounded-lg border border-blue-100 bg-blue-50/40 p-4">
                <label class="block text-xs font-semibold text-slate-700">School IDs <span class="font-normal text-slate-500">Enter up to 500 IDs, separated by spaces, commas, or new lines.</span>
                    <textarea data-school-bulk-input rows="4" maxlength="100000" class="mt-2 w-full rounded-lg border-slate-200 text-sm font-normal focus:border-blue-500 focus:ring-blue-500" placeholder="123456&#10;234567"></textarea>
                </label>
                <div class="flex justify-end gap-2"><button type="button" data-school-action="bulk-cancel" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600">Cancel</button><button type="button" data-school-action="bulk-save" class="rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white">Add School IDs</button></div>
            </div>
            <div data-school-edit-panel hidden class="flex flex-wrap items-end gap-3 rounded-lg border border-slate-200 bg-slate-50 p-4">
                <label class="min-w-56 flex-1 text-xs font-semibold text-slate-700">School ID<input type="text" data-school-edit-id maxlength="255" class="mt-1 w-full rounded-lg border-slate-200 text-sm font-normal"></label>
                <button type="button" data-school-action="edit-cancel" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600">Cancel</button><button type="button" data-school-action="edit-save" aria-label="Search School Master and update this ID" class="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white">Search</button>
            </div>
            <div class="overflow-x-auto rounded-lg border border-slate-200">
                <table class="w-full min-w-[520px] divide-y divide-slate-100 text-left text-sm">
                    <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500"><tr><th scope="col" class="px-4 py-3">School ID</th><th scope="col" class="px-4 py-3">School name</th><th scope="col" class="px-4 py-3 text-right">Action</th></tr></thead>
                    <tbody data-school-table-body class="divide-y divide-slate-100 bg-white">
                        @foreach($schoolRows as $schoolRow)
                            <tr data-school-row data-school-id="{{ $schoolRow['school_id'] ?? '' }}" data-school-name="{{ $schoolRow['school_name'] ?? '' }}"><td data-school-id-cell class="px-4 py-3 font-medium text-slate-800">{{ $schoolRow['school_id'] ?? '' }}</td><td data-school-name-cell class="px-4 py-3 text-slate-600">{{ $schoolRow['school_name'] ?: 'Name not found in School Master' }}</td><td class="px-4 py-3 text-right"><button type="button" data-school-action="edit-row" class="rounded-md px-2 py-1 text-xs font-semibold text-blue-700 hover:bg-blue-50">Edit</button><button type="button" data-school-action="remove-row" class="rounded-md px-2 py-1 text-xs font-semibold text-red-600 hover:bg-red-50">Remove</button></td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p data-school-empty @if($schoolRows) hidden @endif class="rounded-lg border border-dashed border-slate-200 p-6 text-center text-sm text-slate-500">No schools added to this lot yet.</p>
            <div data-school-pagination @if(count($schoolRows) <= 5) hidden @endif class="flex items-center justify-between gap-3 text-xs text-slate-500"><span data-school-page-status></span><div class="flex gap-2"><button type="button" data-school-action="page-prev" class="rounded-lg border border-slate-200 px-3 py-1.5 disabled:opacity-40">Previous</button><button type="button" data-school-action="page-next" class="rounded-lg border border-slate-200 px-3 py-1.5 disabled:opacity-40">Next</button></div></div>
            <x-input-error :messages="$errors->get($dotPrefix.'.school_ids')" class="text-xs" />
        </section>
        @if(count($legacyItems))
            <section class="space-y-3 rounded-lg border border-amber-200 bg-amber-50 p-4"><div><h3 class="text-xs font-semibold text-amber-900">Existing lot items</h3><p class="mt-1 text-xs text-amber-800">These saved items have no address or key stage. Their existing values remain here until you change them. Add a unit cost before changing a quantity when its price is missing.</p></div>
                @include('operation.bidding.partials._item_table', ['items' => $legacyItems, 'legacy' => true, 'itemsPrefix' => $namePrefix.'[legacy_items]', 'itemsDot' => $dotPrefix.'.legacy_items', 'itemsUid' => $uid.'-legacy'])
            </section>
        @endif
    </div>
</div>
