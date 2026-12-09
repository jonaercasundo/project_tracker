@php($canEditFactoryCosts = isset($data) && request()->routeIs('ppl_forms.edit'))
<section class="rounded-xl border border-emerald-200 bg-white p-4 shadow-sm" aria-labelledby="factory-cost-heading">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 id="factory-cost-heading" class="text-sm font-bold text-slate-900">Factory Cost</h2>
            <p class="mt-1 text-xs text-slate-600">Project {{ $data->project_code ?? '—' }} · Lot {{ $data->lot_number ?? '—' }} · {{ $data->region ?? 'Region not recorded' }}. Landed PHP cost includes item price, tax, shipping, brokerage, and other costs. Withholding is tracked separately.</p>
        </div>
        <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-900">Finance review required</span>
    </div>

    <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-700">Saved PPL Factory Cost · Budget</p>
            <p class="mt-1 text-lg font-bold tabular-nums text-slate-950">{{ isset($factoryCostBudget) && $factoryCostBudget !== null ? '₱'.number_format((float) $factoryCostBudget, 2) : 'Not calculated' }}</p>
        </div>
        <div class="rounded-lg border border-blue-200 bg-blue-50 p-3">
            <p class="text-xs font-semibold uppercase tracking-wide text-blue-800">Quote estimate</p>
            <p class="mt-1 text-lg font-bold tabular-nums text-blue-950">{{ $factoryCostTotals['quote_php'] === null ? ($factoryCostTotals['quote_incomplete'] > 0 ? 'Incomplete' : 'Not recorded') : ($factoryCostTotals['quote_incomplete'] > 0 ? 'Partial · ' : '').'₱'.number_format((float) $factoryCostTotals['quote_php'], 2) }}</p>
            @if ($factoryCostTotals['quote_incomplete'] > 0)<p class="text-xs text-amber-800">{{ $factoryCostTotals['quote_incomplete'] }} incomplete line(s) excluded</p>@endif
        </div>
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3">
            <p class="text-xs font-semibold uppercase tracking-wide text-emerald-800">Invoice actual</p>
            <p class="mt-1 text-lg font-bold tabular-nums text-emerald-950">{{ $factoryCostTotals['actual_php'] === null ? ($factoryCostTotals['actual_incomplete'] > 0 ? 'Incomplete' : 'Not recorded') : ($factoryCostTotals['actual_incomplete'] > 0 ? 'Partial · ' : '').'₱'.number_format((float) $factoryCostTotals['actual_php'], 2) }}</p>
            @if ($factoryCostTotals['actual_incomplete'] > 0)<p class="text-xs text-amber-800">{{ $factoryCostTotals['actual_incomplete'] }} incomplete line(s) excluded</p>@endif
        </div>
    </div>

    @if (! isset($data))
        <p class="mt-4 rounded-lg bg-slate-50 p-3 text-sm text-slate-700">Save this PPL Form first, then add project and lot allocations from Inventory. Existing catalog supplier prices are not treated as purchase costs.</p>
    @else
        @if (($factoryCostTotals['quote_count'] + $factoryCostTotals['actual_count']) > 0 && isset($factoryCostBudget) && $factoryCostBudget !== null)
            <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900" role="status">Review reconciliation: this PPL has a saved manual Factory Cost budget and separate line totals. The budget is preserved and line totals are not added to it automatically.</p>
        @endif
        <div class="mt-5 overflow-x-auto">
            <table class="w-full min-w-[1100px] text-left text-xs">
                <thead class="bg-slate-50 text-slate-600"><tr><th class="p-2">Item</th><th class="p-2">Supplier / factory</th><th class="p-2">Purchase location</th><th class="p-2">Basis</th><th class="p-2">Qty × unit cost</th><th class="p-2">Currency / USD → PHP</th><th class="p-2">Tax and additional costs</th><th class="p-2">Source</th><th class="p-2 text-right">Landed cost in PHP</th></tr></thead>
                <tbody>
                @forelse ($factoryCostLines as $line)
                    @php($amountPhp = app(\App\Services\PplFactoryCostService::class)->amountInPhp($line))
                    <tr class="border-t border-slate-100 align-top">
                        <td class="p-2"><span class="font-semibold text-slate-900">{{ $line->item_code }}</span><span class="block max-w-56 text-slate-600">{{ $line->description }} · {{ $line->unit }}</span></td>
                        <td class="p-2">{{ $line->supplier_name }}</td>
                        <td class="p-2">{{ ucfirst($line->purchase_origin ?? ($line->currency === 'USD' ? 'international' : 'local')) }}</td>
                        <td class="p-2">{{ $line->cost_type === 'quote' ? 'Quote' : 'Invoice actual' }}</td>
                        <td class="p-2 tabular-nums">{{ $line->quantity ?? '—' }} × {{ $line->unit_cost ?? '—' }}</td>
                        <td class="p-2 tabular-nums">{{ $line->currency }} / {{ $line->exchange_rate_php ?? 'Rate missing' }}</td>
                        <td class="p-2 tabular-nums">Tax {{ $line->tax_amount ?? '0' }} · Shipping {{ $line->shipping_amount ?? '0' }} · Brokerage {{ $line->brokerage_amount ?? '0' }} · {{ $line->other_cost_label ?: 'Other' }} {{ $line->other_cost_amount ?? '0' }}<span class="block text-slate-500">Withheld {{ $line->withholding_amount ?? '0' }} (separate)</span></td>
                        <td class="p-2">{{ $line->source_reference ?? 'No reference' }}</td>
                        <td class="p-2 text-right font-semibold tabular-nums">{{ $amountPhp === null ? 'Incomplete' : '₱'.number_format((float) $amountPhp, 2) }}</td>
                    </tr>
                @empty
                    <tr><td class="p-3 text-slate-500" colspan="9">No factory cost lines recorded.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if ($canEditFactoryCosts)
            <div class="mt-5 grid gap-5 border-t border-slate-200 pt-5 lg:grid-cols-2">
                <form method="POST" action="{{ route('ppl_forms.factory_cost.lines.store', $data->id) }}" class="space-y-3" data-factory-cost-form>
                    @csrf
                    <h3 class="text-sm font-bold text-slate-900">Add Factory Cost line</h3>
                    <p class="text-xs text-slate-600">Select a shared catalog item or an item assigned to this linked bidding project. Catalog prices are never copied as purchase costs.</p>
                    <div class="flex gap-2"><input type="search" data-inventory-search placeholder="Search SKU or item name" class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"><button type="button" data-inventory-search-button class="rounded-lg bg-slate-800 px-3 py-2 text-sm font-semibold text-white">Add from Inventory</button></div>
                    <select name="catalog_item_id" required data-inventory-results class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="">Select an Inventory item</option></select>
                    <p data-item-preview class="text-xs text-slate-600">Item code, description, and unit will be filled from the selected Inventory record.</p>
                    @error('catalog_item_id')<p class="text-xs text-rose-700">{{ $message }}</p>@enderror
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="text-xs font-semibold text-slate-700">Supplier / factory<input name="supplier_name" required maxlength="255" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                        <label class="text-xs font-semibold text-slate-700">Purchase location<select name="purchase_origin" data-cost-origin required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="local">Local — Philippines</option><option value="international">International — USD</option></select></label>
                        <label class="text-xs font-semibold text-slate-700">Line basis<select name="cost_type" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="quote">Quote estimate</option><option value="actual">Invoice actual</option></select></label>
                        <label class="text-xs font-semibold text-slate-700">Quantity allocated<input name="quantity" type="number" min="0.001" step="0.001" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                        <label class="text-xs font-semibold text-slate-700">Unit cost (<span data-cost-currency>PHP</span>)<input name="unit_cost" type="number" min="0" step="0.0001" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                        <input type="hidden" name="currency" value="PHP">
                        <label class="text-xs font-semibold text-slate-700" data-cost-forex-wrapper hidden>Forex exchange (USD → PHP)<input name="exchange_rate_php" type="number" min="0.000001" step="0.000001" placeholder="PHP for 1 USD" data-cost-forex disabled class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                        @foreach (['tax_amount' => 'Tax amount', 'withholding_amount' => 'Withheld amount', 'shipping_amount' => 'Shipping', 'brokerage_amount' => 'Brokerage', 'other_cost_amount' => 'Other cost amount'] as $costField => $costLabel)
                            <label class="text-xs font-semibold text-slate-700">{{ $costLabel }} (<span data-cost-currency>PHP</span>)<input name="{{ $costField }}" type="number" min="0" step="0.0001" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                        @endforeach
                        <label class="text-xs font-semibold text-slate-700">Other cost name<input name="other_cost_label" maxlength="100" placeholder="Import duty, insurance, etc." class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                        <label class="text-xs font-semibold text-slate-700">Cost source / invoice reference<input name="source_reference" maxlength="255" placeholder="Required for invoice actuals" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                        <label class="text-xs font-semibold text-slate-700">Source allocation key<input name="source_allocation_key" maxlength="160" placeholder="Unique PO / invoice allocation ID" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                    </div>
                    @error('source_allocation_key')<p class="text-xs text-rose-700">{{ $message }}</p>@enderror
                    <button class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">Save Factory Cost line</button>
                </form>

                <div class="space-y-3">
                    <h3 class="text-sm font-bold text-slate-900">Update recorded lines</h3>
                    @foreach ($factoryCostLines as $line)
                        <form method="POST" action="{{ route('ppl_forms.factory_cost.lines.update', ['id' => $data->id, 'line' => $line->id]) }}" class="grid gap-2 rounded-lg border border-slate-200 p-3 sm:grid-cols-2" data-factory-cost-form>
                            @csrf @method('PUT')
                            <input type="hidden" name="catalog_item_id" value="{{ $line->catalog_item_id }}">
                            <p class="text-xs font-semibold text-slate-800 sm:col-span-2">{{ $line->item_code }} · {{ $line->description }} · {{ $line->unit }} · {{ $line->cost_type === 'quote' ? 'Quote' : 'Invoice actual' }}</p>
                            <label class="text-xs">Supplier<input name="supplier_name" required value="{{ $line->supplier_name }}" class="mt-1 w-full rounded border-slate-300 text-sm"></label>
                            <label class="text-xs">Purchase location<select name="purchase_origin" data-cost-origin class="mt-1 w-full rounded border-slate-300 text-sm"><option value="local" @selected(($line->purchase_origin ?? ($line->currency === 'USD' ? 'international' : 'local')) === 'local')>Local — Philippines</option><option value="international" @selected(($line->purchase_origin ?? ($line->currency === 'USD' ? 'international' : 'local')) === 'international')>International — USD</option></select></label>
                            <label class="text-xs">Basis<select name="cost_type" class="mt-1 w-full rounded border-slate-300 text-sm"><option value="quote" @selected($line->cost_type === 'quote')>Quote estimate</option><option value="actual" @selected($line->cost_type === 'actual')>Invoice actual</option></select></label>
                            <label class="text-xs">Quantity<input name="quantity" type="number" step="0.001" value="{{ $line->quantity }}" class="mt-1 w-full rounded border-slate-300 text-sm"></label>
                            <label class="text-xs">Unit cost (<span data-cost-currency>{{ $line->currency }}</span>)<input name="unit_cost" type="number" step="0.0001" value="{{ $line->unit_cost }}" class="mt-1 w-full rounded border-slate-300 text-sm"></label>
                            <input type="hidden" name="currency" value="{{ $line->currency }}">
                            <label class="text-xs" data-cost-forex-wrapper hidden>Forex exchange (USD → PHP)<input name="exchange_rate_php" type="number" step="0.000001" value="{{ $line->exchange_rate_php }}" placeholder="PHP for 1 USD" data-cost-forex disabled class="mt-1 w-full rounded border-slate-300 text-sm"></label>
                            @foreach (['tax_amount' => 'Tax amount', 'withholding_amount' => 'Withheld amount', 'shipping_amount' => 'Shipping', 'brokerage_amount' => 'Brokerage', 'other_cost_amount' => 'Other cost amount'] as $costField => $costLabel)
                                <label class="text-xs">{{ $costLabel }} (<span data-cost-currency>{{ $line->currency }}</span>)<input name="{{ $costField }}" type="number" min="0" step="0.0001" value="{{ $line->{$costField} }}" class="mt-1 w-full rounded border-slate-300 text-sm"></label>
                            @endforeach
                            <label class="text-xs">Other cost name<input name="other_cost_label" maxlength="100" value="{{ $line->other_cost_label }}" class="mt-1 w-full rounded border-slate-300 text-sm"></label>
                            <label class="text-xs">Source / invoice reference<input name="source_reference" value="{{ $line->source_reference }}" class="mt-1 w-full rounded border-slate-300 text-sm"></label>
                            <label class="text-xs">Source allocation key<input name="source_allocation_key" value="{{ $line->source_allocation_key }}" class="mt-1 w-full rounded border-slate-300 text-sm"></label>
                            <button class="rounded bg-blue-700 px-3 py-2 text-xs font-semibold text-white sm:col-span-2">Update line (audited)</button>
                        </form>
                    @endforeach
                </div>
            </div>
            <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">Lines are project and lot scoped to this PPL Form. Quote estimates and invoice actuals remain separate. Existing financial-plan Factory Cost amounts are not overwritten or added to these totals; reconcile any legacy manual amount with Finance before using both.</p>
            <script>
                document.querySelectorAll('[data-factory-cost-form]').forEach((form) => {
                    const origin = form.querySelector('[data-cost-origin]');
                    const forexWrapper = form.querySelector('[data-cost-forex-wrapper]');
                    const forexInput = form.querySelector('[data-cost-forex]');
                    const updateCurrencyFields = () => {
                        const isInternational = origin.value === 'international';
                        forexWrapper.hidden = !isInternational;
                        forexInput.disabled = !isInternational;
                        forexInput.required = isInternational;
                        form.querySelectorAll('[data-cost-currency]').forEach((currency) => {
                            currency.textContent = isInternational ? 'USD' : 'PHP';
                        });
                    };
                    origin.addEventListener('change', updateCurrencyFields);
                    updateCurrencyFields();
                    const search = form.querySelector('[data-inventory-search]');
                    const searchButton = form.querySelector('[data-inventory-search-button]');
                    if (!search || !searchButton) return;
                    const results = form.querySelector('[data-inventory-results]');
                    const preview = form.querySelector('[data-item-preview]');
                    searchButton.addEventListener('click', async () => {
                        results.innerHTML = '<option value="">Searching…</option>';
                        try {
                            const url = @js(route('ppl_forms.factory_cost.inventory', ['id' => $data->id]));
                            const response = await fetch(`${url}?q=${encodeURIComponent(search.value)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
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
                        preview.textContent = item.value ? `${item.dataset.sku} · ${item.dataset.description} · ${item.dataset.unit}` : 'Item code, description, and unit will be filled from the selected Inventory record.';
                    });
                });
            </script>
        @endif
    @endif
</section>
