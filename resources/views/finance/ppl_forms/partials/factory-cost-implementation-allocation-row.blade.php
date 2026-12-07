@php
    $allocationKey = $item->package_id.':'.$item->item_id;
    $formId = 'implementation-factory-cost-'.$item->package_id.'-'.$item->item_id;
    $isOldRow = (string) old('implementation_package_id') === (string) $item->package_id
        && (string) old('implementation_item_id') === (string) $item->item_id;
    $recordedLines = $implementationAllocationLines->get($allocationKey, collect());
@endphp
<tr class="align-top hover:bg-slate-50/70">
    <td class="min-w-64 px-3 py-3">
        <form id="{{ $formId }}" method="POST" action="{{ route('finance.ppl.factory_cost_entry.store') }}">
            @csrf
            @foreach (['project_id', 'project_information_id', 'bidding_lot_id', 'legacy_lot_id', 'track_id'] as $sourceKey)
                @if ($sourceIds[$sourceKey] !== null)<input type="hidden" name="{{ $sourceKey }}" value="{{ $sourceIds[$sourceKey] }}">@endif
            @endforeach
            <input type="hidden" name="implementation_item_id" value="{{ $item->item_id }}">
            <input type="hidden" name="implementation_package_id" value="{{ $item->package_id }}">
        </form>
        <span class="font-semibold text-slate-900">{{ $item->item_name ?: 'Item '.$item->item_id }}</span>
        <span class="mt-1 block text-[10px] text-slate-500">Item ID {{ $item->item_id }} · Package {{ $item->package_num ?? '—' }}</span>
        @if ($recordedLines->isNotEmpty())
            <div class="mt-2 space-y-1 rounded-md bg-slate-50 p-2">
                @foreach ($recordedLines as $recordedLine)
                    @php($amountInPhp = app(\App\Services\PplFactoryCostService::class)->amountInPhp($recordedLine))
                    <span class="block text-[10px] text-slate-600">{{ $recordedLine->supplier_name }} · {{ $recordedLine->cost_type === 'quote' ? 'Quote' : 'Actual' }} · {{ $amountInPhp === null ? 'Incomplete' : 'PHP '.number_format((float) $amountInPhp, 2) }}</span>
                @endforeach
            </div>
        @endif
    </td>
    <td class="px-3 py-3 tabular-nums text-slate-600">{{ $item->qty ?? '—' }} {{ $item->unit }}</td>
    <td class="px-3 py-3"><input form="{{ $formId }}" name="supplier_name" required maxlength="255" value="{{ $isOldRow ? old('supplier_name') : '' }}" class="w-40 rounded-md border border-slate-300 px-2 py-2 text-xs" aria-label="Factory or supplier"></td>
    <td class="px-3 py-3"><input form="{{ $formId }}" name="quantity" type="number" min="0.001" step="0.001" value="{{ $isOldRow ? old('quantity') : '' }}" class="w-28 rounded-md border border-slate-300 px-2 py-2 text-xs" aria-label="Quantity allocated"></td>
    <td class="px-3 py-3"><input form="{{ $formId }}" name="unit_cost" type="number" min="0" step="0.0001" value="{{ $isOldRow ? old('unit_cost') : '' }}" class="w-28 rounded-md border border-slate-300 px-2 py-2 text-xs" aria-label="Supplier unit price"></td>
    <td class="px-3 py-3"><select form="{{ $formId }}" name="cost_type" required class="w-32 rounded-md border border-slate-300 px-2 py-2 text-xs" aria-label="Cost type"><option value="quote" @selected(($isOldRow ? old('cost_type') : 'quote') === 'quote')>Quote</option><option value="actual" @selected($isOldRow && old('cost_type') === 'actual')>Invoice actual</option></select></td>
    <td class="px-3 py-3"><input form="{{ $formId }}" name="currency" required minlength="3" maxlength="3" pattern="[A-Z]{3}" value="{{ $isOldRow ? old('currency', 'PHP') : 'PHP' }}" class="w-20 rounded-md border border-slate-300 px-2 py-2 text-xs uppercase" aria-label="Currency"></td>
    <td class="px-3 py-3"><input form="{{ $formId }}" name="exchange_rate_php" type="number" min="0.000001" step="0.000001" value="{{ $isOldRow ? old('exchange_rate_php') : '' }}" placeholder="PHP = 1" class="w-28 rounded-md border border-slate-300 px-2 py-2 text-xs" aria-label="Exchange rate to PHP"></td>
    <td class="px-3 py-3"><input form="{{ $formId }}" name="source_reference" maxlength="255" value="{{ $isOldRow ? old('source_reference') : '' }}" placeholder="Invoice / quote" class="w-36 rounded-md border border-slate-300 px-2 py-2 text-xs" aria-label="Cost source reference"></td>
    <td class="px-3 py-3"><input form="{{ $formId }}" name="source_allocation_key" maxlength="160" value="{{ $isOldRow ? old('source_allocation_key') : '' }}" placeholder="PO allocation ID" class="w-36 rounded-md border border-slate-300 px-2 py-2 text-xs" aria-label="Source allocation key"></td>
    <td class="px-3 py-3"><button type="submit" form="{{ $formId }}" class="whitespace-nowrap rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-800">Save cost</button></td>
</tr>
