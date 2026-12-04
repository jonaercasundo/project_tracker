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
        $inputFields = [
            'contract_amount' => ['Contract Amount (incl. VAT)', 'money'],
            'bid_discount' => ['LCB Discount (fraction; 0.05 means 5%)', 'rate'],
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
                    <p class="mt-1 text-sm text-slate-500">Enter the ABC and LCB discount to calculate contract amount, output VAT, and net sales.</p>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="input-abc" class="mb-1.5 block text-sm font-medium text-slate-700">{{ $inputFields['abc'][0] }} <span class="text-rose-600">*</span></label>
                        <input id="input-abc" name="inputs[abc]" type="number" step="0.01" min="0" required value="{{ $values['abc'] ?? '' }}" @readonly($contractAmountIsLocked) class="w-full rounded-lg border-slate-300 text-sm tabular-nums shadow-sm focus:border-emerald-700 focus:ring-emerald-700">
                        @error('inputs.abc')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="input-bid_discount" class="mb-1.5 block text-sm font-medium text-slate-700">{{ $inputFields['bid_discount'][0] }}</label>
                        <input id="input-bid_discount" name="inputs[bid_discount]" type="number" step="0.000001" min="0" max="1" value="{{ $values['bid_discount'] ?? '' }}" @readonly($contractAmountIsLocked) class="w-full rounded-lg border-slate-300 text-sm tabular-nums shadow-sm focus:border-emerald-700 focus:ring-emerald-700">
                        @error('inputs.bid_discount')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="mt-5 overflow-hidden rounded-lg border border-slate-200">
                    <dl class="divide-y divide-slate-200 text-sm">
                        <div class="flex items-center justify-between gap-4 px-4 py-3"><dt class="text-slate-600">ABC (Approved Budget for the Contract)</dt><dd id="revenue-abc" class="font-medium tabular-nums text-slate-900">—</dd></div>
                        <div class="flex items-center justify-between gap-4 px-4 py-3"><dt class="text-slate-600">Less: LCB Discount</dt><dd id="revenue-discount" class="font-medium tabular-nums text-slate-900">—</dd></div>
                        <div class="flex items-center justify-between gap-4 bg-slate-50 px-4 py-3"><dt class="font-semibold text-slate-800">Contract Amount (incl. VAT)</dt><dd id="revenue-contract" class="font-semibold tabular-nums text-slate-950">—</dd></div>
                        <div class="flex items-center justify-between gap-4 px-4 py-3"><dt class="text-slate-600">Less: Output VAT (<span id="revenue-vat-label">{{ number_format($salesVatRate * 100, 2) }}%</span>)</dt><dd id="revenue-vat" class="font-medium tabular-nums text-slate-900">—</dd></div>
                        <div class="flex items-center justify-between gap-4 bg-emerald-50 px-4 py-3"><dt class="font-semibold text-emerald-900">NET SALES</dt><dd id="revenue-net-sales" class="font-semibold tabular-nums text-emerald-900">—</dd></div>
                    </dl>
                </div>
                <input id="input-contract_amount" name="inputs[contract_amount]" type="hidden" value="{{ $values['contract_amount'] ?? '' }}">
                @error('inputs.contract_amount')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-slate-500">VAT is calculated from the VAT-inclusive contract amount.</p>
                    <div>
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
                <div class="mb-5">
                    <h2 class="text-base font-semibold text-slate-950">PPL financial inputs</h2>
                    <p class="mt-1 text-sm text-slate-500">Enter the project-specific values from its PPL form. Rates are fractions (0.05 means 5%). Use 0 only when Finance confirms an item does not apply; project-specific rates are not prefilled.</p>
                </div>
                <div class="space-y-7">
                    @foreach ($financialFieldGroups as $group)
                        <div class="border-t border-slate-200 pt-5 first:border-t-0 first:pt-0">
                            <h3 class="text-sm font-semibold text-slate-900">{{ $group['title'] }}</h3>
                            <div class="mt-4 grid gap-x-5 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
                                @foreach ($group['input_keys'] as $key)
                                    @php($label = $inputFields[$key][0])
                                    @php($type = $inputFields[$key][1])
                                    @php($step = $type === 'rate' ? '0.000001' : ($type === 'whole' ? '1' : '0.01'))
                                    <div>
                                        <label for="input-{{ $key }}" class="mb-1.5 block text-sm font-medium text-slate-700">{{ $label }} @if(! in_array($key, ['bid_discount', 'contract_amount'], true))<span class="text-rose-600">*</span>@endif</label>
                                        <input id="input-{{ $key }}" name="inputs[{{ $key }}]" type="number" step="{{ $step }}" min="0" @required(! in_array($key, ['bid_discount', 'contract_amount'], true)) value="{{ $values[$key] ?? '' }}" @readonly(isset($plan) && $plan->lot_group_key !== null && in_array($key, ['contract_amount', 'abc'], true)) class="w-full rounded-lg border-slate-300 text-sm tabular-nums shadow-sm focus:border-emerald-700 focus:ring-emerald-700">
                                        @error('inputs.'.$key)<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                                    </div>
                                @endforeach

                                @foreach ($group['assumption_keys'] as $key)
                                    @php($wholeValue = in_array($key, ['bond_notarial_fee', 'bond_service_fee'], true))
                                    <div>
                                        <label for="assumption-{{ $key }}" class="mb-1.5 block text-sm font-medium text-slate-700">{{ $assumptionFields[$key] }}</label>
                                        <input id="assumption-{{ $key }}" name="assumptions[{{ $key }}]" type="number" min="0" step="{{ $wholeValue ? '0.01' : '0.000001' }}" value="{{ $rates[$key] ?? '' }}" class="w-full rounded-lg border-slate-300 bg-white text-sm tabular-nums shadow-sm focus:border-emerald-700 focus:ring-emerald-700">
                                        @error('assumptions.'.$key)<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                                    </div>
                                @endforeach

                                @if ($group['key'] === 'factory_cost' && $factoryCosts->isNotEmpty())
                                    <div class="sm:col-span-2 lg:col-span-3">
                                        <label for="factory_cost_id" class="mb-1.5 block text-sm font-medium text-slate-700">Factory cost source snapshot (MI)</label>
                                        <select id="factory_cost_id" name="inputs[factory_cost_id]" class="w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-700 focus:ring-emerald-700">
                                            <option value="">Use the factory cost entered above</option>
                                            @foreach ($factoryCosts as $factoryCost)
                                                <option value="{{ $factoryCost->id }}" @selected((string) ($values['factory_cost_id'] ?? '') === (string) $factoryCost->id)>{{ $factoryCost->product?->item_name }} &middot; {{ $factoryCost->factory_name }} &middot; {{ $factoryCost->currency }} {{ number_format((float) $factoryCost->factory_cost, 2) }} (snapshot only)</option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endforeach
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
            const formatMoney = (amount) => new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', minimumFractionDigits: 2 }).format(amount);
            const calculateRevenue = () => {
                const abc = Number(abcInput.value) || 0;
                const discountRate = Math.min(1, Math.max(0, Number(discountInput.value) || 0));
                const vatRate = Math.max(0, Number(vatPercentInput.value) || 0) / 100;
                const discount = abc * discountRate;
                const contract = contractLocked ? (Number(contractInput.value) || 0) : Math.max(0, abc - discount);
                const vat = contract - (contract / (1 + vatRate));

                if (!contractLocked) {
                    contractInput.value = contract.toFixed(2);
                }
                vatRateInput.value = vatRate.toFixed(6);
                document.getElementById('revenue-abc').textContent = formatMoney(abc);
                document.getElementById('revenue-discount').textContent = `−${formatMoney(discount)}`;
                document.getElementById('revenue-contract').textContent = formatMoney(contract);
                document.getElementById('revenue-vat-label').textContent = `${(vatRate * 100).toFixed(2)}%`;
                document.getElementById('revenue-vat').textContent = `−${formatMoney(vat)}`;
                document.getElementById('revenue-net-sales').textContent = formatMoney(contract - vat);
            };
            [abcInput, discountInput, vatPercentInput].forEach((input) => input.addEventListener('input', calculateRevenue));
            const vatSettingsButton = document.getElementById('toggle-vat-settings');
            const vatSettings = document.getElementById('vat-settings');
            vatSettingsButton.addEventListener('click', () => {
                vatSettings.hidden = !vatSettings.hidden;
                vatSettingsButton.setAttribute('aria-expanded', String(!vatSettings.hidden));
            });
            calculateRevenue();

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
