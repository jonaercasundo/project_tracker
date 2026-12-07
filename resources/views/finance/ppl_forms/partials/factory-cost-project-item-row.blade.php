@php
    $factoryCostFormId = 'factory-cost-project-item-'.$projectItem->getKey();
    $factoryCostCatalogItem = $projectItem->catalogItem;
    $isOldFactoryCostRow = (string) old('project_item_id') === (string) $projectItem->getKey();
    $recordedLines = $existingFactoryCostLines->get($projectItem->getKey(), collect());
@endphp
<tr class="align-top hover:bg-slate-50/70">
    <td class="min-w-64 px-3 py-3">
        <form id="{{ $factoryCostFormId }}" method="POST" action="{{ route('finance.ppl.factory_cost_entry.store') }}">
            @csrf
            @foreach (['project_id', 'project_information_id', 'bidding_lot_id', 'legacy_lot_id', 'track_id'] as $sourceKey)
                @if ($sourceIds[$sourceKey] !== null)<input type="hidden" name="{{ $sourceKey }}" value="{{ $sourceIds[$sourceKey] }}">@endif
            @endforeach
            <input type="hidden" name="project_item_id" value="{{ $projectItem->getKey() }}">
        </form>
        <span class="block text-[10px] font-semibold uppercase tracking-wide text-slate-500">{{ $stageLabel }}</span>
        <span class="mt-1 block font-semibold text-slate-900">{{ $projectItem->item_no ? 'Item '.$projectItem->item_no : 'Project item '.$projectItem->getKey() }} · {{ $projectItem->item_description ?: $factoryCostCatalogItem?->item_name ?: 'Description unavailable' }}</span>
        <span class="mt-1 block text-[10px] text-slate-500">{{ $factoryCostCatalogItem?->item_id ? 'Inventory SKU '.$factoryCostCatalogItem->item_id.' · ' : '' }}{{ $projectItem->unit ?: $factoryCostCatalogItem?->unit ?: 'Unit not recorded' }}</span>
        @if ($recordedLines->isNotEmpty())
            <div class="mt-2 space-y-1 rounded-md bg-slate-50 p-2">
                <span class="block text-[10px] font-bold text-slate-700">{{ $recordedLines->count() }} saved purchase(s)</span>
                @foreach ($recordedLines as $recordedLine)
                    @php($amountInPhp = app(\App\Services\PplFactoryCostService::class)->amountInPhp($recordedLine))
                    <span class="block text-[10px] text-slate-600">{{ $recordedLine->cost_type === 'quote' ? 'Quote' : 'Actual' }} · {{ $recordedLine->quantity ?? '—' }} × {{ $recordedLine->unit_cost ?? '—' }} {{ $recordedLine->currency }} · {{ $amountInPhp === null ? 'Incomplete' : '₱'.number_format((float) $amountInPhp, 2) }}</span>
                @endforeach
            </div>
        @endif
    </td>
    <td class="px-3 py-3 tabular-nums text-slate-600">{{ $projectItem->quantity ?? '—' }} {{ $projectItem->unit ?: $factoryCostCatalogItem?->unit }}</td>
    <td class="px-3 py-3"><input form="{{ $factoryCostFormId }}" name="supplier_name" required maxlength="255" value="{{ $isOldFactoryCostRow ? old('supplier_name') : '' }}" class="w-40 rounded-md border border-slate-300 px-2 py-2 text-xs" aria-label="Supplier or factory"></td>
    <td class="px-3 py-3"><select form="{{ $factoryCostFormId }}" name="cost_type" required class="w-32 rounded-md border border-slate-300 px-2 py-2 text-xs" aria-label="Cost type"><option value="quote" @selected(($isOldFactoryCostRow ? old('cost_type') : 'quote') === 'quote')>Quote</option><option value="actual" @selected($isOldFactoryCostRow && old('cost_type') === 'actual')>Invoice actual</option></select></td>
    <td class="px-3 py-3"><input form="{{ $factoryCostFormId }}" name="quantity" type="number" min="0.001" step="0.001" value="{{ $isOldFactoryCostRow ? old('quantity') : $projectItem->quantity }}" class="w-28 rounded-md border border-slate-300 px-2 py-2 text-xs" aria-label="Quantity allocated"></td>
    <td class="px-3 py-3"><input form="{{ $factoryCostFormId }}" name="unit_cost" type="number" min="0" step="0.0001" value="{{ $isOldFactoryCostRow ? old('unit_cost') : '' }}" class="w-28 rounded-md border border-slate-300 px-2 py-2 text-xs" aria-label="Unit cost"></td>
    <td class="px-3 py-3"><input form="{{ $factoryCostFormId }}" name="currency" required minlength="3" maxlength="3" pattern="[A-Z]{3}" value="{{ $isOldFactoryCostRow ? old('currency', 'PHP') : 'PHP' }}" class="w-20 rounded-md border border-slate-300 px-2 py-2 text-xs uppercase" aria-label="Currency"></td>
    <td class="px-3 py-3"><input form="{{ $factoryCostFormId }}" name="exchange_rate_php" type="number" min="0.000001" step="0.000001" value="{{ $isOldFactoryCostRow ? old('exchange_rate_php') : '' }}" placeholder="PHP = 1" class="w-28 rounded-md border border-slate-300 px-2 py-2 text-xs" aria-label="Exchange rate to PHP"></td>
    <td class="px-3 py-3"><input form="{{ $factoryCostFormId }}" name="source_reference" maxlength="255" value="{{ $isOldFactoryCostRow ? old('source_reference') : '' }}" placeholder="Invoice / quote" class="w-36 rounded-md border border-slate-300 px-2 py-2 text-xs" aria-label="Cost source reference"></td>
    <td class="px-3 py-3"><input form="{{ $factoryCostFormId }}" name="source_allocation_key" maxlength="160" value="{{ $isOldFactoryCostRow ? old('source_allocation_key') : '' }}" placeholder="PO allocation ID" class="w-36 rounded-md border border-slate-300 px-2 py-2 text-xs" aria-label="Source allocation key"></td>
    <td class="px-3 py-3"><button type="submit" form="{{ $factoryCostFormId }}" class="whitespace-nowrap rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-800">Save cost</button></td>
</tr>
