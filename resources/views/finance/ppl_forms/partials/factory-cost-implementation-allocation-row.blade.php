@php
    $allocationToken = 'implementation:'.$item->package_id.':'.$item->item_id;
    $recordedLines = $implementationAllocationLines->get($item->package_id.':'.$item->item_id, collect());
    $oldSelections = old('selected_allocations', []);
@endphp
<tr class="align-top hover:bg-slate-50/70">
    <td class="w-14 px-3 py-3">
        <input type="checkbox" name="selected_allocations[]" value="{{ $allocationToken }}" data-allocation-select class="rounded border-slate-300 text-emerald-700 focus:ring-emerald-600" @checked(in_array($allocationToken, $oldSelections, true)) aria-label="Select {{ $item->item_name ?: 'item '.$item->item_id }}">
    </td>
    <td class="min-w-64 px-3 py-3">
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
    <td class="w-56 px-3 py-3">
        <label class="sr-only" for="supplier-price-{{ $item->package_id }}-{{ $item->item_id }}">Supplier price for {{ $item->item_name ?: 'item '.$item->item_id }}</label>
        <input id="supplier-price-{{ $item->package_id }}-{{ $item->item_id }}" name="costs[{{ $allocationToken }}][unit_cost]" type="number" min="0" step="0.0001" value="{{ old('costs.'.$allocationToken.'.unit_cost') }}" placeholder="Enter unit price" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm tabular-nums" aria-label="Supplier unit price">
    </td>
    <td class="px-3 py-3 tabular-nums text-slate-600">{{ $item->qty ?? '—' }} {{ $item->unit }}</td>
</tr>
