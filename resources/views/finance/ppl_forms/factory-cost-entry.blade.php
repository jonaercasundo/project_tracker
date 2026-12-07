<x-finance_app-layout>
    <div class="mx-auto max-w-4xl space-y-5 px-4 py-6 sm:px-6">
        <header class="border-b border-slate-200 pb-5">
            <a href="{{ route('finance.operations.lifecycle.index') }}" class="text-xs font-semibold text-emerald-800 hover:underline">Back to Project &amp; Bidding List</a>
            <h1 class="mt-3 text-xl font-bold text-slate-900">Input Factory Cost</h1>
            <p class="mt-1 text-sm text-slate-600">{{ $context['project']?->project_name ?? $context['bidding']?->project_name ?? 'Selected project' }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $context['project']?->project_code ?? $context['bidding']?->project_code ?? 'Project code unavailable' }} · {{ $context['lot_label'] ?? 'Select a lot below' }} · {{ $context['lot']?->region ?? $context['bidding']?->region ?? 'Region not recorded' }}</p>
        </header>

        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-900">
                <p class="font-semibold">Please correct the Factory Cost entry.</p>
                <ul class="mt-2 list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="POST" action="{{ route('finance.ppl.factory_cost_entry.store') }}" class="space-y-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm" data-factory-cost-entry>
            @csrf
            @foreach (['project_id', 'project_information_id', 'track_id'] as $sourceKey)
                @if ($sourceIds[$sourceKey] !== null)<input type="hidden" name="{{ $sourceKey }}" value="{{ $sourceIds[$sourceKey] }}">@endif
            @endforeach

            @if ($context['bidding_lots']->isNotEmpty())
                <label class="block text-xs font-semibold text-slate-700">Project lot
                    <select name="bidding_lot_id" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Select a lot</option>
                        @foreach ($context['bidding_lots'] as $lot)
                            <option value="{{ $lot->getKey() }}" @selected($sourceIds['bidding_lot_id'] === (int) $lot->getKey())>{{ $lot->lot_no }}</option>
                        @endforeach
                    </select>
                </label>
            @elseif ($context['legacy_lots']->isNotEmpty())
                <label class="block text-xs font-semibold text-slate-700">Project lot
                    <select name="legacy_lot_id" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Select a lot</option>
                        @foreach ($context['legacy_lots'] as $lot)
                            <option value="{{ $lot->getKey() }}" @selected($sourceIds['legacy_lot_id'] === (int) $lot->getKey())>{{ $lot->lot_name }}</option>
                        @endforeach
                    </select>
                </label>
            @else
                @foreach (['bidding_lot_id', 'legacy_lot_id'] as $lotKey)
                    @if ($sourceIds[$lotKey] !== null)<input type="hidden" name="{{ $lotKey }}" value="{{ $sourceIds[$lotKey] }}">@endif
                @endforeach
            @endif

            <section class="space-y-3 border-t border-slate-100 pt-4">
                <h2 class="text-sm font-bold text-slate-900">Inventory item</h2>
                <div class="flex gap-2">
                    <input type="search" data-inventory-search placeholder="Search SKU or item name" class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <button type="button" data-inventory-search-button class="rounded-lg bg-slate-800 px-3 py-2 text-sm font-semibold text-white">Search Inventory</button>
                </div>
                <select name="catalog_item_id" required data-inventory-results class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">{{ $allocatedItems->isEmpty() ? 'No project allocated items loaded; search Inventory above' : 'Select a project allocated item' }}</option>
                    @foreach ($allocatedItems as $item)
                        <option value="{{ $item->getKey() }}" data-description="{{ $item->description ?: $item->item_name }}" data-unit="{{ $item->unit }}" data-sku="{{ $item->item_id }}">{{ $item->item_id }} · {{ $item->item_name }}</option>
                    @endforeach
                </select>
                <p data-item-preview class="text-xs text-slate-600">
                    @if ($allocatedItems->isNotEmpty())
                        {{ $allocatedItems->count() }} project allocated Inventory item(s) loaded. Search above to find other eligible items.
                    @else
                        No project allocated Inventory items were found. Search above for an eligible shared item.
                    @endif
                </p>
            </section>

            <section class="grid gap-3 border-t border-slate-100 pt-4 sm:grid-cols-2">
                <label class="text-xs font-semibold text-slate-700">Supplier / factory<input name="supplier_name" required maxlength="255" value="{{ old('supplier_name') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                <label class="text-xs font-semibold text-slate-700">Cost type<select name="cost_type" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="quote" @selected(old('cost_type', 'quote') === 'quote')>Quote estimate</option><option value="actual" @selected(old('cost_type') === 'actual')>Invoice actual</option></select></label>
                <label class="text-xs font-semibold text-slate-700">Quantity allocated<input name="quantity" type="number" min="0.001" step="0.001" value="{{ old('quantity') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                <label class="text-xs font-semibold text-slate-700">Unit cost<input name="unit_cost" type="number" min="0" step="0.0001" value="{{ old('unit_cost') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                <label class="text-xs font-semibold text-slate-700">Currency<input name="currency" required minlength="3" maxlength="3" pattern="[A-Z]{3}" value="{{ old('currency', 'PHP') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                <label class="text-xs font-semibold text-slate-700">Exchange rate to PHP<input name="exchange_rate_php" type="number" min="0.000001" step="0.000001" value="{{ old('exchange_rate_php') }}" placeholder="PHP is fixed at 1" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                <label class="text-xs font-semibold text-slate-700">Cost source / invoice reference<input name="source_reference" maxlength="255" value="{{ old('source_reference') }}" placeholder="Required for invoice actuals" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                <label class="text-xs font-semibold text-slate-700">Source allocation key<input name="source_allocation_key" maxlength="160" value="{{ old('source_allocation_key') }}" placeholder="Unique PO / invoice allocation ID" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
            </section>

            <p class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">Quote estimates and invoice actuals remain separate. PHP amounts use the saved exchange rate. Inventory balances and delivery records are not changed.</p>
            <button class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Save Factory Cost</button>
        </form>
    </div>

    <script>
        const costEntryForm = document.querySelector('[data-factory-cost-entry]');
        if (costEntryForm) {
            const search = costEntryForm.querySelector('[data-inventory-search]');
            const searchButton = costEntryForm.querySelector('[data-inventory-search-button]');
            const results = costEntryForm.querySelector('[data-inventory-results]');
            const preview = costEntryForm.querySelector('[data-item-preview]');
            const inventoryUrl = @js(route('finance.ppl.factory_cost_entry.inventory', $sourceIds));
            searchButton.addEventListener('click', async () => {
                results.innerHTML = '<option value="">Searching…</option>';
                try {
                    const response = await fetch(`${inventoryUrl}&q=${encodeURIComponent(search.value)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    if (!response.ok) throw new Error('Inventory search failed. Enter at least two characters.');
                    const items = await response.json();
                    results.innerHTML = '<option value="">Select an Inventory item</option>';
                    items.forEach((item) => {
                        const option = document.createElement('option');
                        option.value = item.id;
                        option.textContent = `${item.sku} · ${item.name}`;
                        option.dataset.description = item.description;
                        option.dataset.unit = item.unit || '';
                        option.dataset.sku = item.sku;
                        results.append(option);
                    });
                    if (items.length === 0) results.innerHTML = '<option value="">No matching Inventory items</option>';
                } catch (error) {
                    results.innerHTML = '<option value="">Search failed</option>';
                    preview.textContent = error.message;
                }
            });
            results.addEventListener('change', () => {
                const item = results.selectedOptions[0];
                preview.textContent = item.value ? `${item.dataset.sku} · ${item.dataset.description} · ${item.dataset.unit}` : 'Item code, description, and unit will be copied from the selected Inventory record.';
            });
        }
    </script>
</x-finance_app-layout>
