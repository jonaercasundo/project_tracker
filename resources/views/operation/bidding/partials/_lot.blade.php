@php
    $lotData = is_array($lot) ? $lot : $lot->toArray();
    $legacyItems = is_array($lotData['legacy_items'] ?? null) ? $lotData['legacy_items'] : [];
@endphp
<div data-bidding-lot data-entry-index="{{ $index }}" data-name-prefix="{{ $namePrefix }}" data-school-scan-endpoint="{{ route($biddingRoutePrefix.'.schools.workspace') }}" data-project-id="{{ $project->id ?? '' }}" class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 bg-slate-50 px-5 py-3">
        <div class="flex min-w-0 flex-wrap items-center gap-3"><label for="{{ $uid }}-number" class="shrink-0 text-xs font-semibold text-slate-600">Lot number</label><input id="{{ $uid }}-number" name="{{ $namePrefix }}[lot_no]" value="{{ $fieldValue($dotPrefix.'.lot_no', $lotData['lot_no'] ?? '') }}" required maxlength="50" inputmode="numeric" pattern="[0-9]+" data-lot-number class="w-40 rounded-lg border-slate-200 bg-white py-1.5 text-sm focus:border-blue-500 focus:ring-blue-500"><label data-status-section="Awarded" @if($currentStatus !== 'Awarded') hidden @endif class="flex items-center gap-2 text-xs font-semibold text-blue-700"><input type="checkbox" data-disabled-when-hidden @disabled($currentStatus !== 'Awarded') name="{{ $namePrefix }}[is_awarded]" value="1" @checked(filter_var(old($dotPrefix.'.is_awarded', $lotData['is_awarded'] ?? false), FILTER_VALIDATE_BOOLEAN)) class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">Award this lot</label></div>
        <button type="button" data-bidding-action="remove-lot" class="rounded-lg px-3 py-2 text-xs font-semibold text-red-600 hover:bg-red-50">Remove lot</button>
    </div>
    <div class="space-y-5 p-5">
        @if(!empty($lotData['id']) && is_scalar($lotData['id']))<input type="hidden" name="{{ $namePrefix }}[id]" value="{{ $lotData['id'] }}">@endif
        <input type="hidden" name="{{ $namePrefix }}[legacy_items_present]" value="1">
        <x-input-error :messages="$errors->get($dotPrefix.'.lot_no')" class="text-xs" />
        <div class="grid gap-4 md:grid-cols-2">
            <section class="space-y-3 rounded-lg border border-slate-200 p-4">
                <div><h3 class="text-xs font-semibold text-slate-800">Upload school list</h3><p class="mt-1 text-xs text-slate-500">Upload a PDF. OCR reads it first; AI helps when OCR can’t identify School IDs.</p></div>
                <div class="flex flex-wrap items-center gap-2"><input type="file" data-school-list-file accept=".pdf,application/pdf" class="min-w-0 flex-1 text-xs file:mr-3 file:rounded-lg file:border-0 file:bg-blue-50 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-blue-700"><button type="button" data-bidding-action="scan-school-list" class="rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white hover:bg-blue-700">Read PDF</button></div>
                <p data-school-scan-message role="status" aria-live="polite" class="text-xs text-slate-600"></p>
            </section>
            <label class="flex flex-col gap-2 rounded-lg border border-slate-200 p-4 text-xs font-semibold text-slate-800">Manual bulk School IDs
                <span class="font-normal text-slate-500">Paste or type up to 500 School IDs, separated by spaces, commas, or new lines.</span>
                <textarea name="{{ $namePrefix }}[school_ids]" data-school-ids rows="5" maxlength="100000" class="w-full rounded-lg border-slate-200 text-sm font-normal focus:border-blue-500 focus:ring-blue-500" placeholder="123456&#10;234567">{{ $fieldValue($dotPrefix.'.school_ids', $lotData['school_ids'] ?? '') }}</textarea>
                <x-input-error :messages="$errors->get($dotPrefix.'.school_ids')" class="text-xs" />
            </label>
        </div>
        @if(count($legacyItems))
            <section class="space-y-3 rounded-lg border border-amber-200 bg-amber-50 p-4"><div><h3 class="text-xs font-semibold text-amber-900">Existing lot items</h3><p class="mt-1 text-xs text-amber-800">These saved items have no address or key stage. Their existing values remain here until you change them. Add a unit cost before changing a quantity when its price is missing.</p></div>
                @include('operation.bidding.partials._item_table', ['items' => $legacyItems, 'legacy' => true, 'itemsPrefix' => $namePrefix.'[legacy_items]', 'itemsDot' => $dotPrefix.'.legacy_items', 'itemsUid' => $uid.'-legacy'])
            </section>
        @endif
    </div>
</div>
