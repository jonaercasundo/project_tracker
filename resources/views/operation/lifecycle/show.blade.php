<x-dynamic-component :component="$readOnly ? 'finance-app-layout' : 'project-app-layout'">
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div><p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Operations lifecycle</p><h1 class="mt-1 max-w-3xl text-lg font-bold text-slate-900">{{ $track->project?->project_name ?? $track->bidding?->project_name ?? 'Tracked record' }}</h1><p class="mt-1 text-xs text-slate-500">{{ $track->legacyLot?->lot_name ? 'Legacy Lot '.$track->legacyLot->lot_name : ($track->biddingLot?->lot_no ? 'Bidding Lot '.$track->biddingLot->lot_no : 'Project level') }} · Tracking #{{ $track->getKey() }}</p></div>
            <a href="{{ route($readOnly ? 'finance.operations.lifecycle.index' : 'operations.lifecycle.index') }}" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Back to monitoring</a>
        </div>
    </x-slot>

    <div class="space-y-6">
        @if (session('success'))<div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('success') }}</div>@endif
        @if ($errors->any())<div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800"><ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

        @php
            $progress = count($stages) > 1 ? round(($currentStageIndex / (count($stages) - 1)) * 100) : 0;
        @endphp
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div><div class="flex flex-wrap items-center gap-2"><span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-bold text-blue-800">{{ $displayState['effective_stage'] }}</span>@if($track->outcome)<span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-950">{{ $track->outcome }}</span>@endif</div><p class="mt-2 text-xs text-slate-600">@if ($displayState['project_status'] !== $track->project?->status) Effective stage reflects project delivery and billing records. @elseif ($displayState['linked']) Effective stage follows Project List status. @else Unlinked: bidding stage is provisional. @endif Bidding status: {{ $displayState['bidding_status'] ?? 'Not linked' }}.</p>@if($displayState['discrepancy'])<p class="mt-2 rounded-md bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-950">Status discrepancy: Bidding and Project List are at different stages.</p>@endif</div>
                <div class="text-right"><p class="text-[10px] font-bold uppercase tracking-wide text-slate-500">Operational status</p><p class="mt-1 text-sm font-semibold text-slate-900">{{ $operationalStatus ?? 'Not linked' }}</p></div>
            </div>
            <div class="mt-5 h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-blue-600" style="width: {{ $progress }}%"></div></div>
            <div class="mt-2 grid grid-cols-2 gap-2 text-[10px] font-medium text-slate-500 sm:grid-cols-5 lg:grid-cols-10">@foreach($stages as $stage)<span class="{{ $stage === $displayState['effective_stage'] ? 'font-bold text-blue-800' : '' }}">{{ $stage }}</span>@endforeach</div>
        </section>

        @php
            $hasVerifiedNoa = $track->events->contains(fn ($event) => $event->event_type === 'noa_verified');
            $hasVerifiedNtp = $track->events->contains(fn ($event) => $event->event_type === 'ntp_verified');
        @endphp
        <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5">
            <h2 class="text-sm font-bold text-amber-950">Pending requirements</h2>
            <ul class="mt-2 list-inside list-disc space-y-1 text-xs text-amber-900">
                @unless($hasVerifiedNoa)<li>No official NOA verification on file.</li>@endunless
                @if($hasVerifiedNoa && !$hasVerifiedNtp)<li>No official NTP verification on file.</li>@endif
                @if($track->owner)<li>Responsible user: {{ $track->owner->name }}.</li>@else<li>Assign a responsible user and next action.</li>@endif
            </ul>
        </section>

        <section class="grid grid-cols-1 gap-4 xl:grid-cols-3">
            <div class="space-y-4 xl:col-span-2">
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="text-sm font-bold text-slate-900">Stage history</h2>
                    <p class="mt-1 text-xs text-slate-600">Earlier milestones are inferred from the current stage. Recorded events appear below.</p>
                    <ol class="mt-4 space-y-2 text-xs">
                        @foreach ($stages as $index => $stage)
                            <li class="flex items-center justify-between gap-3">
                                <span class="font-semibold {{ $index === $currentStageIndex ? 'text-blue-800' : 'text-slate-900' }}" @if ($index === $currentStageIndex) aria-current="step" @endif>{{ $stage }}</span>
                                <span class="text-slate-600">
                                    @if ($stage === 'Delivery' && $operational && $operational->total_deliveries_count > 0)
                                        {{ number_format($operational->completed_deliveries_count) }} of {{ number_format($operational->total_deliveries_count) }} delivery receipts completed
                                    @elseif ($stage === 'Billing' && $operational && $operational->billing_drs_count > 0)
                                        {{ number_format($operational->billing_drs_count - $operational->billed_drs_count) }} for billing · {{ number_format($operational->billed_drs_count) }} billed
                                    @elseif ($index === $currentStageIndex)
                                        {{ $stage === 'Completed' ? 'Completed' : 'Current stage' }}
                                    @elseif ($currentStageIndex !== false && $index < $currentStageIndex)
                                        Completed
                                    @else
                                        Upcoming
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ol>
                    <h3 class="mt-5 text-xs font-bold text-slate-900">Recorded events</h3>
                    <ol class="mt-4 space-y-4 border-l-2 border-slate-100 pl-4">
                        @forelse($track->events as $event)
                            <li class="relative"><span class="absolute -left-[21px] top-1 h-2.5 w-2.5 rounded-full bg-blue-600 ring-4 ring-white"></span><p class="text-xs font-semibold text-slate-900">{{ str_replace('_', ' ', ucfirst($event->event_type)) }}@if($event->to_stage) · {{ $event->to_stage }}@endif @if($event->outcome) · {{ $event->outcome }}@endif</p><p class="mt-1 text-[11px] text-slate-500">{{ $event->actor?->name ?? 'System' }} · {{ $event->created_at?->format('M j, Y g:i A') }}</p>@if($event->note)<p class="mt-1 text-xs text-slate-700">{{ $event->note }}</p>@endif @if(in_array($event->event_type, ['noa_verified', 'ntp_verified'], true))<p class="mt-1 text-[11px] text-slate-600">Reference {{ $event->metadata['reference'] ?? '—' }} · Document #{{ $event->metadata['document_id'] ?? '—' }} v{{ $event->metadata['document_version'] ?? '—' }} · {{ $event->metadata['event_date'] ?? $event->metadata['notice_date'] ?? '—' }}@if($event->metadata['effectivity_date'] ?? null) · Effective {{ $event->metadata['effectivity_date'] }}@endif</p>@endif</li>
                        @empty
                            <li class="text-xs text-slate-500">No history has been recorded.</li>
                        @endforelse
                    </ol>
                </div>
            </div>

            <aside class="space-y-4">
                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="text-sm font-bold text-slate-900">Linked source records</h2>
                    <dl class="mt-3 space-y-3 text-xs">
                        <div><dt class="text-slate-500">Project List</dt><dd class="mt-1 font-semibold text-slate-900">@if($track->project)@if($readOnly)#{{ $track->project->project_id }} · {{ $track->project->project_name }}@else<a class="text-blue-700 hover:underline" href="{{ route('projects.show', $track->project) }}">#{{ $track->project->project_id }} · {{ $track->project->project_name }}</a>@endif @else Not linked @endif</dd></div>
                        <div><dt class="text-slate-500">Bidding</dt><dd class="mt-1 font-semibold text-slate-900">@if($track->bidding)@if($readOnly)#{{ $track->bidding->id }} · {{ $track->bidding->project_code }}@else<a class="text-blue-700 hover:underline" href="{{ route('project.bidding.show', $track->bidding) }}">#{{ $track->bidding->id }} · {{ $track->bidding->project_code }}</a>@endif @else Not linked @endif</dd></div>
                        <div><dt class="text-slate-500">Project List lot / Bidding lot</dt><dd class="mt-1 font-semibold text-slate-900">{{ $track->legacyLot?->lot_name ? 'Legacy #'.$track->legacyLot->lot_id.' · Lot '.$track->legacyLot->lot_name : '—' }} / {{ $track->biddingLot?->lot_no ? 'Bidding #'.$track->biddingLot->id.' · Lot '.$track->biddingLot->lot_no : '—' }}</dd></div>
                        <div><dt class="text-slate-500">Project List operational status</dt><dd class="mt-1 font-semibold text-slate-900">{{ $track->project?->status ?? 'No Project List status' }}</dd></div>
                        @if($track->bidding)<div><dt class="text-slate-500">Bidding status</dt><dd class="mt-1 font-semibold text-slate-900">{{ $track->bidding->status }}</dd></div>@endif
                    </dl>
                </section>

                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="text-sm font-bold text-slate-900">Financial summary</h2>
                    <dl class="mt-3 space-y-3 text-xs">
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Project ABC</dt><dd class="text-right font-semibold tabular-nums text-slate-900">{{ $track->project?->ABC !== null ? '₱'.number_format((float) $track->project->ABC, 2) : '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Bidding ABC</dt><dd class="text-right font-semibold tabular-nums text-slate-900">{{ $track->bidding?->approved_budget_contract_abc !== null ? '₱'.number_format((float) $track->bidding->approved_budget_contract_abc, 2) : '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Contract amount</dt><dd class="text-right font-semibold tabular-nums text-slate-900">{{ $contractAmount !== null ? '₱'.number_format((float) $contractAmount, 2) : '—' }}</dd></div>
                        @if($pplLink?->pplForm)<div><dt class="text-slate-500">Verified MMC PPL source link</dt><dd class="mt-1 font-semibold text-slate-900">PPL Form #{{ $pplLink->ppl_form_id }} · Lot {{ $pplLink->pplForm->lot_number }}</dd><dd class="mt-1 text-[11px] text-slate-500">Financial values and plans remain in the Finance workspace.</dd></div>@else<div><dt class="text-slate-500">MMC PPL link</dt><dd class="mt-1 text-slate-700">No verified project-and-lot source link is available.</dd></div>@endif
                    </dl>
                </section>

                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="text-sm font-bold text-slate-900">Required documents</h2>
                    <p class="mt-1 text-xs text-slate-500">Automatically checked against the Bidding document archive.</p>
                    @if (! $track->bidding)
                        <p class="mt-3 text-xs text-amber-800">Link a Bidding record to check its required documents.</p>
                    @elseif ($documentChecklist->isEmpty())
                        <p class="mt-3 text-xs text-slate-600">No award documents are required at the current lifecycle stage.</p>
                    @else
                        <ul class="mt-3 space-y-3">
                            @foreach ($documentChecklist as $requirement)
                                <li class="flex items-start justify-between gap-3 text-xs">
                                    <div>
                                        <p class="font-medium text-slate-800">{{ $requirement['label'] }}</p>
                                        @if ($requirement['document'])
                                            <a class="mt-1 inline-block text-blue-700 hover:underline" href="{{ route('project.bidding.documents.download', [$track->bidding, $requirement['document']]) }}">{{ $requirement['document']->display_name }}</a>
                                        @endif
                                    </div>
                                    <span class="shrink-0 rounded-full px-2 py-1 font-semibold {{ $requirement['document'] ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">{{ $requirement['document'] ? 'Uploaded' : 'Missing' }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </aside>
        </section>
    </div>
</x-dynamic-component>
