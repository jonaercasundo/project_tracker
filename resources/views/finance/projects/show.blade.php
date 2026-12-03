<div>
    <!-- People find pleasure in different ways. I find it in keeping my mind clear. - Marcus Aurelius -->
</div>
<x-finance_app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-emerald-700">Project details</p>
                <h1 class="mt-1 text-lg font-bold text-slate-900">{{ $project->project_name }}</h1>
                <p class="mt-1 text-xs text-slate-500">Project #{{ $project->project_id }}</p>
            </div>
            <a href="{{ route('finance.operations.lifecycle.index') }}" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Back to Project &amp; Bidding List</a>
        </div>
    </x-slot>

    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
            <h2 class="text-sm font-semibold text-slate-900">{{ $project->project_name }}</h2>
            @if ($project->status)
                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700">{{ $project->status }}</span>
            @endif
        </div>
        <dl class="grid gap-5 p-5 sm:grid-cols-2 xl:grid-cols-3">
            <div><dt class="text-xs text-slate-500">Reference number</dt><dd class="mt-1 text-sm font-medium text-slate-800">{{ $project->ref_no ?: 'Not provided' }}</dd></div>
            <div><dt class="text-xs text-slate-500">Project code</dt><dd class="mt-1 text-sm font-medium text-slate-800">{{ $project->project_code ?: 'Not provided' }}</dd></div>
            <div><dt class="text-xs text-slate-500">Agency</dt><dd class="mt-1 text-sm font-medium text-slate-800">{{ $project->agency ?: 'Not provided' }}</dd></div>
            <div><dt class="text-xs text-slate-500">Start date</dt><dd class="mt-1 text-sm font-medium text-slate-800">{{ $project->start_date?->format('Y-m-d') ?? 'Not provided' }}</dd></div>
            <div><dt class="text-xs text-slate-500">End date</dt><dd class="mt-1 text-sm font-medium text-slate-800">{{ $project->end_date?->format('Y-m-d') ?? 'Not provided' }}</dd></div>
            <div><dt class="text-xs text-slate-500">Contract amount</dt><dd class="mt-1 text-sm font-medium text-slate-800">{{ $project->contract_amount !== null ? 'PHP '.number_format((float) $project->contract_amount, 2) : 'Not provided' }}</dd></div>
            <div><dt class="text-xs text-slate-500">Approved budget (ABC)</dt><dd class="mt-1 text-sm font-medium text-slate-800">{{ $project->ABC !== null ? 'PHP '.number_format((float) $project->ABC, 2) : 'Not provided' }}</dd></div>
        </dl>
        @if ($project->lots->isNotEmpty())
            <div class="border-t border-slate-100 p-5">
                <h3 class="text-sm font-semibold text-slate-900">Lots</h3>
                <ul class="mt-3 divide-y divide-slate-100">
                    @foreach ($project->lots as $lot)
                        <li class="py-3 text-sm text-slate-700">Lot {{ $lot->lot_no }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </section>
</x-finance_app-layout>
