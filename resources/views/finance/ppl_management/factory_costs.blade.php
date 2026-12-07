<x-finance_app-layout>
    <div class="mx-auto max-w-7xl space-y-5 px-4 py-6 sm:px-6">
        <header class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-200 pb-5">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">MMC Finance · Project Profitability</p>
                <h1 class="mt-1 text-xl font-bold text-slate-900">Factory Costs</h1>
                <p class="mt-2 text-sm text-slate-600">Cross-project and lot view of recorded factory cost estimates and invoice actuals.</p>
            </div>
            <a href="{{ route('ppl_forms.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Open PPL Forms</a>
        </header>

        @if (session('success'))
            <p role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900">{{ session('success') }}</p>
        @endif

        <section class="grid gap-3 sm:grid-cols-2" aria-label="Factory Cost totals">
            <div class="rounded-xl border border-blue-200 bg-blue-50 p-4">
                <p class="text-xs font-semibold uppercase tracking-wide text-blue-800">Quote estimates · PHP</p>
                <p class="mt-2 text-xl font-bold tabular-nums text-blue-950">{{ $totals['quote_php'] === null ? ($totals['quote_incomplete'] > 0 ? 'Incomplete' : 'Not recorded') : '₱'.number_format((float) $totals['quote_php'], 2) }}</p>
                @if ($totals['quote_incomplete'] > 0)<p class="mt-1 text-xs text-amber-800">{{ $totals['quote_incomplete'] }} incomplete line(s) excluded</p>@endif
            </div>
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                <p class="text-xs font-semibold uppercase tracking-wide text-emerald-800">Invoice actuals · PHP</p>
                <p class="mt-2 text-xl font-bold tabular-nums text-emerald-950">{{ $totals['actual_php'] === null ? ($totals['actual_incomplete'] > 0 ? 'Incomplete' : 'Not recorded') : '₱'.number_format((float) $totals['actual_php'], 2) }}</p>
                @if ($totals['actual_incomplete'] > 0)<p class="mt-1 text-xs text-amber-800">{{ $totals['actual_incomplete'] }} incomplete line(s) excluded</p>@endif
            </div>
        </section>

        <form method="GET" action="{{ route('finance.ppl.factory_costs.index') }}" class="grid gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-[1fr_200px_auto_auto] sm:items-end">
            <label class="text-xs font-semibold text-slate-700">Search project, lot, item, supplier, or reference
                <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="Project code, SKU, supplier...">
            </label>
            <label class="text-xs font-semibold text-slate-700">Cost type
                <select name="cost_type" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">All</option>
                    <option value="quote" @selected(($filters['cost_type'] ?? '') === 'quote')>Quote estimate</option>
                    <option value="actual" @selected(($filters['cost_type'] ?? '') === 'actual')>Invoice actual</option>
                </select>
            </label>
            <button class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Apply filters</button>
            <a href="{{ route('finance.ppl.factory_costs.index') }}" class="py-2 text-center text-sm font-semibold text-slate-600 hover:text-slate-900">Clear</a>
        </form>

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="factory-cost-lines-heading">
            <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-3">
                <h2 id="factory-cost-lines-heading" class="text-sm font-bold text-slate-900">Factory Cost lines</h2>
                <p class="text-xs text-slate-500">{{ number_format($factoryCostLines->total()) }} total</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[1050px] text-left text-xs">
                    <thead class="bg-slate-50 text-[10px] font-bold uppercase tracking-wide text-slate-500">
                        <tr><th class="px-4 py-3">Project / lot</th><th class="px-4 py-3">Item</th><th class="px-4 py-3">Supplier</th><th class="px-4 py-3">Type</th><th class="px-4 py-3">Qty × unit cost</th><th class="px-4 py-3">Currency / PHP rate</th><th class="px-4 py-3">Source reference</th><th class="px-4 py-3 text-right">Amount in Php</th><th class="px-4 py-3"></th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($factoryCostLines as $line)
                            @php($amountPhp = app(\App\Services\PplFactoryCostService::class)->amountInPhp($line))
                            <tr class="align-top hover:bg-slate-50/70">
                                <td class="px-4 py-3"><span class="font-semibold text-slate-900">{{ $line->project_code ?: 'No project code' }} · Lot {{ $line->lot_number ?: '—' }}</span><span class="block max-w-64 text-slate-600">{{ $line->project_title ?: 'Untitled project' }} · {{ $line->region ?: 'Region not recorded' }}</span></td>
                                <td class="px-4 py-3"><span class="font-semibold text-slate-900">{{ $line->item_code }}</span><span class="block max-w-56 text-slate-600">{{ $line->description }} · {{ $line->unit }}</span></td>
                                <td class="px-4 py-3">{{ $line->supplier_name }}</td>
                                <td class="px-4 py-3">{{ $line->cost_type === 'quote' ? 'Quote estimate' : 'Invoice actual' }}</td>
                                <td class="px-4 py-3 tabular-nums">{{ $line->quantity ?? '—' }} × {{ $line->unit_cost ?? '—' }}</td>
                                <td class="px-4 py-3 tabular-nums">{{ $line->currency }} / {{ $line->exchange_rate_php ?? 'Rate missing' }}</td>
                                <td class="px-4 py-3">{{ $line->source_reference ?? 'No reference' }}</td>
                                <td class="px-4 py-3 text-right font-semibold tabular-nums">{{ $amountPhp === null ? 'Incomplete' : '₱'.number_format((float) $amountPhp, 2) }}</td>
                                <td class="px-4 py-3 text-right"><a href="{{ route('ppl_forms.edit', ['id' => $line->ppl_form_id]) }}" class="font-semibold text-emerald-800 hover:underline">Open PPL</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="px-4 py-12 text-center text-sm text-slate-500">No factory cost lines match these filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($factoryCostLines->hasPages())<div class="border-t border-slate-100 px-4 py-3">{{ $factoryCostLines->links('pagination::tailwind') }}</div>@endif
        </section>

        <p class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">Quote estimates and invoice actuals are separate. Incomplete lines are excluded from PHP totals. Saved PPL budget amounts are shown on their PPL Form and are not added here.</p>
    </div>
</x-finance_app-layout>
