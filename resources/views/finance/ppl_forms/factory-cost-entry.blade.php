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
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="allocated-items-heading">
                <div class="border-b border-slate-100 px-4 py-3">
                    <h2 id="allocated-items-heading" class="text-sm font-bold text-slate-900">Project key stages and allocated items</h2>
                    <p class="mt-1 text-xs text-slate-500">Enter the factory and supplier unit price for each allocated item. These values are saved as this project's quote or invoice cost and do not change the shared Inventory catalog.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1500px] text-left text-xs">
                        <thead class="bg-slate-50 text-[10px] font-bold uppercase tracking-wide text-slate-500">
                            <tr><th scope="col" class="px-3 py-3">Item</th><th scope="col" class="px-3 py-3">Qty per package</th><th scope="col" class="px-3 py-3">Factory / supplier</th><th scope="col" class="px-3 py-3">Qty allocated</th><th scope="col" class="px-3 py-3">Supplier unit price</th><th scope="col" class="px-3 py-3">Type</th><th scope="col" class="px-3 py-3">Currency</th><th scope="col" class="px-3 py-3">Rate to PHP</th><th scope="col" class="px-3 py-3">Source reference</th><th scope="col" class="px-3 py-3">Allocation key</th><th scope="col" class="px-3 py-3"></th></tr>
                        </thead>
                        @foreach ($implementationAllocations['stages']->concat($implementationAllocations['items']->has('') ? [null] : []) as $stage)
                            <tbody class="divide-y divide-slate-100">
                                <tr class="bg-emerald-50"><th scope="rowgroup" colspan="11" class="px-3 py-2 font-bold text-emerald-950">{{ $stage ? 'Key stage '.($stage->keystage_num ?? $stage->keystage_id).($stage->description ? ' · '.$stage->description : '') : 'Items without a key stage' }}</th></tr>
                                @forelse ($implementationAllocations['items']->get($stage?->keystage_id ?? '', []) as $item)
                                    @include('finance.ppl_forms.partials.factory-cost-implementation-allocation-row', ['item' => $item])
                                @empty
                                    <tr><td colspan="11" class="px-3 py-3 text-slate-500">No items allocated to this key stage.</td></tr>
                                @endforelse
                            </tbody>
                        @endforeach
                    </table>
                </div>
            </section>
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
