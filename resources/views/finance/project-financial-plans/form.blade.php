<x-finance_app-layout>
    @php
        $values = old('inputs', $inputValues ?? $defaultInputs);
        $rates = old('assumptions', $assumptionValues ?? $defaultAssumptions);
        $existingAdditionalCosts = old('cost_items', $additionalCostItems ?? []);
        $expenseCategories = [
            'factory_cost' => 'Factory Cost',
            'shipping_cost' => 'Shipping Cost',
            'warehouse_cost' => 'Warehouse Cost',
            'pf_cost' => 'PF Cost',
            'operational_expenses' => 'Operational Expenses',
            'tax' => 'Tax',
            'other_expenses' => 'Other Expenses',
        ];
        $isEditing = isset($plan);
        $contractAmountIsLocked = isset($plan) && $plan->lot_group_key !== null;
        $salesVatRate = (float) ($values['sales_vat_rate'] ?? '0.12');
        $contractLotReports = $contractLotReports ?? collect();
        $hasContractLotReports = $contractLotReports->isNotEmpty();
        $lotRevenueInputs = $values['lot_revenues'] ?? [];
        $globalDiscountPercent = isset($values['bid_discount_percent'])
            ? $values['bid_discount_percent']
            : (is_numeric($values['bid_discount'] ?? null) ? number_format((float) $values['bid_discount'] * 100, 2, '.', '') : '');
        $defaultRevenueDisplay = $hasContractLotReports ? 'per_contract' : 'per_lot';
        $revenueSourceForm = $contractLotReports->firstWhere('has_source', true);
        $revenueBidding = $selectedBidding ?? $plan->bidding ?? null;
        $revenueProjectCode = $revenueSourceForm['project_code'] ?? $revenueBidding?->project_code ?? $plan->project?->project_code ?? $plan->pplForm?->project_code ?? '—';
        $revenueItbNumber = $revenueSourceForm['project_id_no'] ?? $revenueBidding?->project_id ?? $revenueBidding?->reference_no ?? $plan->project?->ref_no ?? '—';
        $revenueProjectTitle = $revenueSourceForm['project_title'] ?? $revenueBidding?->project_name ?? $plan->project?->project_name ?? $plan->pplForm?->project_title ?? $plan->name ?? '—';
        $inputFields = [
            'contract_amount' => ['Contract Amount (incl. VAT)', 'money'],
            'bid_discount' => ['LCB Discount (%)', 'rate'],
            'abc' => ['Approved Budget for the Contract (ABC)', 'money'],
            'factory_cost' => ['Factory Cost (PHP)', 'money'],
            'pf1_rate' => ['PF1 rate', 'rate'],
            'pf2_rate' => ['PF2 rate', 'rate'],
            'pf3_rate' => ['PF3 rate', 'rate'],
            'll_commission_rate' => ['LL commission rate', 'rate'],
            'interest_dst_rate' => ['Working capital interest & DST rate', 'rate'],
            'shipping_containers' => ['Shipping / Brokerage container count', 'whole'],
            'rate_per_container' => ['Shipping / Brokerage rate per container (PHP)', 'money'],
            'logistics_rate' => ['Logistics (Door to Door) rate against ABC', 'rate'],
            'warehouse_area' => ['Warehouse Rental area (sqm)', 'number'],
            'warehouse_rent_per_sqm' => ['Warehouse Rental monthly rent per sqm (PHP)', 'money'],
            'warehouse_months' => ['Warehouse Rental months', 'whole'],
            'other_expenses_rate' => ['Other expenses rate against contract', 'rate'],
            'manpower_rate' => ['Manpower rate against ABC', 'rate'],
            'assembly_rate' => ['Assembly / Service Center rate against ABC', 'rate'],
            'rd_rate' => ['R&D rate against ABC', 'rate'],
            'facilitation_rate' => ['Facilitation rate against ABC', 'rate'],
            'tax_lawyer_rate' => ['Tax lawyer allowance rate against net sales', 'rate'],
            'opex_rate' => ['OPEX rate against net sales', 'rate'],
            'income_tax_rate' => ['Income tax provision rate against net sales', 'rate'],
            'incentive_rate' => ['Incentive rate against net profit', 'rate'],
            'importation_vat_rate' => ['Importation VAT rate against factory cost', 'rate'],
        ];
        $assumptionFields = [
            'municipal_first_rate' => 'Municipal tax rate on first ₱400,000',
            'municipal_excess_rate' => 'Municipal tax rate above ₱400,000',
            'rrdm_rate' => 'RRDM rate',
            'bondable_rate' => 'Bondable amount rate against contract',
            'bond_premium_rate' => 'Performance bond premium rate',
            'bond_dst_rate' => 'Bond documentary stamp tax rate',
            'bond_lgt_rate' => 'Bond local government tax rate',
            'bond_notarial_fee' => 'Bond notarial fee per lot (PHP)',
            'bond_service_fee' => 'Bond service fee per lot (PHP)',
            'marine_premium_rate' => 'Marine cargo premium rate',
            'marine_dst_rate' => 'Marine cargo DST rate',
            'marine_lgt_rate' => 'Marine cargo local government tax rate',
            'fire_premium_rate' => 'Fire premium rate',
            'fire_dst_rate' => 'Fire DST rate',
            'fire_tax_rate' => 'Fire tax rate',
            'fire_lgt_rate' => 'Fire local government tax rate',
            'inland_premium_rate' => 'Inland marine premium rate',
            'inland_dst_rate' => 'Inland marine DST rate',
            'inland_lgt_rate' => 'Inland marine local government tax rate',
        ];
        $financialFieldGroups = [
            [
                'key' => 'factory_cost',
                'title' => 'Factory Cost',
                'input_keys' => ['factory_cost'],
                'assumption_keys' => [],
            ],
            [
                'key' => 'shipping_cost',
                'title' => 'Shipping Cost',
                'input_keys' => ['shipping_containers', 'rate_per_container', 'logistics_rate'],
                'assumption_keys' => [],
            ],
            [
                'key' => 'warehouse_cost',
                'title' => 'Warehouse Cost',
                'input_keys' => ['warehouse_area', 'warehouse_rent_per_sqm', 'warehouse_months'],
                'assumption_keys' => [],
            ],
            [
                'key' => 'pf_cost',
                'title' => 'PF Cost',
                'input_keys' => ['pf1_rate', 'pf2_rate', 'pf3_rate', 'll_commission_rate', 'interest_dst_rate'],
                'assumption_keys' => [],
            ],
            [
                'key' => 'operational_expenses',
                'title' => 'Operational Expenses',
                'input_keys' => ['manpower_rate', 'assembly_rate', 'rd_rate', 'facilitation_rate', 'opex_rate'],
                'assumption_keys' => [],
            ],
            [
                'key' => 'tax',
                'title' => 'Tax',
                'input_keys' => ['tax_lawyer_rate', 'income_tax_rate', 'importation_vat_rate'],
                'assumption_keys' => ['municipal_first_rate', 'municipal_excess_rate', 'rrdm_rate'],
            ],
            [
                'key' => 'other_expenses',
                'title' => 'Other Expenses',
                'input_keys' => ['other_expenses_rate', 'incentive_rate'],
                'assumption_keys' => ['bondable_rate', 'bond_premium_rate', 'bond_dst_rate', 'bond_lgt_rate', 'bond_notarial_fee', 'bond_service_fee', 'marine_premium_rate', 'marine_dst_rate', 'marine_lgt_rate', 'fire_premium_rate', 'fire_dst_rate', 'fire_tax_rate', 'fire_lgt_rate', 'inland_premium_rate', 'inland_dst_rate', 'inland_lgt_rate'],
            ],
        ];
        $costOfSalesRows = [
            ['label' => 'Cost of Goods', 'cost_key' => 'factory_cost', 'input_keys' => ['factory_cost'], 'basis' => 'Factory cost'],
            ['label' => 'PF1', 'cost_key' => 'pf1', 'input_keys' => ['pf1_rate'], 'basis' => 'of contract amount'],
            ['label' => 'Logistics (Door to Door)', 'cost_key' => 'logistics', 'input_keys' => ['logistics_rate'], 'basis' => 'of ABC'],
            ['label' => 'Shipping / Brokerage', 'cost_key' => 'shipping_brokerage', 'input_keys' => ['shipping_containers', 'rate_per_container'], 'basis' => 'as per below rates'],
            ['label' => 'Interest & DST for working capital', 'cost_key' => 'interest_dst_working_capital', 'input_keys' => ['interest_dst_rate'], 'basis' => 'of net sales'],
            ['label' => 'R&D (samples, courier cost)', 'cost_key' => 'research_and_development', 'input_keys' => ['rd_rate'], 'basis' => 'of ABC'],
            ['label' => 'PF2', 'cost_key' => 'pf2', 'input_keys' => ['pf2_rate'], 'basis' => 'of contract amount'],
            ['label' => 'Warehouse Rental', 'cost_key' => 'warehouse_rental', 'input_keys' => ['warehouse_area', 'warehouse_rent_per_sqm', 'warehouse_months'], 'basis' => 'as per below rates'],
            ['label' => 'Business Permit / Municipal Tax', 'cost_key' => 'municipal_tax', 'assumption_keys' => ['municipal_first_rate', 'municipal_excess_rate', 'rrdm_rate'], 'basis' => 'as per below rates'],
            ['label' => 'PF3', 'cost_key' => 'pf3', 'input_keys' => ['pf3_rate'], 'basis' => 'of contract amount'],
            ['label' => 'Manpower / others', 'cost_key' => 'manpower', 'input_keys' => ['manpower_rate'], 'basis' => 'of ABC'],
            ['label' => 'Facilitation', 'cost_key' => 'facilitation', 'input_keys' => ['facilitation_rate'], 'basis' => 'of ABC'],
            ['label' => 'LL Com', 'cost_key' => 'll_commission', 'input_keys' => ['ll_commission_rate'], 'basis' => 'of COGS'],
            ['label' => 'Performance Bond', 'cost_key' => 'performance_bond', 'assumption_keys' => ['bondable_rate', 'bond_premium_rate', 'bond_dst_rate', 'bond_lgt_rate', 'bond_notarial_fee', 'bond_service_fee'], 'basis' => 'as per below rates'],
            ['label' => 'Goods Insurance', 'cost_key' => 'goods_insurance', 'assumption_keys' => ['marine_premium_rate', 'marine_dst_rate', 'marine_lgt_rate', 'fire_premium_rate', 'fire_dst_rate', 'fire_tax_rate', 'fire_lgt_rate', 'inland_premium_rate', 'inland_dst_rate', 'inland_lgt_rate'], 'basis' => 'as per below rates'],
            ['label' => 'Assembly / Service Center', 'cost_key' => 'assembly_service_center', 'input_keys' => ['assembly_rate'], 'basis' => 'of ABC'],
            ['label' => 'Other Expenses (bid docs, notarial fee, etc.)', 'cost_key' => 'other_expenses', 'input_keys' => ['other_expenses_rate'], 'basis' => 'of contract amount'],
            ['label' => 'Tax and profitability assumptions', 'cost_key' => null, 'input_keys' => ['tax_lawyer_rate', 'income_tax_rate', 'importation_vat_rate', 'opex_rate', 'incentive_rate'], 'basis' => 'rates for PPL calculation'],
        ];
        $savedCalculationResults = $plan?->latestVersion?->calculation_results ?? [];
    @endphp

    <div class="mx-auto max-w-6xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <div class="flex flex-col gap-3 border-b border-slate-200 pb-5 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-700">Project finance · draft</p>
                <h1 class="mt-2 text-2xl font-semibold tracking-tight text-slate-950">{{ $isEditing ? 'Revise financial draft' : 'New financial draft' }}</h1>
                <p class="mt-1 text-sm text-slate-500">A save creates a preserved version. Drafts do not change project implementation status.</p>
            </div>
            <a href="{{ $isEditing ? route('finance.plans.show', $plan) : route('finance.plans.index') }}" class="text-sm font-semibold text-slate-600 hover:text-slate-950">Cancel</a>
        </div>

        @if ($errors->any())
            <div role="alert" class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                <p class="font-semibold">Check the highlighted financial plan fields.</p>
                <ul class="mt-2 list-inside list-disc space-y-1">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <form id="financial-plan-form" method="POST" action="{{ $isEditing ? route('finance.plans.update', $plan) : route('finance.plans.store') }}" class="space-y-6">
            @csrf
            @if ($isEditing) @method('PUT') @endif
            @isset($selectedBidding)
                <input type="hidden" name="project_information_id" value="{{ $selectedBidding->getKey() }}">
            @endisset

            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="mb-5 flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold text-slate-950">Plan record</h2>
                        <p class="mt-1 text-sm text-slate-500">Project-linked plans inherit their project and awarded lot group. Standalone drafts are for pre-award work.</p>
                    </div>
                    @if ($isEditing)<span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800">Next version: {{ (int) $plan->versions()->max('version_number') + 1 }}</span>@endif
                </div>
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="name" class="mb-1.5 block text-sm font-medium text-slate-700">Plan name <span class="text-rose-600">*</span></label>
                        <input id="name" name="name" required maxlength="255" value="{{ old('name', $plan->name ?? '') }}" class="w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-700 focus:ring-emerald-700">
                        @error('name')<p class="mt-1 text-sm text-rose-700">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="change_summary" class="mb-1.5 block text-sm font-medium text-slate-700">Version note</label>
                        <input id="change_summary" name="change_summary" maxlength="255" value="{{ old('change_summary') }}" placeholder="What changed in this draft?" class="w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-700 focus:ring-emerald-700">
                    </div>
                </div>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="mb-5">
                    <h2 class="text-base font-semibold text-slate-950">Revenue and contract</h2>
                    <p class="mt-1 text-sm text-slate-500">@if ($hasContractLotReports)Enter each lot’s ABC and LCB discount percentage. Add a confirmed contract amount when you have one; otherwise the amount is calculated from ABC and the discount.@else Enter the ABC and LCB discount percentage to estimate the contract amount, output VAT, and net sales.@endif</p>
                </div>
                @if (! $hasContractLotReports)
                    <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="input-abc" class="mb-1.5 block text-sm font-medium text-slate-700">{{ $inputFields['abc'][0] }} <span class="text-rose-600">*</span></label>
                        <input id="input-abc" name="inputs[abc]" type="number" step="0.01" min="0" required value="{{ $values['abc'] ?? '' }}" @readonly($contractAmountIsLocked) class="w-full rounded-lg border-slate-300 text-sm tabular-nums shadow-sm focus:border-emerald-700 focus:ring-emerald-700">
                        @error('inputs.abc')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="input-bid_discount" class="mb-1.5 block text-sm font-medium text-slate-700">{{ $inputFields['bid_discount'][0] }}</label>
                        <div class="flex items-center rounded-lg border border-slate-300 shadow-sm focus-within:border-emerald-700 focus-within:ring-1 focus-within:ring-emerald-700"><input id="input-bid_discount" name="inputs[bid_discount_percent]" type="number" step="0.01" min="0" max="100" value="{{ $globalDiscountPercent }}" class="w-full rounded-lg border-0 text-sm tabular-nums shadow-none focus:ring-0"><span class="pr-3 text-sm text-slate-500">%</span></div>
                        @error('inputs.bid_discount_percent')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                    </div>
                </div>
                @else
                    <input id="input-abc" name="inputs[abc]" type="hidden" value="{{ $values['abc'] ?? '' }}">
                    <input id="input-bid_discount" name="inputs[bid_discount_percent]" type="hidden" value="{{ $globalDiscountPercent }}">
                @endif
                <div class="mt-5 flex flex-wrap items-end justify-between gap-3">
                    <div @if (! $hasContractLotReports) hidden @endif>
                        <label for="revenue-display-mode" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-600">Display</label>
                        <select id="revenue-display-mode" class="rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-700 focus:ring-emerald-700"><option value="per_contract" @selected($defaultRevenueDisplay === 'per_contract')>Per contract · all lots</option><option value="per_lot" @selected($defaultRevenueDisplay === 'per_lot')>Per lot</option></select>
                    </div>
                    <div id="revenue-lot-picker-wrap" @if (! $hasContractLotReports) hidden @endif>
                        <label for="revenue-lot-picker" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-600">Selected lot</label>
                        <select id="revenue-lot-picker" class="rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-700 focus:ring-emerald-700">@foreach ($contractLotReports as $lotReport)<option value="{{ $lotReport['lot_number'] }}">Lot {{ $lotReport['lot_number'] }}</option>@endforeach</select>
                    </div>
                </div>
                <div class="mt-3 overflow-x-auto rounded-lg border border-slate-300 shadow-sm">
                    <table class="w-full min-w-[760px] border-collapse text-xs tabular-nums" aria-label="Excel style revenue and contract breakdown">
                        <tbody>
                            <tr class="bg-sky-700 text-left font-bold uppercase text-white"><th class="w-52 px-3 py-1.5">Project code</th><td colspan="{{ 1 + $contractLotReports->count() }}" class="px-3 py-1.5 text-amber-300">{{ $revenueProjectCode }}</td></tr>
                            <tr class="bg-sky-700 text-left font-bold uppercase text-white"><th class="px-3 py-1.5">ITB No.</th><td colspan="{{ 1 + $contractLotReports->count() }}" class="px-3 py-1.5 font-normal normal-case">{{ $revenueItbNumber }}</td></tr>
                            <tr class="bg-sky-700 text-left font-bold uppercase text-white"><th class="px-3 py-1.5">Project title</th><td colspan="{{ 1 + $contractLotReports->count() }}" class="max-w-0 truncate px-3 py-1.5 font-normal normal-case" title="{{ $revenueProjectTitle }}">{{ $revenueProjectTitle }}</td></tr>
                            <tr class="bg-blue-950 text-white"><th class="px-3 py-2 text-left font-bold uppercase">LOT #</th><th class="min-w-24 px-3 py-2 text-right font-bold" data-total-column>TOTAL</th>@foreach ($contractLotReports as $lotReport)<th data-lot-column="{{ $lotReport['lot_number'] }}" class="min-w-28 px-3 py-2 text-right font-bold">{{ $lotReport['lot_number'] }}</th>@endforeach</tr>
                            <tr class="bg-blue-600 text-white"><th colspan="{{ 2 + $contractLotReports->count() }}" class="px-3 py-1.5 text-left font-bold uppercase">Revenue</th></tr>
                            <tr class="bg-white"><th class="border-b border-slate-300 px-3 py-1.5 text-left font-medium">ABC (Approved Budget for the Contract)</th><td data-total-column id="revenue-total-abc" class="border-b border-slate-300 px-3 py-1.5 text-right font-bold"></td>@foreach ($contractLotReports as $lotReport)@php($lotNumber = (string) $lotReport['lot_number'])<td data-lot-column="{{ $lotReport['lot_number'] }}" class="border-b border-slate-300 px-3 py-1.5 text-right"><input name="inputs[lot_revenues][{{ $lotNumber }}][abc]" data-lot-revenue="abc" data-lot-number="{{ $lotNumber }}" type="number" step="0.01" min="0" required aria-label="Lot {{ $lotNumber }} ABC" value="{{ $lotRevenueInputs[$lotNumber]['abc'] ?? $lotReport['abc'] }}" class="w-36 rounded border-slate-300 px-2 py-1 text-right font-bold tabular-nums shadow-sm focus:border-emerald-700 focus:ring-emerald-700"></td>@endforeach</tr>
                            <tr class="bg-white"><th class="border-b border-slate-300 px-3 py-1.5 pl-6 text-left font-medium">Less: LCB Discount</th><td data-total-column id="revenue-total-discount-rate" class="border-b border-slate-300 px-3 py-1.5 text-right font-semibold"></td>@foreach ($contractLotReports as $lotReport)@php($lotNumber = (string) $lotReport['lot_number'])@php($savedLotDiscount = $lotRevenueInputs[$lotNumber]['bid_discount_percent'] ?? (is_numeric($lotRevenueInputs[$lotNumber]['bid_discount'] ?? null) ? (float) $lotRevenueInputs[$lotNumber]['bid_discount'] * 100 : (float) $lotReport['discount_rate'] * 100))@php($savedLotDiscount = number_format((float) $savedLotDiscount, 2, '.', ''))<td data-lot-column="{{ $lotReport['lot_number'] }}" data-lot-value="discount" data-lot-number="{{ $lotNumber }}" class="border-b border-slate-300 px-3 py-1.5 text-right"><label class="sr-only" for="lot-discount-{{ $loop->index }}">Lot {{ $lotNumber }} LCB Discount</label><span class="inline-flex items-center gap-1"><input id="lot-discount-{{ $loop->index }}" name="inputs[lot_revenues][{{ $lotNumber }}][bid_discount_percent]" data-lot-revenue="discount" data-lot-number="{{ $lotNumber }}" type="number" step="0.01" min="0" max="100" required aria-label="Lot {{ $lotNumber }} LCB Discount percentage" value="{{ $savedLotDiscount }}" class="w-20 rounded border-slate-300 px-2 py-1 text-right tabular-nums shadow-sm focus:border-emerald-700 focus:ring-emerald-700"><span class="text-slate-500">%</span></span></td>@endforeach</tr>
                            <tr class="bg-white"><th class="border-b border-slate-300 px-3 py-1.5 pl-6 text-left font-medium">Confirmed Contract Amount (optional)</th><td data-total-column class="border-b border-slate-300 px-3 py-1.5 text-right text-slate-400">—</td>@foreach ($contractLotReports as $lotReport)@php($lotNumber = (string) $lotReport['lot_number'])<td data-lot-column="{{ $lotReport['lot_number'] }}" class="border-b border-slate-300 px-3 py-1.5 text-right"><input name="inputs[lot_revenues][{{ $lotNumber }}][confirmed_contract_amount]" data-lot-revenue="confirmed-contract" data-lot-number="{{ $lotNumber }}" type="number" step="0.01" min="0" aria-label="Lot {{ $lotNumber }} confirmed contract amount, optional" value="{{ $lotRevenueInputs[$lotNumber]['confirmed_contract_amount'] ?? '' }}" class="w-36 rounded border-slate-300 px-2 py-1 text-right tabular-nums shadow-sm focus:border-emerald-700 focus:ring-emerald-700"></td>@endforeach</tr>
                            <tr class="bg-sky-100"><th class="border-b border-slate-300 px-3 py-1.5 text-left font-bold">Contract Amount (incl. <span id="revenue-contract-vat-label">{{ number_format($salesVatRate * 100, 2) }}%</span> VAT)</th><td data-total-column id="revenue-total-contract" class="border-b border-slate-300 px-3 py-1.5 text-right font-bold text-sky-950"></td>@foreach ($contractLotReports as $lotReport)<td data-lot-column="{{ $lotReport['lot_number'] }}" data-lot-value="contract" data-lot-number="{{ $lotReport['lot_number'] }}" data-source="{{ $lotReport['has_source'] ? 'true' : 'false' }}" data-contract-value="{{ $lotReport['contract_amount'] }}" class="border-b border-slate-300 px-3 py-1.5 text-right font-bold text-sky-950">@if ($lotReport['has_source'])&#8369;{{ number_format($lotReport['contract_amount'], 2) }}@else—@endif</td>@endforeach</tr>
                            <tr class="bg-white"><th class="border-b border-slate-300 px-3 py-1.5 pl-6 text-left font-medium">Less: Output VAT (<span id="revenue-vat-label">{{ number_format($salesVatRate * 100, 2) }}%</span>)</th><td data-total-column id="revenue-total-vat" class="border-b border-slate-300 px-3 py-1.5 text-right"></td>@foreach ($contractLotReports as $lotReport)<td data-lot-column="{{ $lotReport['lot_number'] }}" data-lot-value="vat" data-lot-number="{{ $lotReport['lot_number'] }}" data-source="{{ $lotReport['has_source'] ? 'true' : 'false' }}" data-contract-value="{{ $lotReport['contract_amount'] }}" class="border-b border-slate-300 px-3 py-1.5 text-right">@if ($lotReport['has_source'])&#8369;{{ number_format($lotReport['output_vat'], 2) }}@else—@endif</td>@endforeach</tr>
                            <tr class="bg-blue-950 font-bold text-white"><th class="px-3 py-1.5 text-left">NET SALES</th><td data-total-column id="revenue-total-net-sales" class="px-3 py-1.5 text-right"></td>@foreach ($contractLotReports as $lotReport)<td data-lot-column="{{ $lotReport['lot_number'] }}" data-lot-value="net" data-lot-number="{{ $lotReport['lot_number'] }}" data-source="{{ $lotReport['has_source'] ? 'true' : 'false' }}" data-contract-value="{{ $lotReport['contract_amount'] }}" class="px-3 py-1.5 text-right">@if ($lotReport['has_source'])&#8369;{{ number_format($lotReport['net_sales'], 2) }}@else—@endif</td>@endforeach</tr>
                        </tbody>
                    </table>
                </div>
                <input id="input-contract_amount" name="inputs[contract_amount]" type="hidden" value="{{ $values['contract_amount'] ?? '' }}">
                @error('inputs.contract_amount')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-slate-500">VAT is calculated from the VAT-inclusive contract amount.</p>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="submit" @if ($isEditing) formaction="{{ route('finance.plans.revenue.update', $plan) }}" formnovalidate @endif class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-800 focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:ring-offset-2">{{ $isEditing ? 'Save revenue only' : 'Save financial draft' }}</button>
                        <button type="button" id="toggle-vat-settings" aria-expanded="false" aria-controls="vat-settings" class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                            <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8.5a3.5 3.5 0 1 0 0 7 3.5 3.5 0 0 0 0-7Z"/><path stroke-linecap="round" stroke-linejoin="round" d="m19.4 15 .1.1a1.8 1.8 0 0 1-2.5 2.5l-.1-.1a1.8 1.8 0 0 0-3.1 1.3v.2a1.8 1.8 0 0 1-3.6 0v-.2a1.8 1.8 0 0 0-3.1-1.3l-.1.1a1.8 1.8 0 0 1-2.5-2.5l.1-.1a1.8 1.8 0 0 0-1.3-3.1h-.2a1.8 1.8 0 0 1 0-3.6h.2a1.8 1.8 0 0 0 1.3-3.1l-.1-.1a1.8 1.8 0 0 1 2.5-2.5l.1.1a1.8 1.8 0 0 0 3.1-1.3v-.2a1.8 1.8 0 0 1 3.6 0v.2a1.8 1.8 0 0 0 3.1 1.3l.1-.1a1.8 1.8 0 0 1 2.5 2.5l-.1.1a1.8 1.8 0 0 0 1.3 3.1h.2a1.8 1.8 0 0 1 0 3.6h-.2a1.8 1.8 0 0 0-1.3 3.1Z"/></svg>
                            VAT settings
                        </button>
                        <div id="vat-settings" hidden class="mt-2 w-full rounded-lg border border-slate-200 bg-slate-50 p-3 sm:w-64">
                            <label for="sales-vat-percent" class="mb-1.5 block text-sm font-medium text-slate-700">VAT percentage</label>
                            <div class="relative"><input id="sales-vat-percent" type="number" min="0" max="100" step="0.01" value="{{ number_format($salesVatRate * 100, 2, '.', '') }}" class="w-full rounded-lg border-slate-300 pr-8 text-sm tabular-nums shadow-sm focus:border-emerald-700 focus:ring-emerald-700"><span class="absolute inset-y-0 right-3 flex items-center text-sm text-slate-500">%</span></div>
                        </div>
                    </div>
                    <input id="input-sales-vat-rate" name="inputs[sales_vat_rate]" type="hidden" value="{{ $salesVatRate }}">
                </div>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="mb-4">
                    <h2 class="text-base font-semibold uppercase text-slate-950">Cost of Sales</h2>
                    <p class="mt-1 text-sm text-slate-500">Enter the project PPL rates and amounts in the input column. Percentage rates use fractions (0.05 means 5%). Saved calculation amounts are shown by lot.</p>
                </div>
                <div class="overflow-x-auto rounded-lg border border-slate-300">
                    <table class="min-w-full border-collapse text-sm">
                        <thead>
                            <tr class="bg-sky-700 text-left font-bold uppercase text-white">
                                <th class="min-w-64 px-3 py-2">Cost of Sales</th>
                                <th class="min-w-72 px-3 py-2">Rate / Inputs</th>
                                <th class="min-w-40 px-3 py-2">Basis</th>
                                <th class="min-w-36 px-3 py-2 text-right">Total</th>
                                @foreach ($contractLotReports as $lotReport)
                                    <th class="min-w-36 px-3 py-2 text-right">Lot {{ $lotReport['lot_number'] }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($costOfSalesRows as $row)
                                @php($costKey = $row['cost_key'] ?? null)
                                @php($totalCost = $costKey ? ($savedCalculationResults['costs'][$costKey] ?? ($costKey === 'factory_cost' ? ($savedCalculationResults['factory_cost'] ?? null) : null)) : null)
                                <tr class="border-t border-slate-200 odd:bg-white even:bg-slate-50">
                                    <th class="px-3 py-2 text-left font-medium text-slate-900">{{ $row['label'] }}</th>
                                    <td class="px-3 py-2">
                                        <div class="grid gap-2 sm:grid-cols-2">
                                            @foreach ($row['input_keys'] ?? [] as $key)
                                                @php($type = $inputFields[$key][1])
                                                @php($step = $type === 'rate' ? '0.000001' : ($type === 'whole' ? '1' : '0.01'))
                                                <div>
                                                    <label for="input-{{ $key }}" class="mb-1 block text-xs text-slate-600">{{ $inputFields[$key][0] }} @if(! in_array($key, ['bid_discount', 'contract_amount'], true))<span class="text-rose-600">*</span>@endif</label>
                                                    <input id="input-{{ $key }}" name="inputs[{{ $key }}]" type="number" step="{{ $step }}" min="0" @required(! in_array($key, ['bid_discount', 'contract_amount'], true)) value="{{ $values[$key] ?? '' }}" @readonly(isset($plan) && $plan->lot_group_key !== null && in_array($key, ['contract_amount', 'abc'], true)) class="w-full rounded border-slate-300 px-2 py-1.5 text-sm tabular-nums shadow-sm focus:border-emerald-700 focus:ring-emerald-700">
                                                    @error('inputs.'.$key)<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                                                </div>
                                            @endforeach
                                            @foreach ($row['assumption_keys'] ?? [] as $key)
                                                @php($wholeValue = in_array($key, ['bond_notarial_fee', 'bond_service_fee'], true))
                                                <div>
                                                    <label for="assumption-{{ $key }}" class="mb-1 block text-xs text-slate-600">{{ $assumptionFields[$key] }}</label>
                                                    <input id="assumption-{{ $key }}" name="assumptions[{{ $key }}]" type="number" min="0" step="{{ $wholeValue ? '0.01' : '0.000001' }}" value="{{ $rates[$key] ?? '' }}" class="w-full rounded border-slate-300 px-2 py-1.5 text-sm tabular-nums shadow-sm focus:border-emerald-700 focus:ring-emerald-700">
                                                    @error('assumptions.'.$key)<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                                                </div>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td class="px-3 py-2 text-slate-600">{{ $row['basis'] }}</td>
                                    @php($totalNetSales = $savedCalculationResults['net_sales'] ?? null)
                                    <td class="px-3 py-2 text-right font-semibold tabular-nums">
                                        @if (is_numeric($totalCost))
                                            ₱{{ number_format((float) $totalCost, 2) }}
                                            @if (is_numeric($totalNetSales) && (float) $totalNetSales !== 0.0)<span class="block text-xs font-normal text-slate-500">{{ number_format((float) $totalCost / (float) $totalNetSales * 100, 0) }}%</span>@endif
                                        @else—@endif
                                    </td>
                                    @foreach ($contractLotReports as $lotReport)
                                        @php($lotCost = $costKey ? ($lotReport['costs'][$costKey] ?? ($costKey === 'factory_cost' ? ($lotReport['factory_cost'] ?? null) : null)) : null)
                                        <td class="px-3 py-2 text-right tabular-nums">
                                            @if (is_numeric($lotCost))
                                                ₱{{ number_format((float) $lotCost, 2) }}
                                                @if (is_numeric($lotReport['net_sales'] ?? null) && (float) $lotReport['net_sales'] !== 0.0)<span class="block text-xs text-slate-500">{{ number_format((float) $lotCost / (float) $lotReport['net_sales'] * 100, 0) }}%</span>@endif
                                            @else—@endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                            @if ($factoryCosts->isNotEmpty())
                                <tr class="border-t border-slate-200 bg-white">
                                    <th class="px-3 py-2 text-left font-medium">Factory cost source snapshot (MI)</th>
                                    <td colspan="{{ 2 + $contractLotReports->count() }}" class="px-3 py-2">
                                        <select id="factory_cost_id" name="inputs[factory_cost_id]" class="w-full max-w-xl rounded border-slate-300 text-sm shadow-sm focus:border-emerald-700 focus:ring-emerald-700">
                                            <option value="">Use the factory cost entered above</option>
                                            @foreach ($factoryCosts as $factoryCost)
                                                <option value="{{ $factoryCost->id }}" @selected((string) ($values['factory_cost_id'] ?? '') === (string) $factoryCost->id)>{{ $factoryCost->product?->item_name }} &middot; {{ $factoryCost->factory_name }} &middot; {{ $factoryCost->currency }} {{ number_format((float) $factoryCost->factory_cost, 2) }} (snapshot only)</option>
                                            @endforeach
                                        </select>
                                    </td>
                                </tr>
                            @endif
                            <tr class="border-t border-slate-300 bg-red-700 font-bold text-white">
                                <th colspan="3" class="px-3 py-2 text-left uppercase">Total Cost of Sales</th>
                                <td class="px-3 py-2 text-right tabular-nums">{{ is_numeric($savedCalculationResults['total_cost_of_sales'] ?? null) ? '₱'.number_format((float) $savedCalculationResults['total_cost_of_sales'], 2) : '—' }}</td>
                                @foreach ($contractLotReports as $lotReport)
                                    <td class="px-3 py-2 text-right tabular-nums">{{ is_numeric($lotReport['total_cost_of_sales'] ?? null) ? '₱'.number_format((float) $lotReport['total_cost_of_sales'], 2) : '—' }}</td>
                                @endforeach
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h2 class="text-base font-semibold text-slate-950">Additional cost details</h2>
                        <p class="mt-1 text-sm text-slate-500">Assign each detailed item to one of the seven expense groups. These details do not change the workbook formulas.</p>
                    </div>
                    <button type="button" id="add-cost-row" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Add cost item</button>
                </div>
                <div id="cost-rows" class="space-y-3">
                    @foreach ($existingAdditionalCosts as $index => $cost)
                        <div class="grid gap-3 rounded-lg border border-slate-200 p-3 sm:grid-cols-[1.2fr_1fr_1fr_1fr_auto]" data-cost-row>
                            <select name="cost_items[{{ $index }}][category]" aria-label="Expense group" class="rounded-lg border-slate-300 text-sm shadow-sm">
                                @foreach ($expenseCategories as $category => $categoryLabel)
                                    <option value="{{ $category }}" @selected(($cost['category'] ?? 'other_expenses') === $category)>{{ $categoryLabel }}</option>
                                @endforeach
                            </select>
                            <input name="cost_items[{{ $index }}][label]" value="{{ $cost['label'] ?? '' }}" placeholder="Cost item" aria-label="Cost item" class="rounded-lg border-slate-300 text-sm shadow-sm">
                            <input name="cost_items[{{ $index }}][amount]" value="{{ $cost['amount'] ?? '' }}" type="number" step="0.01" min="0" placeholder="Amount (PHP)" aria-label="Amount (PHP)" class="rounded-lg border-slate-300 text-sm tabular-nums shadow-sm">
                            <input name="cost_items[{{ $index }}][source_reference]" value="{{ $cost['source_reference'] ?? '' }}" placeholder="Source / reference" aria-label="Source / reference" class="rounded-lg border-slate-300 text-sm shadow-sm">
                            <button type="button" data-remove-cost class="rounded-lg px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">Remove</button>
                        </div>
                    @endforeach
                </div>
            </section>

            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                <a href="{{ $isEditing ? route('finance.plans.show', $plan) : route('finance.plans.index') }}" class="rounded-lg border border-slate-300 bg-white px-5 py-2.5 text-center text-sm font-semibold text-slate-700 hover:bg-slate-50">Cancel</a>
                <button type="submit" class="rounded-lg bg-emerald-700 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-800 focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:ring-offset-2">{{ $isEditing ? 'Save new version' : 'Save financial draft' }}</button>
            </div>
        </form>
    </div>

    <template id="cost-row-template">
        <div class="grid gap-3 rounded-lg border border-slate-200 p-3 sm:grid-cols-[1.2fr_1fr_1fr_1fr_auto]" data-cost-row>
            <select data-name="category" aria-label="Expense group" class="rounded-lg border-slate-300 text-sm shadow-sm">
                @foreach ($expenseCategories as $category => $categoryLabel)
                    <option value="{{ $category }}" @selected($category === 'other_expenses')>{{ $categoryLabel }}</option>
                @endforeach
            </select>
            <input data-name="label" placeholder="Cost item" aria-label="Cost item" class="rounded-lg border-slate-300 text-sm shadow-sm">
            <input data-name="amount" type="number" step="0.01" min="0" placeholder="Amount (PHP)" aria-label="Amount (PHP)" class="rounded-lg border-slate-300 text-sm tabular-nums shadow-sm">
            <input data-name="source_reference" placeholder="Source / reference" aria-label="Source / reference" class="rounded-lg border-slate-300 text-sm shadow-sm">
            <button type="button" data-remove-cost class="rounded-lg px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">Remove</button>
        </div>
    </template>
    <script>
        (() => {
            const abcInput = document.getElementById('input-abc');
            const discountInput = document.getElementById('input-bid_discount');
            const contractInput = document.getElementById('input-contract_amount');
            const vatPercentInput = document.getElementById('sales-vat-percent');
            const vatRateInput = document.getElementById('input-sales-vat-rate');
            const contractLocked = @json($contractAmountIsLocked);
            const hasLotColumns = @json($hasContractLotReports);
            const useLotRevenueTotal = @json($useLotRevenueTotal ?? false);
            const contractRevenueTotal = @json($contractRevenueTotal ?? []);
            const lotRevenueData = @json($contractLotReports);
            const displayMode = document.getElementById('revenue-display-mode');
            const lotPicker = document.getElementById('revenue-lot-picker');
            const lotPickerWrap = document.getElementById('revenue-lot-picker-wrap');
            const lotInputs = Array.from(document.querySelectorAll('[data-lot-revenue]'));
            const formatMoney = (amount) => new Intl.NumberFormat('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(amount);
            const calculateRevenue = () => {
                const lotValues = new Map();
                lotInputs.filter((input) => input.dataset.lotRevenue === 'abc').forEach((abcField) => {
                    const lotNumber = abcField.dataset.lotNumber;
                    const discountField = lotInputs.find((input) => input.dataset.lotRevenue === 'discount' && input.dataset.lotNumber === lotNumber);
                    const confirmedContractField = lotInputs.find((input) => input.dataset.lotRevenue === 'confirmed-contract' && input.dataset.lotNumber === lotNumber);
                    const lotAbc = Number(abcField.value) || 0;
                    const discountRate = Math.min(100, Math.max(0, Number(discountField?.value) || 0)) / 100;
                    const estimatedContract = lotAbc * (1 - discountRate);
                    const confirmedValue = confirmedContractField?.value.trim();
                    const contract = Math.round(((confirmedValue === '' || confirmedValue === undefined ? estimatedContract : Number(confirmedValue) || 0) + Number.EPSILON) * 100) / 100;
                    lotValues.set(lotNumber, { abc: lotAbc, discountRate, contract });
                });
                const lotAbcTotal = Array.from(lotValues.values()).reduce((total, lot) => total + lot.abc, 0);
                const lotDiscountTotal = Array.from(lotValues.values()).reduce((total, lot) => total + lot.abc * lot.discountRate, 0);
                const lotContractTotal = Array.from(lotValues.values()).reduce((total, lot) => total + lot.contract, 0);
                const abc = lotInputs.length ? lotAbcTotal : (useLotRevenueTotal ? Number(contractRevenueTotal.abc) || 0 : (Number(abcInput.value) || 0));
                const inputDiscountRate = lotInputs.length ? (lotAbcTotal > 0 ? lotDiscountTotal / lotAbcTotal : 0) : Math.min(100, Math.max(0, Number(discountInput.value) || 0)) / 100;
                const vatRate = Math.max(0, Number(vatPercentInput.value) || 0) / 100;
                const contract = lotInputs.length ? lotContractTotal : useLotRevenueTotal ? Number(contractRevenueTotal.contract_amount) || 0 : (contractLocked ? (Number(contractInput.value) || 0) : Math.max(0, abc * (1 - inputDiscountRate)));
                let vat = contract - (contract / (1 + vatRate));
                const fallbackDiscountRate = useLotRevenueTotal ? Number(contractRevenueTotal.discount_rate) || 0 : (abc > 0 ? Math.max(0, (abc - contract) / abc) : inputDiscountRate);
                const effectiveDiscountRate = lotInputs.length ? inputDiscountRate : (discountInput.value.trim() === '' ? fallbackDiscountRate : inputDiscountRate);

                if (!contractLocked) {
                    contractInput.value = contract.toFixed(2);
                }
                vatRateInput.value = vatRate.toFixed(6);
                document.getElementById('revenue-total-abc').textContent = `\u20b1${formatMoney(abc)}`;
                document.getElementById('revenue-total-discount-rate').textContent = `${(effectiveDiscountRate * 100).toFixed(2)}%`;
                document.getElementById('revenue-total-contract').textContent = `\u20b1${formatMoney(contract)}`;
                document.getElementById('revenue-vat-label').textContent = `${(vatRate * 100).toFixed(2)}%`;
                document.getElementById('revenue-contract-vat-label').textContent = `${(vatRate * 100).toFixed(2)}%`;
                document.getElementById('revenue-total-vat').textContent = `\u20b1${formatMoney(vat)}`;
                document.getElementById('revenue-total-net-sales').textContent = `\u20b1${formatMoney(contract - vat)}`;
                if (lotInputs.length) {
                    const columnTotals = Array.from(lotValues.values()).reduce((totals, lot) => {
                        const netSales = Math.round((lot.contract / (1 + vatRate) + Number.EPSILON) * 100) / 100;
                        totals.netSales += netSales;
                        totals.outputVat += lot.contract - netSales;
                        return totals;
                    }, { netSales: 0, outputVat: 0 });
                    vat = columnTotals.outputVat;
                    document.getElementById('revenue-total-vat').textContent = `\u20b1${formatMoney(columnTotals.outputVat)}`;
                    document.getElementById('revenue-total-net-sales').textContent = `\u20b1${formatMoney(columnTotals.netSales)}`;
                }
                lotValues.forEach((lot, lotNumber) => {
                    document.querySelectorAll(`[data-lot-value][data-lot-number="${CSS.escape(lotNumber)}"]`).forEach((cell) => {
                        const lotNetSales = Math.round((lot.contract / (1 + vatRate) + Number.EPSILON) * 100) / 100;
                        const lotVat = lot.contract - lotNetSales;
                        if (cell.dataset.lotValue === 'contract') {
                            cell.dataset.contractValue = String(lot.contract);
                            cell.textContent = `\u20b1${formatMoney(lot.contract)}`;
                        } else if (cell.dataset.lotValue === 'vat') {
                            cell.dataset.contractValue = String(lot.contract);
                            cell.textContent = `\u20b1${formatMoney(lotVat)}`;
                        } else if (cell.dataset.lotValue === 'net') {
                            cell.dataset.contractValue = String(lot.contract);
                            cell.textContent = `\u20b1${formatMoney(lotNetSales)}`;
                        }
                    });
                });
            };
            [abcInput, discountInput, vatPercentInput, ...lotInputs].forEach((input) => input.addEventListener('input', calculateRevenue));
            const vatSettingsButton = document.getElementById('toggle-vat-settings');
            const vatSettings = document.getElementById('vat-settings');
            vatSettingsButton.addEventListener('click', () => {
                vatSettings.hidden = !vatSettings.hidden;
                vatSettingsButton.setAttribute('aria-expanded', String(!vatSettings.hidden));
            });
            calculateRevenue();

            const updateRevenueDisplay = () => {
                const perContract = displayMode.value === 'per_contract';
                lotPickerWrap.hidden = perContract || !hasLotColumns;
                const discountRate = perContract
                    ? Number(contractRevenueTotal.discount_rate)
                    : Number(lotRevenueData.find((lot) => String(lot.lot_number) === lotPicker.value)?.discount_rate);
                if (Number.isFinite(discountRate)) {
                    discountInput.value = (discountRate * 100).toFixed(2);
                }
                document.querySelectorAll('[data-total-column]').forEach((cell) => {
                    cell.hidden = !perContract && hasLotColumns;
                });
                document.querySelectorAll('[data-lot-column]').forEach((cell) => {
                    cell.hidden = perContract ? false : cell.dataset.lotColumn !== lotPicker.value;
                });
                calculateRevenue();
            };
            displayMode.addEventListener('change', updateRevenueDisplay);
            lotPicker.addEventListener('change', updateRevenueDisplay);
            updateRevenueDisplay();

            const list = document.getElementById('cost-rows');
            const template = document.getElementById('cost-row-template');
            let nextIndex = list.querySelectorAll('[data-cost-row]').length;

            document.getElementById('add-cost-row').addEventListener('click', () => {
                const row = template.content.firstElementChild.cloneNode(true);
                row.querySelectorAll('[data-name]').forEach((input) => {
                    input.name = `cost_items[${nextIndex}][${input.dataset.name}]`;
                });
                nextIndex += 1;
                list.append(row);
            });
            list.addEventListener('click', (event) => {
                if (event.target.matches('[data-remove-cost]')) {
                    event.target.closest('[data-cost-row]').remove();
                }
            });
        })();
    </script>
</x-finance_app-layout>
