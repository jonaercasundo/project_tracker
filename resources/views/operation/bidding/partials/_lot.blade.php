@php
    $lotData = is_array($lot) ? $lot : $lot->toArray();
    $legacyItems = is_array($lotData['legacy_items'] ?? null) ? $lotData['legacy_items'] : [];
@endphp
<div data-bidding-lot data-entry-index="{{ $index }}" data-name-prefix="{{ $namePrefix }}" class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 bg-slate-50 px-5 py-3">
        <div class="flex min-w-0 flex-wrap items-center gap-3"><label for="{{ $uid }}-number" class="shrink-0 text-xs font-semibold text-slate-600">Lot number</label><input id="{{ $uid }}-number" name="{{ $namePrefix }}[lot_no]" value="{{ $fieldValue($dotPrefix.'.lot_no', $lotData['lot_no'] ?? '') }}" required maxlength="50" data-lot-number class="w-40 rounded-lg border-slate-200 bg-white py-1.5 text-sm focus:border-blue-500 focus:ring-blue-500"></div>
        <button type="button" data-bidding-action="remove-lot" class="rounded-lg px-3 py-2 text-xs font-semibold text-red-600 hover:bg-red-50">Remove lot</button>
    </div>
    <div class="space-y-5 p-5">
        @if(!empty($lotData['id']) && is_scalar($lotData['id']))<input type="hidden" name="{{ $namePrefix }}[id]" value="{{ $lotData['id'] }}">@endif
        <input type="hidden" name="{{ $namePrefix }}[legacy_items_present]" value="1">
        <x-input-error :messages="$errors->get($dotPrefix.'.lot_no')" class="text-xs" />
        <div class="rounded-lg border border-dashed border-blue-200 bg-blue-50/60 p-4">
            <p class="text-xs font-semibold text-slate-800">Assign schools to this lot</p>
            <p class="mt-1 text-xs leading-5 text-slate-600">Paste School IDs or upload a school-list PDF for OCR and AI review in <a href="#bidding-school-workspace" class="font-semibold text-blue-700 underline">School assignments</a>.</p>
        </div>
        @if(count($legacyItems))
            <section class="space-y-3 rounded-lg border border-amber-200 bg-amber-50 p-4"><div><h3 class="text-xs font-semibold text-amber-900">Existing lot items</h3><p class="mt-1 text-xs text-amber-800">These saved items have no address or key stage. Their existing values remain here until you change them. Add a unit cost before changing a quantity when its price is missing.</p></div>
                @include('operation.bidding.partials._item_table', ['items' => $legacyItems, 'legacy' => true, 'itemsPrefix' => $namePrefix.'[legacy_items]', 'itemsDot' => $dotPrefix.'.legacy_items', 'itemsUid' => $uid.'-legacy'])
            </section>
        @endif
        <div class="flex flex-wrap justify-end gap-3 border-t border-slate-100 pt-4 text-sm"><span class="text-slate-500">Calculated lot total</span><strong class="font-mono tabular-nums text-slate-900">PHP <span data-bidding-lot-total>0.00</span></strong></div>
    </div>
</div>
