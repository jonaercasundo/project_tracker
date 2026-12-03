@php
    $isProject = $recordType === 'project';
    $fields = $isProject
        ? [
            'PhilGEPS Reference Number' => $record->ref_no,
            'Project code' => $record->project_code,
            'Project Number / Project ID' => $record->project_id,
            'Agency' => $record->agency,
            'Project start date' => $record->start_date,
            'Project end date' => $record->end_date,
            'Award date' => $record->notice_of_award_date,
            'Delivery period (calendar days)' => null,
            'Pre-bid conference' => null,
            'Bid opening' => null,
        ]
        : [
            'PhilGEPS Reference Number' => $record->reference_no,
            'Project code' => $record->project_code,
            'Project Number / Project ID' => $record->project_id,
            'Agency' => $record->procuring_entity,
            'Project start date' => $record->start_date,
            'Project end date' => $record->end_date,
            'Award date' => $record->notice_of_award_date,
            'Delivery period (calendar days)' => $record->delivery_period,
            'Pre-bid conference' => $record->pre_bid_conf,
            'Bid opening' => $record->date_of_bid_opening,
        ];
    $contractAmount = $record->contract_amount;
    $approvedBudget = $isProject ? $record->ABC : $record->approved_budget_contract_abc;
@endphp

<section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
        <h2 class="text-sm font-semibold text-slate-900">{{ $record->project_name }}</h2>
        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-600">{{ $record->status ?: 'Not provided' }}</span>
    </div>
    <dl class="grid grid-cols-1 gap-5 p-5 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($fields as $label => $value)
            <div>
                <dt class="text-xs text-slate-500">{{ $label }}</dt>
                <dd class="mt-1 text-sm font-medium text-slate-800">{{ $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : ($value ?? 'Not provided') }}</dd>
            </div>
        @endforeach
    </dl>
    <div class="grid grid-cols-1 gap-4 border-t border-slate-100 bg-slate-50 p-5 sm:grid-cols-2">
        <div>
            <p class="text-xs text-slate-500">Awarded contract amount</p>
            <p class="mt-1 font-mono text-xl font-semibold tabular-nums text-slate-900">PHP {{ number_format((float) $contractAmount, 2) }}</p>
        </div>
        <div>
            <p class="text-xs text-slate-500">Approved Budget for the Contract (ABC)</p>
            <p class="mt-1 font-mono text-xl font-semibold tabular-nums text-slate-900">PHP {{ number_format((float) $approvedBudget, 2) }}</p>
        </div>
    </div>
</section>
