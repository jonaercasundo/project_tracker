<x-finance_app-layout>
    <div class="mx-auto max-w-7xl space-y-5 px-4 py-6 sm:px-6">
        <header class="border-b border-slate-200 pb-5">
            <a href="{{ route('finance.operations.lifecycle.index') }}" class="text-xs font-semibold text-emerald-800 hover:underline">Back to Project &amp; Bidding List</a>
            <h1 class="mt-3 text-xl font-bold text-slate-900">Input Factory Cost</h1>
            <p class="mt-1 text-sm text-slate-600">{{ $context['project']?->project_name ?? $context['bidding']?->project_name ?? 'Selected project' }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $context['project']?->project_code ?? $context['bidding']?->project_code ?? 'Project code unavailable' }} · {{ $context['lot_label'] ?? 'Select a lot below' }} · {{ $context['lot']?->region ?? $context['bidding']?->region ?? 'Region not recorded' }}</p>
        </header>

        @if (session('success'))
            <p role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900">{{ session('success') }}</p>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-900">
                <p class="font-semibold">Please correct the Factory Cost entry.</p>
                <ul class="mt-2 list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        @if ($context['bidding_lots']->isNotEmpty() || $context['legacy_lots']->isNotEmpty())
            <form method="GET" action="{{ route('finance.ppl.factory_cost_entry') }}" class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                @foreach (['project_id', 'project_information_id', 'track_id'] as $sourceKey)
                    @if ($sourceIds[$sourceKey] !== null)<input type="hidden" name="{{ $sourceKey }}" value="{{ $sourceIds[$sourceKey] }}">@endif
                @endforeach
                @if ($context['bidding_lots']->isNotEmpty())
                    <label class="min-w-56 flex-1 text-xs font-semibold text-slate-700">Project lot
                        <select name="bidding_lot_id" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            <option value="">Select a lot</option>
                            @foreach ($context['bidding_lots'] as $lot)
                                <option value="{{ $lot->getKey() }}" @selected($sourceIds['bidding_lot_id'] === (int) $lot->getKey())>{{ $lot->lot_no }}</option>
                            @endforeach
                        </select>
                    </label>
                @else
                    <label class="min-w-56 flex-1 text-xs font-semibold text-slate-700">Project lot
                        <select name="legacy_lot_id" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            <option value="">Select a lot</option>
                            @foreach ($context['legacy_lots'] as $lot)
                                <option value="{{ $lot->getKey() }}" @selected($sourceIds['legacy_lot_id'] === (int) $lot->getKey())>{{ $lot->lot_name }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <button class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Load lot items</button>
            </form>
        @endif

        @if ($implementationAllocations !== null)
            <form method="POST" action="{{ route('finance.ppl.factory_cost_entry.batch') }}" class="space-y-5" data-factory-cost-batch>
                @csrf
                @foreach (['project_id', 'project_information_id', 'bidding_lot_id', 'legacy_lot_id', 'track_id'] as $sourceKey)
                    @if ($sourceIds[$sourceKey] !== null)<input type="hidden" name="{{ $sourceKey }}" value="{{ $sourceIds[$sourceKey] }}">@endif
                @endforeach

                <section class="grid gap-4 rounded-xl border border-emerald-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-3" aria-labelledby="factory-supplier-heading">
                    <div class="sm:col-span-2 lg:col-span-3">
                        <h2 id="factory-supplier-heading" class="text-sm font-bold text-slate-900">Factory / supplier</h2>
                        <p class="mt-1 text-xs text-slate-500">Enter one supplier for the checked items. Use a separate entry for items supplied by a different factory.</p>
                    </div>
                    <label class="text-xs font-semibold text-slate-700">Factory / supplier name
                        <input name="supplier_name" required maxlength="255" value="{{ old('supplier_name') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    </label>
                    <label class="text-xs font-semibold text-slate-700">Cost type
                        <select name="cost_type" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="quote" @selected(old('cost_type', 'quote') === 'quote')>Quote estimate</option><option value="actual" @selected(old('cost_type') === 'actual')>Invoice actual</option></select>
                    </label>
                    <label class="text-xs font-semibold text-slate-700">Currency
                        <input name="currency" required minlength="3" maxlength="3" pattern="[A-Z]{3}" value="{{ old('currency', 'PHP') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm uppercase">
                    </label>
                    <label class="text-xs font-semibold text-slate-700">Exchange rate to PHP
                        <input name="exchange_rate_php" type="number" min="0.000001" step="0.000001" value="{{ old('exchange_rate_php') }}" placeholder="PHP is fixed at 1" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    </label>
                    <label class="text-xs font-semibold text-slate-700 sm:col-span-2">Quote / invoice reference
                        <input name="source_reference" maxlength="255" value="{{ old('source_reference') }}" placeholder="Required for invoice actuals" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    </label>
                </section>

                <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="allocated-items-heading">
                    <div class="border-b border-slate-100 px-4 py-3">
                        <h2 id="allocated-items-heading" class="text-sm font-bold text-slate-900">Select allocated items</h2>
                        <p class="mt-1 text-xs text-slate-500">Item, key stage, and quantity are read-only project allocations. Check the items supplied by the factory above.</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[700px] text-left text-xs">
                            <thead class="bg-slate-50 text-[10px] font-bold uppercase tracking-wide text-slate-500">
                                <tr><th scope="col" class="px-3 py-3">Select</th><th scope="col" class="px-3 py-3">Item</th><th scope="col" class="px-3 py-3">Qty per package</th></tr>
                            </thead>
                            @foreach ($implementationAllocations['stages']->concat($implementationAllocations['items']->has('') ? [null] : []) as $stage)
                                <tbody class="divide-y divide-slate-100">
                                    <tr class="bg-emerald-50"><th scope="rowgroup" colspan="3" class="px-3 py-2 font-bold text-emerald-950">{{ $stage ? 'Key stage '.($stage->keystage_num ?? $stage->keystage_id).($stage->description ? ' · '.$stage->description : '') : 'Items without a key stage' }}</th></tr>
                                    @forelse ($implementationAllocations['items']->get($stage?->keystage_id ?? '', []) as $item)
                                        @include('finance.ppl_forms.partials.factory-cost-implementation-allocation-row', ['item' => $item])
                                    @empty
                                        <tr><td colspan="3" class="px-3 py-3 text-slate-500">No items allocated to this key stage.</td></tr>
                                    @endforelse
                                </tbody>
                            @endforeach
                        </table>
                    </div>
                </section>

                <section class="space-y-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm" aria-labelledby="supplier-prices-heading">
                    <div>
                        <h2 id="supplier-prices-heading" class="text-sm font-bold text-slate-900">Selected item prices</h2>
                        <p class="mt-1 text-xs text-slate-500">The allocated quantity comes from the project package. Enter this supplier's unit price for each checked item.</p>
                    </div>
                    @php($implementationItems = $implementationAllocations['items']->flatten(1))
                    @foreach ($implementationItems as $item)
                        @php($allocationToken = 'implementation:'.$item->package_id.':'.$item->item_id)
                        <div class="hidden rounded-lg border border-slate-200 p-3" data-cost-card="{{ $allocationToken }}">
                            <h3 class="text-xs font-semibold text-slate-900">{{ $item->item_name ?: 'Item '.$item->item_id }} <span class="font-normal text-slate-500">· Package {{ $item->package_num ?? '—' }} · {{ $item->unit }}</span></h3>
                            <p class="mt-2 text-xs text-slate-600">Allocated quantity: {{ $item->qty ?? '—' }} {{ $item->unit }}</p>
                            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                <label class="text-xs font-semibold text-slate-700">Supplier unit price<input name="costs[{{ $allocationToken }}][unit_cost]" type="number" min="0" step="0.0001" value="{{ old('costs.'.$allocationToken.'.unit_cost') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                                <label class="text-xs font-semibold text-slate-700 sm:col-span-2">Source allocation key<input name="costs[{{ $allocationToken }}][source_allocation_key]" maxlength="160" value="{{ old('costs.'.$allocationToken.'.source_allocation_key') }}" placeholder="Required for invoice actuals" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                            </div>
                        </div>
                    @endforeach
                    <button class="rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800">Save supplier costs for selected items</button>
                </section>
            </form>
            <script>
                (() => {
                    const form = document.querySelector('[data-factory-cost-batch]');
                    const updateSelectedCostCards = () => {
                        const selected = new Set(Array.from(form.querySelectorAll('[data-allocation-select]:checked')).map((checkbox) => checkbox.value));
                        form.querySelectorAll('[data-cost-card]').forEach((card) => {
                            card.classList.toggle('hidden', !selected.has(card.dataset.costCard));
                        });
                    };
                    form?.querySelectorAll('[data-allocation-select]').forEach((checkbox) => checkbox.addEventListener('change', updateSelectedCostCards));
                    updateSelectedCostCards();
                })();
            </script>
        @elseif ($context['lot'] instanceof \App\Models\ProjectLot && $context['bidding'] !== null)
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="allocated-items-heading">
                <div class="border-b border-slate-100 px-4 py-3">
                    <h2 id="allocated-items-heading" class="text-sm font-bold text-slate-900">Project key stages and allocated items</h2>
                    <p class="mt-1 text-xs text-slate-500">Enter each purchase on its allocated project item. Save another line for the same item when purchases have different prices.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1500px] text-left text-xs">
                        <thead class="bg-slate-50 text-[10px] font-bold uppercase tracking-wide text-slate-500">
                            <tr><th class="px-3 py-3">Key stage / item</th><th class="px-3 py-3">Project qty</th><th class="px-3 py-3">Supplier / factory</th><th class="px-3 py-3">Type</th><th class="px-3 py-3">Qty allocated</th><th class="px-3 py-3">Unit cost</th><th class="px-3 py-3">Currency</th><th class="px-3 py-3">Rate to PHP</th><th class="px-3 py-3">Source reference</th><th class="px-3 py-3">Allocation key</th><th class="px-3 py-3"></th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @php($hasAllocatedItems = false)
                            @foreach ($keyStages as $stage)
                                <tr class="bg-emerald-50"><th colspan="11" class="px-3 py-2 text-left font-bold text-emerald-950">{{ $stage->name ?: ($stage->package_no ? 'Key stage '.$stage->package_no : 'Key stage '.$stage->getKey()) }}</th></tr>
                                @forelse ($stage->items as $projectItem)
                                    @php($hasAllocatedItems = true)
                                    @include('finance.ppl_forms.partials.factory-cost-project-item-row', ['projectItem' => $projectItem, 'stageLabel' => $stage->name ?: 'Key stage '.$stage->getKey()])
                                @empty
                                    <tr><td colspan="11" class="px-3 py-3 text-slate-500">No items allocated to this key stage.</td></tr>
                                @endforelse
                            @endforeach
                            @if ($ungroupedProjectItems->isNotEmpty())
                                <tr class="bg-slate-100"><th colspan="11" class="px-3 py-2 text-left font-bold text-slate-800">Items without a key stage</th></tr>
                                @foreach ($ungroupedProjectItems as $projectItem)
                                    @php($hasAllocatedItems = true)
                                    @include('finance.ppl_forms.partials.factory-cost-project-item-row', ['projectItem' => $projectItem, 'stageLabel' => 'Unassigned'])
                                @endforeach
                            @endif
                            @unless ($hasAllocatedItems)
                                <tr><td colspan="11" class="px-4 py-10 text-center text-sm text-slate-500">No allocated project items were found for this lot.</td></tr>
                            @endunless
                        </tbody>
                    </table>
                </div>
            </section>
        @elseif ($context['lot'] !== null)
            <p class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">This lot does not have key stage items linked to the bidding inventory table.</p>
        @else
            <p class="rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900">Choose a project lot above to load its key stages and allocated items.</p>
        @endif
    </div>
</x-finance_app-layout>
