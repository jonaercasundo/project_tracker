<x-finance_app-layout>
    <div class="mx-auto max-w-7xl space-y-5 px-4 py-6 sm:px-6">
        <header class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-200 pb-5">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">MMC Finance · Project Profitability</p>
                <h1 class="mt-1 text-xl font-bold text-slate-900">Factory Costs</h1>
                <p class="mt-2 text-sm text-slate-600">Choose a project or lot to add or review its factory costs.</p>
            </div>
            <a href="{{ route('ppl_forms.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Project &amp; Bidding List</a>
        </header>

        @if (session('success'))
            <p role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900">{{ session('success') }}</p>
        @endif

        <form method="GET" action="{{ route('finance.ppl.factory_costs.index') }}" class="grid gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-[1fr_auto_auto] sm:items-end">
            <label class="text-xs font-semibold text-slate-700">Search project or lot
                <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="Project code, name, lot, region...">
            </label>
            <button class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Search</button>
            <a href="{{ route('finance.ppl.factory_costs.index') }}" class="py-2 text-center text-sm font-semibold text-slate-600 hover:text-slate-900">Clear</a>
        </form>

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="factory-cost-projects-heading">
            <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-3">
                <h2 id="factory-cost-projects-heading" class="text-sm font-bold text-slate-900">Projects &amp; Lots</h2>
                <p class="text-xs text-slate-500">{{ number_format($projectLots->total()) }} total</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead class="bg-slate-50 text-[10px] font-bold uppercase tracking-wide text-slate-500">
                        <tr><th class="px-4 py-3">Project / Lot</th><th class="px-4 py-3">Region</th><th class="px-4 py-3">Factory Cost Records</th><th class="px-4 py-3 text-right">Action</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($projectLots as $projectLot)
                            @php($hasFactoryCosts = $projectLot->factory_cost_lines_count > 0)
                            <tr class="align-middle hover:bg-slate-50/70">
                                <td class="px-4 py-4">
                                    <span class="font-semibold text-slate-900">{{ $projectLot->project_title ?: 'Untitled project' }}</span>
                                    <span class="mt-1 block text-xs text-slate-600">{{ $projectLot->project_code ?: 'No project code' }} · Lot {{ $projectLot->lot_number ?: '—' }}</span>
                                </td>
                                <td class="px-4 py-4 text-slate-700">{{ $projectLot->region ?: 'Not recorded' }}</td>
                                <td class="px-4 py-4 text-slate-700">{{ $projectLot->factory_cost_lines_count }} {{ \Illuminate\Support\Str::plural('line', $projectLot->factory_cost_lines_count) }}</td>
                                <td class="px-4 py-4 text-right">
                                    <a href="{{ route($hasFactoryCosts ? 'ppl_forms.show' : 'ppl_forms.edit', ['id' => $projectLot->getKey()]) }}#factory-cost-heading" class="inline-flex rounded-lg {{ $hasFactoryCosts ? 'border border-slate-300 text-slate-700 hover:bg-slate-50' : 'bg-emerald-700 text-white hover:bg-emerald-800' }} px-4 py-2 text-xs font-semibold">
                                        {{ $hasFactoryCosts ? 'View Factory Cost' : 'Add Factory Cost' }}
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-12 text-center text-sm text-slate-500">No projects or lots match this search.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($projectLots->hasPages())<div class="border-t border-slate-100 px-4 py-3">{{ $projectLots->links('pagination::tailwind') }}</div>@endif
        </section>
    </div>
</x-finance_app-layout>
