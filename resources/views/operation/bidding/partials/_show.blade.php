@php
    $formatBiddingMoney = static function (mixed $amount): string {
        $parts = explode('.', (string) ($amount ?? '0'), 2);
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $parts[0]);
        return $whole.'.'.str_pad(substr($parts[1] ?? '', 0, 2), 2, '0');
    };
@endphp
<div class="space-y-5">
    @if(session('success'))<div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('success') }}</div>@endif
    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"><div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4"><h2 class="text-sm font-semibold text-slate-900">{{ $project->project_name }}</h2>@include('operation.bidding.partials._status-badge', ['status' => $project->status])</div>
        <dl class="grid grid-cols-1 gap-5 p-5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach(['reference_no' => 'PhilGEPS Reference Number', 'project_code' => 'Project code', 'project_id' => 'Project Number / Project ID', 'procuring_entity' => 'Agency', 'start_date' => 'Project start date', 'end_date' => 'Project end date', 'notice_of_award_date' => 'Award date', 'delivery_period' => 'Delivery period (calendar days)', 'pre_bid_conf' => 'Pre-bid conference', 'date_of_bid_opening' => 'Bid opening'] as $key => $label)<div><dt class="text-xs text-slate-500">{{ $label }}</dt><dd class="mt-1 text-sm font-medium text-slate-800">{{ $project->{$key} instanceof \DateTimeInterface ? $project->{$key}->format('Y-m-d') : ($project->{$key} ?? 'Not provided') }}</dd></div>@endforeach
        </dl>
        <div class="grid grid-cols-1 gap-4 border-t border-slate-100 bg-slate-50 p-5 sm:grid-cols-2"><div><p class="text-xs text-slate-500">Awarded contract amount</p><p class="mt-1 font-mono text-xl font-semibold tabular-nums text-slate-900">PHP {{ $formatBiddingMoney($project->contract_amount) }}</p></div><div><p class="text-xs text-slate-500">Approved Budget for the Contract (ABC)</p><p class="mt-1 font-mono text-xl font-semibold tabular-nums text-slate-900">PHP {{ $formatBiddingMoney($project->approved_budget_contract_abc) }}</p></div></div>
    </section>
    @if(auth()->user()?->hasRole('finance') && $project->status === 'Awarded' && $project->implementationProject)
        @php
            $financeAwardedLots = $project->lots()->where('is_awarded', true)->get(['lot_no'])
                ->sort(fn ($left, $right): int => strnatcmp((string) $left->lot_no, (string) $right->lot_no));
            $financePplLotGroup = $financeAwardedLots->pluck('lot_no')->map(fn ($lotNumber): string => trim((string) $lotNumber))->implode('|');
            $financePplLink = $financePplLotGroup === '' ? null : \\App\\Models\\ProjectFinancialPlan::query()
                ->where('company_id', auth()->user()->currentCompany()?->company_id)
                ->where('project_id', $project->implementationProject->project_id)
                ->where('lot_group_key', $financePplLotGroup)->first();
        @endphp
        @if($financePplLink)
            <a href="{{ route('finance.plans.show', $financePplLink) }}" class="inline-flex rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">View PPL</a>
        @elseif($financePplLotGroup !== '')
            <form method="POST" action="{{ route('finance.projects.ppl.create', $project->implementationProject) }}">@csrf<button type="submit" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Create PPL</button></form>
        @endif
    @endif
    @if(($showAwardReversal ?? true) && $project->status === 'Awarded' && auth()->user()?->hasRole('finance'))
        <form method="POST" action="{{ route($biddingRoutePrefix.'.award-reversal', $project) }}" class="space-y-3 rounded-xl border border-amber-200 bg-amber-50 p-5">
            @csrf
            <h2 class="text-sm font-semibold text-amber-900">Reverse award</h2>
            <p class="text-xs text-amber-800">This changes the procurement status and records the reason. The linked project and its implementation records remain intact.</p>
            <label class="block text-xs font-medium text-amber-900" for="award-reversal-reason">Reason</label>
            <textarea id="award-reversal-reason" name="reason" required minlength="10" maxlength="2000" class="w-full rounded-lg border-amber-200 text-sm" rows="3">{{ old('reason') }}</textarea>
            @error('reason')<p class="text-xs text-red-700">{{ $message }}</p>@enderror
            <button type="submit" class="rounded-lg bg-amber-700 px-4 py-2 text-xs font-semibold text-white hover:bg-amber-800">Record award reversal</button>
        </form>
    @endif
    @if($showLotsAndDocumentControl ?? true)
    @forelse($project->lots as $lot)
        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"><div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 bg-slate-50 px-5 py-3"><h2 class="text-sm font-semibold text-slate-900">Lot {{ $lot->lot_no }}</h2>@if($lot->is_awarded)<span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-800">Awarded</span>@endif</div>
            <div class="space-y-4 p-5"><p class="text-xs text-slate-500">{{ collect([$lot->country, $lot->region, $lot->province, $lot->city_municipality, $lot->barangay])->filter()->implode(' / ') ?: 'Location not provided' }}</p>
                @php($displaySchoolRows = $lot->display_school_rows ?? array_map(fn (string $schoolId): array => ['school_id' => $schoolId, 'school_name' => ''], $lot->school_ids ?? []))
                @if(!empty($displaySchoolRows))
                    <section data-school-display-table data-lot-label="Lot {{ $lot->lot_no }}" class="space-y-3 rounded-lg border border-slate-200">
                        <script type="application/json" data-school-display-rows>{!! json_encode($displaySchoolRows, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
                        <label class="block px-4 pt-4"><span class="sr-only">Search schools in Lot {{ $lot->lot_no }} by School ID or name</span><input type="search" data-school-display-search placeholder="Search School ID or name" class="w-full rounded-lg border-slate-200 py-2 text-sm focus:border-blue-500 focus:ring-blue-500 sm:max-w-sm"></label>
                        <div class="overflow-x-auto"><table class="w-full min-w-[520px] divide-y divide-slate-100 text-left text-sm"><thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500"><tr><th scope="col" class="px-4 py-3">Lot</th><th scope="col" class="px-4 py-3">School ID</th><th scope="col" class="px-4 py-3">School Name</th></tr></thead><tbody data-school-display-body class="divide-y divide-slate-100 bg-white">@foreach(array_slice($displaySchoolRows, 0, 5) as $schoolRow)<tr><td class="px-4 py-3">Lot {{ $lot->lot_no }}</td><td class="px-4 py-3 font-medium text-slate-800">{{ $schoolRow['school_id'] }}</td><td class="px-4 py-3 text-slate-600">{{ $schoolRow['school_name'] ?: 'Name not found in School Master' }}</td></tr>@endforeach</tbody></table></div>
                        <div data-school-display-pagination @if(count($displaySchoolRows) <= 5) hidden @endif class="flex items-center justify-between gap-3 px-4 pb-3 text-xs text-slate-500"><span data-school-display-page>Showing 1–{{ min(5, count($displaySchoolRows)) }} of {{ count($displaySchoolRows) }}</span><div class="flex gap-2"><button type="button" data-school-display-action="prev" disabled class="rounded-lg border border-slate-200 px-3 py-1.5 disabled:opacity-40">Previous</button><button type="button" data-school-display-action="next" class="rounded-lg border border-slate-200 px-3 py-1.5 disabled:opacity-40">Next</button></div></div>
                    </section>
                @endif
                @if($lot->delivery_address)<p class="rounded-lg bg-amber-50 p-3 text-xs text-amber-900">Existing lot delivery address: {{ $lot->delivery_address }}</p>@endif
                @foreach($lot->addresses as $address)
                    <div class="space-y-3 rounded-lg border border-slate-200 border-l-4 border-l-blue-200 p-4"><h3 class="text-sm font-semibold text-slate-800">{{ $address->delivery_address ?? $address->delivery_address_otherInformation ?? 'Delivery address not provided' }}</h3>
                        @forelse($address->keystages as $stage)<section class="space-y-2"><h4 class="text-xs font-semibold text-slate-600">{{ $stage->name ?? 'Legacy stage' }}</h4>@include('operation.bidding.partials._show_items', ['displayItems' => $stage->items])</section>@empty<p class="text-xs text-slate-500">No key stages added.</p>@endforelse
                    </div>
                @endforeach
                @if($lot->legacyItems->isNotEmpty())<section class="space-y-2"><h3 class="text-xs font-semibold text-amber-800">Existing items without an address or key stage</h3>@include('operation.bidding.partials._show_items', ['displayItems' => $lot->legacyItems])</section>@endif
                @if($lot->addresses->isEmpty() && $lot->legacyItems->isEmpty() && empty($displaySchoolRows))<p class="text-sm text-slate-500">No school IDs or items added.</p>@endif
            </div>
        </section>
    @empty<p class="rounded-xl border border-slate-200 bg-white p-5 text-sm text-slate-500">No lots added.</p>@endforelse
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><h2 class="text-sm font-semibold text-slate-900">Document control</h2><dl class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">@foreach(['prepared_by' => 'Prepared by', 'prepared_date' => 'Prepared date', 'verified_by' => 'Verified by'] as $key => $label)<div><dt class="text-xs text-slate-500">{{ $label }}</dt><dd class="mt-1 text-sm text-slate-700">{{ $project->{$key} instanceof \DateTimeInterface ? $project->{$key}->format('Y-m-d') : ($project->{$key} ?? 'Not provided') }}</dd></div>@endforeach</dl>@if($project->notes_special_condition)<p class="mt-4 whitespace-pre-wrap border-t border-slate-100 pt-4 text-sm text-slate-600">{{ $project->notes_special_condition }}</p>@endif</section>
    @endif
</div>
