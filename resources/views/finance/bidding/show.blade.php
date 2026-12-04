<x-finance_app-layout>
    <x-slot name="header"><h1 class="text-lg font-semibold text-slate-900">Bidding document</h1><p class="mt-1 text-xs font-medium text-slate-500">{{ $project->project_id }}</p></x-slot>
    <x-slot name="headerActions">
        <div class="flex flex-wrap items-center gap-2">
            @if(isset($pplPlan))
                <a href="{{ route('finance.plans.show', $pplPlan) }}" class="rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-800">View PPL</a>
            @elseif(isset($pplProject))
                <form method="POST" action="{{ route('finance.projects.ppl.create', $pplProject) }}">
                    @csrf
                    <button type="submit" class="rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-800">Create PPL</button>
                </form>
            @elseif(isset($pplDraftBidding))
                <a href="{{ route('finance.plans.create', ['bidding' => $pplDraftBidding->getKey()]) }}" class="rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-800">Create PPL</a>
            @endif
            <a href="{{ route('finance.operations.lifecycle.index') }}" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">Back</a>
        </div>
    </x-slot>
    @include('finance.bidding.partials._readonly-detail', ['record' => $project, 'recordType' => 'bidding'])
</x-finance_app-layout>
