<x-dynamic-component :component="$readOnly ? 'finance-app-layout' : 'project-app-layout'">
    <x-slot name="header">
        <div>
            <h1 class="text-lg font-bold text-slate-900">{{ $readOnly ? 'Project & Bidding List' : 'Operations Bidding & Project Lifecycle' }}</h1>
            <p class="mt-1 text-xs text-slate-500">Follow each opportunity from bidding through project delivery and billing.</p>
        </div>
    </x-slot>

    <div class="space-y-6">
        @if (session('success'))
            <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800">
                <p class="font-semibold">Please correct the lifecycle form.</p>
                <ul class="mt-2 list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900">Lifecycle monitoring</h2>
                        <p class="mt-1 text-xs text-slate-500">{{ $records->total() }} Project List and Bidding records.</p>
                    </div>
                    <span class="rounded-full bg-blue-50 px-3 py-1 text-[11px] font-semibold text-blue-800">Project List status stays authoritative</span>
                    @unless ($readOnly)
                        @can('verifyLifecycleEvidence', \App\Models\ProjectInformation::class)
                            <a href="{{ route('operations.lifecycle.reconcile') }}" class="text-xs font-semibold text-blue-700 hover:underline">Review historical bid and project links</a>
                        @endcan
                    @endunless
                </div>
                <form method="GET" action="{{ route($readOnly ? 'finance.operations.lifecycle.index' : 'operations.lifecycle.index') }}" class="mt-4 flex flex-col gap-3 sm:flex-row">
                    <input name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Search project, code, or lot" class="w-full rounded-lg border-slate-300 text-sm focus:border-blue-500 focus:ring-blue-500 sm:flex-1">
                    <div class="flex gap-2">
                        <button class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-700">Apply filters</button>
                        <a href="{{ route($readOnly ? 'finance.operations.lifecycle.index' : 'operations.lifecycle.index') }}" class="rounded-lg border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Clear</a>
                    </div>
                </form>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-[900px] w-full text-left text-xs">
                    <thead class="bg-slate-50 text-[10px] uppercase tracking-wide text-slate-500">
                        <tr><th class="px-4 py-3">Project / Lot</th><th class="px-4 py-3">Agency</th><th class="px-4 py-3">Effective lifecycle stage</th><th class="px-4 py-3">Project List / Bidding status</th><th class="px-4 py-3">Values</th>@if ($readOnly)<th class="px-4 py-3">Factory Cost</th>@endif<th class="px-4 py-3">Open</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($records as $record)
                            @php
                                $track = $record['track'];
                                $project = $record['project'];
                                $bidding = $record['bidding'];
                                $title = $project?->project_name ?? $bidding?->project_name ?? 'Existing record';
                                $lotName = $record['lot_label'];
                                $display = $record['display'];
                                $factoryCostForms = $record['factory_cost_forms'] ?? collect();
                                $stageIndex = array_search($display['effective_stage'], $stages, true);
                                $stagePercent = count($stages) > 1 ? round(($stageIndex / (count($stages) - 1)) * 100) : 0;
                                $contractAmount = $project?->contract_amount ?? $bidding?->contract_amount;
                            @endphp
                            <tr class="align-top hover:bg-slate-50/70">
                                <td class="max-w-[280px] px-4 py-4">
                                    <a href="{{ $record['detail_url'] }}" class="line-clamp-2 font-semibold text-slate-900 hover:text-blue-700" title="{{ $title }}">{{ $title }}</a>
                                    <p class="mt-1 text-[10px] text-slate-500">{{ $lotName ? ($track ? 'Lot ' : '').$lotName : 'Project level' }}</p>
                                    @if ($bidding)
                                        <p class="mt-1"><a href="{{ route($readOnly ? 'bidding.show' : 'project.bidding.show', $bidding) }}" class="font-semibold text-blue-700 hover:underline">Bidding #{{ $bidding->getKey() }}</a> {{ $bidding->reference_no }}</p>
                                    @endif
                                    @if ($project)
                                        <p class="mt-1"><a href="{{ route($readOnly ? 'finance.projects.show' : 'projects.show', $project) }}" class="font-semibold text-blue-700 hover:underline">Project #{{ $project->project_id }}</a> {{ $project->ref_no }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-4 text-slate-600">{{ $project?->agency ?? $bidding?->procuring_entity ?? '-' }}</td>
                                <td class="min-w-40 px-4 py-4"><div class="flex items-center gap-2"><span class="rounded-full bg-blue-50 px-2 py-1 font-semibold text-blue-800">{{ $display['effective_stage'] }}</span>@if($track?->outcome)<span class="rounded-full bg-amber-100 px-2 py-1 font-semibold text-amber-900">{{ $track->outcome }}</span>@endif</div>@if($track && $lotName)<p class="mt-1 text-[10px] text-slate-600">Tracked lot stage: {{ $track->current_stage }} (separate)</p>@endif<div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-blue-600" style="width: {{ $stagePercent }}%"></div></div><span class="sr-only">{{ $stagePercent }} percent through the configured lifecycle</span></td>
                                <td class="px-4 py-4">
                                    @if ($display['bidding_status'])<p class="text-slate-700">Bidding: {{ $display['bidding_status'] }}</p>@endif
                                    @if ($display['project_status'])<p class="mt-1 text-slate-700">Project List: {{ $display['project_status'] }}</p>@endif
                                    @if ($display['discrepancy'])<span class="mt-2 block rounded-md bg-amber-100 px-2 py-1 font-semibold text-amber-950">Status discrepancy</span>@endif
                                </td>
                                <td class="px-4 py-4 text-right tabular-nums text-slate-700">{{ $contractAmount ? 'PHP '.number_format((float) $contractAmount, 2) : '-' }}</td>
                                @if ($readOnly)
                                    <td class="min-w-44 px-4 py-4">
                                        @if ($factoryCostForms->isNotEmpty())
                                            <div class="flex flex-col items-start gap-2">
                                                @foreach ($factoryCostForms as $factoryCostForm)
                                                    <a href="{{ route($factoryCostForm->factory_cost_lines_count > 0 ? 'ppl_forms.show' : 'ppl_forms.edit', ['id' => $factoryCostForm->getKey()]) }}#factory-cost-heading" class="inline-flex rounded-lg {{ $factoryCostForm->factory_cost_lines_count > 0 ? 'border border-slate-300 text-slate-700 hover:bg-slate-50' : 'bg-emerald-700 text-white hover:bg-emerald-800' }} px-3 py-2 text-[11px] font-semibold">
                                                        {{ $factoryCostForm->factory_cost_lines_count > 0 ? 'View Factory Cost' : 'Add Factory Cost' }}{{ $factoryCostForm->lot_number ? ' · '.$factoryCostForm->lot_number : '' }}
                                                    </a>
                                                @endforeach
                                            </div>
                                        @else
                                            <p class="mb-2 text-[10px] text-slate-500">No verified PPL form linked.</p>
                                            <a href="{{ route('ppl_forms.index') }}" class="inline-flex rounded-lg border border-slate-300 px-3 py-2 text-[11px] font-semibold text-slate-700 hover:bg-slate-50">Open PPL Forms</a>
                                        @endif
                                    </td>
                                @endif
                                <td class="px-4 py-4"><a href="{{ $record['detail_url'] }}" class="font-semibold text-blue-700 hover:underline">{{ $readOnly ? 'View' : ($track ? 'Details' : 'View') }}</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ $readOnly ? 7 : 6 }}" class="px-6 py-10 text-center"><p class="font-semibold text-slate-800">No Project List or Bidding records match this search.</p><p class="mt-1 text-xs text-slate-500">Try another project name, project number, or lot number.</p></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="border-t border-slate-100 px-4 py-3">{{ $records->links() }}</div>
        </section>

        @if($readOnly)
            <p class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs text-emerald-900">Finance view is read only. Operations owns bidding records and operational lifecycle updates.</p>
        @endif

    </div>
</x-dynamic-component>
