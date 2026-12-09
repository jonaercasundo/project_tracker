<?php

use App\Models\Lot as LegacyLot;
use App\Models\MI_Product;
use App\Models\MmcPplSourceLink;
use App\Models\PplForm;
use App\Models\Project;
use App\Models\ProjectFinancialPlan;
use App\Models\ProjectInformation;
use App\Models\ProjectLot;
use App\Services\ProjectFinancialPlanCalculator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\FinancialPlanTestCase;

pest()->extend(FinancialPlanTestCase::class)->in(__FILE__);

function financialPlanPayload(array $overrides = []): array
{
    return array_replace_recursive([
        'name' => 'Pre-award profitability estimate',
        'project_id' => null,
        'project_information_id' => null,
        'lot_id' => null,
        'ppl_form_id' => null,
        'change_summary' => 'Initial draft',
        'inputs' => [
            'contract_amount' => '112000.00',
            'abc' => '100000.00',
            'factory_cost' => '50000.00',
            'pf1_rate' => '0.01',
            'pf2_rate' => '0',
            'pf3_rate' => '0',
            'll_commission_rate' => '0',
            'interest_dst_rate' => '0',
            'shipping_containers' => '0',
            'rate_per_container' => '0',
            'logistics_rate' => '0',
            'warehouse_area' => '0',
            'warehouse_rent_per_sqm' => '0',
            'warehouse_months' => '0',
            'other_expenses_rate' => '0',
            'manpower_rate' => '0',
            'assembly_rate' => '0',
            'rd_rate' => '0',
            'facilitation_rate' => '0',
            'tax_lawyer_rate' => '0',
            'opex_rate' => '0',
            'income_tax_rate' => '0',
            'incentive_rate' => '0',
            'importation_vat_rate' => '0.13',
            'sales_vat_rate' => '0.12',
        ],
        'assumptions' => [],
        'cost_items' => [],
    ], $overrides);
}

function makeLegacyProject(array $attributes = []): Project
{
    return Project::query()->create(array_replace([
        'ref_no' => fake()->unique()->bothify('REF-####'),
        'project_name' => 'Manually created project',
        'project_code' => 'PRJ-MANUAL',
        'agency' => 'Department of Education',
        'contract_amount' => 100000,
        'start_date' => null,
        'end_date' => null,
        'status' => 'Ongoing',
        'keystage' => false,
        'ABC' => 120000,
    ], $attributes));
}

it('calculates workbook PPL outputs with safe zero-sales margins and the corrected progressive municipal tax', function () {
    $results = app(ProjectFinancialPlanCalculator::class)->calculate('MMC', [
        'contract_amount' => '112000.00',
        'abc' => '100000.00',
        'factory_cost' => '50000.00',
    ]);

    expect($results['net_sales'])->toBe('100000.00')
        ->and($results['costs']['municipal_tax'])->toBe('2310.00')
        ->and($results['costs']['performance_bond'])->toBe('2058.27')
        ->and($results['gross_profit'])->toBe('45430.89')
        ->and($results['gpm'])->toBe('0.45430888')
        ->and($results['costs']['goods_insurance'])->toBe('200.84')
        ->and($results['importation_vat'])->toBe('6500.00')
        ->and($results['representation_expense_limit'])->toBe('500.00')
        ->and($results['taxable_income'])->toBe('45930.89')
        ->and($results['tax_due'])->toBe('11482.72')
        ->and($results['bir_benchmark'])->toBe('2000.00')
        ->and($results['additional_loaded_factory_cost_to_hit_bir_benchmark'])->toBe('37930.89');

    $zeroSales = app(ProjectFinancialPlanCalculator::class)->calculate('MMC', [
        'contract_amount' => '0', 'abc' => '0', 'factory_cost' => '0',
    ]);

    expect($zeroSales['gpm'])->toBeNull()->and($zeroSales['npm'])->toBeNull();
});

it('calculates the tax lawyer allowance from ABC when ABC differs from net sales', function () {
    $results = app(ProjectFinancialPlanCalculator::class)->calculate('MMC', [
        'contract_amount' => '1120000.00',
        'abc' => '750000.00',
        'factory_cost' => '0.00',
        'tax_lawyer_rate' => '0.05',
    ]);

    expect($results['net_sales'])->toBe('1000000.00')
        ->and($results['costs']['tax_lawyer_allowance'])->toBe('37500.00');

    $miResults = app(ProjectFinancialPlanCalculator::class)->calculate('MI', [
        'contract_amount' => '1120000.00',
        'abc' => '750000.00',
        'factory_cost' => '0.00',
        'tax_lawyer_rate' => '0.05',
    ]);

    expect($miResults['net_sales'])->toBe('1000000.00')
        ->and($miResults['costs']['tax_lawyer_allowance'])->toBe('50000.00');

    expect(fn () => app(ProjectFinancialPlanCalculator::class)->calculate('UNKNOWN', []))
        ->toThrow(InvalidArgumentException::class);
});

it('applies the configured insurance sum-insured percentage to COGS', function () {
    $assumptions = app(ProjectFinancialPlanCalculator::class)->defaultAssumptions();
    $assumptions['marine_sum_insured_rate'] = '0.5';
    $assumptions['fire_sum_insured_rate'] = '0';
    $assumptions['inland_sum_insured_rate'] = '0';

    $results = app(ProjectFinancialPlanCalculator::class)->calculate('MMC', [
        'contract_amount' => '0',
        'abc' => '0',
        'factory_cost' => '100000',
    ], $assumptions);

    expect($results['costs']['goods_insurance'])->toBe('70.44');
});

it('uses the workbook bases for every PPL expense and profitability measure', function () {
    $inputs = [
        'contract_amount' => '1120000', 'abc' => '1000000', 'factory_cost' => '500000',
        'pf1_rate' => '0.01', 'pf2_rate' => '0.02', 'pf3_rate' => '0.005',
        'll_commission_rate' => '0.10', 'interest_dst_rate' => '0.02',
        'shipping_containers' => '2', 'rate_per_container' => '5000', 'logistics_rate' => '0.01',
        'warehouse_area' => '10', 'warehouse_rent_per_sqm' => '100', 'warehouse_months' => '2',
        'other_expenses_rate' => '0.01', 'manpower_rate' => '0.01', 'assembly_rate' => '0.0025',
        'rd_rate' => '0.0025', 'facilitation_rate' => '0.0025', 'tax_lawyer_rate' => '0.005',
        'opex_rate' => '0.05', 'income_tax_rate' => '0.02', 'incentive_rate' => '0.15',
        'importation_vat_rate' => '0.13', 'sales_vat_rate' => '0.12',
    ];
    $results = app(ProjectFinancialPlanCalculator::class)->calculate('MMC', $inputs);

    expect($results['costs']['pf1'])->toBe('11200.00')
        ->and($results['costs']['pf2'])->toBe('22400.00')
        ->and($results['costs']['pf3'])->toBe('5600.00')
        ->and($results['costs']['ll_commission'])->toBe('50000.00')
        ->and($results['costs']['interest_dst_working_capital'])->toBe('20000.00')
        ->and($results['costs']['shipping_brokerage'])->toBe('10000.00')
        ->and($results['costs']['logistics'])->toBe('10000.00')
        ->and($results['costs']['warehouse_rental'])->toBe('2000.00')
        ->and($results['costs']['other_expenses'])->toBe('11200.00')
        ->and($results['costs']['manpower'])->toBe('10000.00')
        ->and($results['costs']['assembly_service_center'])->toBe('2500.00')
        ->and($results['costs']['research_and_development'])->toBe('2500.00')
        ->and($results['costs']['facilitation'])->toBe('2500.00')
        ->and($results['costs']['tax_lawyer_allowance'])->toBe('5000.00')
        ->and($results['costs']['municipal_tax'])->toBe('12870.00')
        ->and($results['costs']['performance_bond'])->toBe('3932.70')
        ->and($results['costs']['goods_insurance'])->toBe('2008.43')
        ->and($results['opex'])->toBe('50000.00')
        ->and($results['income_tax_provision'])->toBe('20000.00')
        ->and($results['incentive'])->toBe('36943.33')
        ->and($results['ppl'])->toBe('209345.55');
});

it('creates a company-scoped standalone draft with saved inputs formulas and source categories', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $payload = financialPlanPayload(['cost_items' => [[
        'category' => 'shipping_cost',
        'label' => 'Courier and document notarization',
        'amount' => '1250.00',
        'source_reference' => 'Supplier quotation Q-24',
    ]]]);

    $this->post(route('finance.plans.store'), $payload)
        ->assertRedirect();

    $plan = ProjectFinancialPlan::query()->sole();
    $version = $plan->versions()->sole();
    expect($plan->company_id)->toBe(auth()->user()->currentCompany()->company_id)
        ->and($plan->status)->toBe('draft')
        ->and($version->version_number)->toBe(1)
        ->and($version->input_data['additional_cost_items'][0]['category'])->toBe('shipping_cost')
        ->and($version->input_data['additional_cost_items'][0]['source_reference'])->toBe('Supplier quotation Q-24')
        ->and($version->calculation_results['net_sales'])->toBe('100000.00')
        ->and($version->costItems()->where('category', 'additional_cost')->value('source_reference'))->toBe('Supplier quotation Q-24');
});

it('saves per-lot ABC and discounts and calculates the combined contract total', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $payload = financialPlanPayload(['inputs' => [
        'lot_revenues' => [
            '2' => ['abc' => '100.00', 'bid_discount' => '0.10'],
            '9' => ['abc' => '50.00', 'bid_discount' => '0.20'],
        ],
    ]]);

    $this->post(route('finance.plans.store'), $payload)->assertRedirect();

    $version = ProjectFinancialPlan::query()->sole()->latestVersion;
    expect($version->input_data['inputs']['lot_revenues'])->toMatchArray([
        '2' => ['abc' => '100.00', 'bid_discount' => '0.10'],
        '9' => ['abc' => '50.00', 'bid_discount' => '0.20'],
    ])
        ->and($version->input_data['inputs']['abc'])->toBe('150.00')
        ->and($version->input_data['inputs']['bid_discount'])->toBe('0.133333')
        ->and($version->input_data['inputs']['contract_amount'])->toBe('130.00')
        ->and($version->calculation_results['contract_amount'])->toBe('130.00');
});

it('accepts percentage discounts and preserves confirmed per-lot Excel contract amounts', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $bidding = ProjectInformation::query()->create([
        'project_id' => '502698', 'project_code' => 'SME2', 'project_name' => 'SME2 award',
        'reference_no' => 'PH-502698', 'procuring_entity' => 'Department of Education',
        'approved_budget_contract_abc' => '595782408.27', 'contract_amount' => '557856078.56', 'status' => 'Awarded',
    ]);
    $project = Project::query()->create([
        'project_information_id' => $bidding->id, 'ref_no' => 'PH-502698', 'project_code' => 'SME2',
        'project_name' => 'SME2 award', 'agency' => 'Department of Education', 'contract_amount' => '557856078.56',
        'ABC' => '595782408.27', 'status' => 'Pending',
    ]);
    foreach (['2', '9', '11'] as $lotNumber) {
        ProjectLot::query()->create(['project_id' => $bidding->id, 'lot_no' => $lotNumber, 'is_awarded' => true]);
    }

    $this->post(route('finance.projects.ppl.create', $project))->assertRedirect();
    $plan = ProjectFinancialPlan::query()->sole();
    $payload = financialPlanPayload([
        'project_id' => $project->project_id,
        'project_information_id' => $bidding->id,
        'inputs' => [
            'lot_revenues' => [
                '2' => ['abc' => '157751301.52', 'bid_discount_percent' => '10.10', 'confirmed_contract_amount' => '141821425.55'],
                '9' => ['abc' => '188467107.19', 'bid_discount_percent' => '1.01', 'confirmed_contract_amount' => '186633159.99'],
                '11' => ['abc' => '249563999.56', 'bid_discount_percent' => '8.08', 'confirmed_contract_amount' => '229401493.02'],
            ],
        ],
    ]);

    $this->put(route('finance.plans.update', $plan), $payload)->assertRedirect()->assertSessionHasNoErrors();

    $version = $plan->fresh()->latestVersion;
    expect($version->input_data['inputs']['lot_revenues']['2']['bid_discount'])->toBe('0.101')
        ->and($version->input_data['inputs']['lot_revenues']['9']['bid_discount'])->toBe('0.0101')
        ->and($version->input_data['inputs']['lot_revenues']['11']['bid_discount'])->toBe('0.0808')
        ->and($version->input_data['inputs']['contract_amount'])->toBe('557856078.56')
        ->and($version->input_data['revenue_totals'])->toMatchArray([
            'contract_amount' => '557856078.56',
            'output_vat' => '59770294.13',
            'net_sales' => '498085784.43',
        ])
        ->and($version->calculation_results['output_vat'])->toBe('59770294.13')
        ->and($version->calculation_results['net_sales'])->toBe('498085784.43');

    $this->get(route('finance.plans.edit', $plan))
        ->assertSee('value="10.10"', false)
        ->assertSee('value="1.01"', false)
        ->assertSee('value="8.08"', false)
        ->assertSee('value="141821425.55"', false)
        ->assertSee('value="186633159.99"', false)
        ->assertSee('value="229401493.02"', false);
});

it('converts a standalone discount percentage once before estimating the contract amount', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $payload = financialPlanPayload(['inputs' => [
        'abc' => '1000.00',
        'contract_amount' => '',
        'bid_discount_percent' => '10.10',
    ]]);

    $this->post(route('finance.plans.store'), $payload)->assertRedirect();

    $plan = ProjectFinancialPlan::query()->sole();
    $inputs = $plan->latestVersion->input_data['inputs'];
    expect($inputs['bid_discount'])->toBe('0.101')
        ->and($inputs)->not->toHaveKey('bid_discount_percent')
        ->and($inputs['contract_amount'])->toBe('899.00');

    $this->get(route('finance.plans.edit', $plan))->assertSee('value="10.10"', false);
});

it('uses a percentage discount to estimate a lot contract amount when no confirmed amount is entered', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $payload = financialPlanPayload(['inputs' => [
        'lot_revenues' => [
            '2' => ['abc' => '100000.00', 'bid_discount_percent' => '10.10'],
        ],
    ]]);

    $this->post(route('finance.plans.store'), $payload)->assertRedirect();

    $version = ProjectFinancialPlan::query()->sole()->latestVersion;
    expect($version->input_data['inputs']['lot_revenues']['2']['contract_amount'] ?? null)->toBeNull()
        ->and($version->input_data['inputs']['contract_amount'])->toBe('89900.00')
        ->and($version->input_data['revenue_totals'])->toMatchArray([
            'contract_amount' => '89900.00',
            'output_vat' => '9632.14',
            'net_sales' => '80267.86',
        ]);
});

it('rejects a discount percentage above one hundred', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $payload = financialPlanPayload(['inputs' => ['bid_discount_percent' => '100.01']]);

    $this->post(route('finance.plans.store'), $payload)
        ->assertSessionHasErrors('inputs.bid_discount_percent');

    expect(ProjectFinancialPlan::query()->count())->toBe(0);
});

it('rejects custom costs assigned outside the seven expense groups', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $payload = financialPlanPayload(['cost_items' => [[
        'category' => 'unmapped_cost',
        'label' => 'Unmapped expense',
        'amount' => '100.00',
    ]]]);

    $this->post(route('finance.plans.store'), $payload)
        ->assertSessionHasErrors(['cost_items.0.category']);

    expect(ProjectFinancialPlan::query()->count())->toBe(0);
});

it('renders the spreadsheet-style cost of sales form with the existing required inputs', function () {
    $this->signInBiddingUser('finance', 'MMC');

    $response = $this->get(route('finance.plans.create'));

    foreach ([
        'Cost of Sales',
        'Cost of Goods — Factory Cost',
        'Direct Costs',
        'Logistics',
        'Warehouse Location',
        'PF1',
        'Logistics (Door-to-Door)',
        'Shipping / Brokerage',
        'Production Costs',
        'Interest',
        'R&D (samples, courier cost)',
        'Warehouse Rental',
        'Business Permit / Municipal Tax',
        'Performance Bond',
        'Goods Insurance',
        'Assembly / Service Center',
        'Total Cost of Sales',
        'Working Capital / Interest Expense',
        'Estimated Net Interest Expense',
        'Assumptions and Rates',
        'All rates are applied per lot on the respective base amount.',
        'Bondable Amount',
        'Documentary Stamp Tax',
        'Local Government Tax',
        'Notarial Fee',
        'Service Fee',
        'Marine Cargo Insurance',
        'Sum Insured',
        'Fire Insurance',
        'Inland Marine Insurance',
        'On first ₱400,000 of Net Sales',
        'On excess over ₱400,000',
        'RRDM Fee',
    ] as $expenseGroup) {
        $response->assertSee($expenseGroup);
    }

    foreach ([
        'Project Timeline',
        'Bid Opening Date',
        'NOA (# of months from bid opening)',
        'NTP (# of months from NOA)',
        'Delivery period (# of days from NTP)',
        'Production Lead time (# of days from NTP)',
        'Collection period (# of days from delivery)',
        'Factory payment terms',
        'Downpayment',
        '2nd payment',
        'Full payment',
        'Credit terms',
        'Forex Rate (USD 1 : ₱)',
        'Interest rate',
        'per annum',
        'Hold-Out',
        'Interest rate for this project',
    ] as $timelineTerm) {
        $response->assertSee($timelineTerm);
    }

    $response->assertSee('name="inputs[factory_cost]"', false)
        ->assertSee('name="input_percent[pf1_rate]"', false)
        ->assertSee('name="timeline_financing[bid_opening_date]"', false)
        ->assertSee('name="timeline_financing[downpayment_percent]"', false)
        ->assertSee('name="assumption_percent[bond_premium_rate]"', false)
        ->assertSee('name="assumptions[bond_notarial_fee]"', false)
        ->assertSee('name="assumption_percent[municipal_first_rate]"', false)
        ->assertSee('required', false);
});

it('renders factory cost as read-only when revising a financial draft', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $this->post(route('finance.plans.store'), financialPlanPayload())->assertRedirect();
    $plan = ProjectFinancialPlan::query()->sole();

    $this->get(route('finance.plans.edit', $plan))
        ->assertSee('Cost of Sales')
        ->assertSee('id="input-factory_cost" name="inputs[factory_cost]" type="number" step="0.01" min="0" required value="50000.00" readonly', false)
        ->assertSee('value="50000.00"', false)
        ->assertSee('name="input_percent[pf1_rate]"', false)
        ->assertSee('value="1.00"', false);
});

it('shows projected profit and net cash collection summaries from saved calculations', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $this->post(route('finance.plans.store'), financialPlanPayload())->assertRedirect();
    $plan = ProjectFinancialPlan::query()->sole();

    $this->get(route('finance.plans.edit', $plan))
        ->assertOk()
        ->assertSee('Projected Gross Profit')
        ->assertSee('Below-the-Line Expenses (not in Cost of Sales)')
        ->assertSee('Operating Expenses (OPEX)')
        ->assertSee('Income Tax Provision (BIR)')
        ->assertSee('Projected Net Profit Before Incentive')
        ->assertSee('Projected Net Profit After Incentive')
        ->assertSee('Memo: Cash-Flow Only')
        ->assertSee('VAT on Importation (13% of COGS)')
        ->assertSee('Projected Profit Before Income Tax Provision')
        ->assertSee('Limit on Representation Expense (0.5%)')
        ->assertSee('Taxable Income')
        ->assertSee('Tax Due (25%)')
        ->assertSee('BIR Benchmark (2.0%)')
        ->assertSee('Additional Loaded Factory Cost to Hit BIR Benchmark')
        ->assertSee('Collection Summary')
        ->assertSee('Less: CWT (1% of Net Sales')
        ->assertSee('Less: WVAT (5% of Net Sales')
        ->assertSee('Net Cash Collection')
        ->assertSee('id="collection-total-contract"', false)
        ->assertSee('112,000.00')
        ->assertSee('id="collection-total-cwt"', false)
        ->assertSee('1,000.00')
        ->assertSee('id="collection-total-wvat"', false)
        ->assertSee('5,000.00')
        ->assertSee('id="collection-total-cash"', false)
        ->assertSee('106,000.00');
});

it('saves only revenue fields while preserving the other financial inputs', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $this->post(route('finance.plans.store'), financialPlanPayload([
        'timeline_financing' => [
            'bid_opening_date' => '2024-11-14',
            'noa_months' => '2',
            'downpayment_percent' => '30',
            'project_interest_rate_percent' => '7.92',
        ],
    ]))->assertRedirect();
    $plan = ProjectFinancialPlan::query()->sole();

    $this->put(route('finance.plans.revenue.update', $plan), [
        'inputs' => [
            'abc' => '200000.00',
            'bid_discount_percent' => '5.00',
            'contract_amount' => '190000.00',
        ],
    ])->assertRedirect(route('finance.plans.edit', $plan));

    $latestVersion = $plan->fresh()->latestVersion;
    expect($plan->fresh()->versions()->count())->toBe(2)
        ->and($latestVersion->input_data['inputs']['abc'])->toBe('200000.00')
        ->and($latestVersion->input_data['inputs']['bid_discount'])->toBe('0.05')
        ->and($latestVersion->input_data['inputs']['contract_amount'])->toBe('190000.00')
        ->and($latestVersion->input_data['inputs']['factory_cost'])->toBe('50000.00')
        ->and($latestVersion->input_data['inputs']['pf1_rate'])->toBe('0.01')
        ->and($latestVersion->input_data['timeline_financing'])->toMatchArray([
            'bid_opening_date' => '2024-11-14',
            'noa_months' => '2',
            'downpayment_percent' => '30',
            'project_interest_rate_percent' => '7.92',
        ])
        ->and($latestVersion->calculation_results['costs']['factory_cost'])->toBe('50000.00');
});

it('stores rate-entry percentages as fractions and reopens them as percentages', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $payload = financialPlanPayload([
        'assumption_percent' => [
            'bondable_rate' => '30',
            'bond_premium_rate' => '0.55',
            'bond_dst_rate' => '12.5',
            'bond_lgt_rate' => '0.2',
            'marine_sum_insured_rate' => '100',
            'marine_premium_rate' => '0.125',
            'fire_sum_insured_rate' => '100',
            'fire_premium_rate' => '0.08',
            'municipal_first_rate' => '2.1',
            'municipal_excess_rate' => '0.55',
            'rrdm_rate' => '10',
        ],
    ]);
    unset($payload['inputs']['pf1_rate'], $payload['inputs']['pf2_rate'], $payload['inputs']['pf3_rate'], $payload['inputs']['ll_commission_rate']);
    $payload['input_percent'] = [
        'pf1_rate' => '1.50',
        'pf2_rate' => '6.00',
        'pf3_rate' => '0.00',
        'll_commission_rate' => '0.75',
    ];

    $this->post(route('finance.plans.store'), $payload)->assertRedirect();
    $plan = ProjectFinancialPlan::query()->sole();

    expect($plan->latestVersion->assumptions_snapshot['rates']['bondable_rate'])->toBe('0.3')
        ->and($plan->latestVersion->assumptions_snapshot['rates']['bond_premium_rate'])->toBe('0.0055')
        ->and($plan->latestVersion->assumptions_snapshot['rates']['marine_sum_insured_rate'])->toBe('1')
        ->and($plan->latestVersion->assumptions_snapshot['rates']['marine_premium_rate'])->toBe('0.00125')
        ->and($plan->latestVersion->assumptions_snapshot['rates']['municipal_first_rate'])->toBe('0.021')
        ->and($plan->latestVersion->assumptions_snapshot['rates']['municipal_excess_rate'])->toBe('0.0055')
        ->and($plan->latestVersion->assumptions_snapshot['rates']['rrdm_rate'])->toBe('0.1')
        ->and($plan->latestVersion->input_data['inputs']['pf1_rate'])->toBe('0.015')
        ->and($plan->latestVersion->input_data['inputs']['pf2_rate'])->toBe('0.06')
        ->and($plan->latestVersion->input_data['inputs']['pf3_rate'])->toBe('0')
        ->and($plan->latestVersion->input_data['inputs']['ll_commission_rate'])->toBe('0.0075');

    $this->get(route('finance.plans.edit', $plan))
        ->assertOk()
        ->assertSee('name="assumption_percent[bondable_rate]"', false)
        ->assertSee('value="30.00"', false)
        ->assertSee('name="assumption_percent[bond_premium_rate]"', false)
        ->assertSee('value="0.55"', false)
        ->assertSee('name="assumption_percent[municipal_first_rate]"', false)
        ->assertSee('value="2.10"', false)
        ->assertSee('name="input_percent[pf1_rate]"', false)
        ->assertSee('value="1.50"', false)
        ->assertSee('value="0.125"', false);
});

it('requires explicit project-specific financial rates instead of assuming missing values are zero', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $payload = financialPlanPayload();
    unset($payload['inputs']['pf1_rate']);

    $this->post(route('finance.plans.store'), $payload)
        ->assertSessionHasErrors(['input_percent.pf1_rate']);

    expect(ProjectFinancialPlan::query()->count())->toBe(0);
});

it('resumes a partial financial schema without dropping data and tolerates repeated execution', function (?string $jsonType) {
    $user = $this->signInBiddingUser('finance', 'MMC');
    $migration = require base_path('database/migrations/2026_10_16_074412_create_project_financial_plan_tables.php');
    $migration->down();

    Schema::create('project_financial_plans', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('company_id');
        $table->unsignedInteger('project_id')->nullable();
        $table->foreignId('project_information_id')->nullable();
        $table->foreignId('lot_id')->nullable();
        $table->foreignId('ppl_form_id')->nullable();
        $table->string('name');
        $table->string('status', 24)->default('draft');
        $table->foreignId('created_by');
        $table->foreignId('updated_by');
        $table->timestamps();
    });
    $planId = DB::table('project_financial_plans')->insertGetId([
        'company_id' => $user->currentCompany()->company_id,
        'project_id' => null,
        'project_information_id' => null,
        'lot_id' => null,
        'ppl_form_id' => null,
        'name' => 'Preserved partial record',
        'status' => 'draft',
        'created_by' => $user->user_id,
        'updated_by' => $user->user_id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $schema = Schema::getFacadeRoot();
    $schemaProxy = Mockery::mock($schema);
    $schemaProxy->shouldReceive('getColumns')->andReturnUsing(function (string $table) use ($schema, $jsonType): array {
        return array_map(function (array $column) use ($jsonType): array {
            if (in_array($column['name'], ['input_data', 'calculation_results', 'assumptions_snapshot', 'factory_cost_snapshot', 'source_snapshot'], true)) {
                $column['type'] = $jsonType ?? $column['type'];
            }

            return $column;
        }, $schema->getColumns($table));
    });
    Schema::swap($schemaProxy);

    $migration->up();
    $migration->up();

    Schema::table('project_financial_plans', function (Blueprint $table): void {
        $table->dropIndex('project_financial_plans_project_index');
    });
    $preview = DB::connection()->pretend(fn (): mixed => $migration->up());

    expect(DB::table('project_financial_plans')->where('id', $planId)->value('name'))->toBe('Preserved partial record')
        ->and(Schema::hasTable('project_financial_plan_versions'))->toBeTrue()
        ->and(Schema::hasTable('project_financial_plan_cost_items'))->toBeTrue()
        ->and(collect($preview)->pluck('query')->implode("\n"))->toContain('project_financial_plans_project_index')
        ->and(Schema::hasIndex('project_financial_plans', 'project_financial_plans_project_index'))->toBeFalse()
        ->and(Schema::hasIndex('project_financial_plans', ['company_id', 'status', 'updated_at']))->toBeTrue()
        ->and(count(Schema::getForeignKeys('project_financial_plans')))->toBe(7);

    $migration->up();
    expect(Schema::hasIndex('project_financial_plans', 'project_financial_plans_project_index'))->toBeTrue();
})->with([
    'native JSON column metadata' => [null],
    'MariaDB JSON columns reported as longtext' => ['longtext'],
]);

it('rejects incompatible financial JSON columns without losing stored versions', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $this->post(route('finance.plans.store'), financialPlanPayload())->assertRedirect();
    $version = ProjectFinancialPlan::query()->sole()->versions()->sole();
    $schema = Schema::getFacadeRoot();
    $schemaProxy = Mockery::mock($schema);
    $schemaProxy->shouldReceive('getColumns')->andReturnUsing(function (string $table) use ($schema): array {
        return array_map(function (array $column): array {
            if ($column['name'] === 'input_data') {
                $column['type'] = 'integer';
            }

            return $column;
        }, $schema->getColumns($table));
    });
    Schema::swap($schemaProxy);
    $migration = require base_path('database/migrations/2026_10_16_074412_create_project_financial_plan_tables.php');

    expect(fn () => $migration->up())
        ->toThrow(RuntimeException::class, 'input_data has type integer (expected json)');

    $this->assertDatabaseHas('project_financial_plan_versions', $version->getRawOriginal());
});

it('creates later immutable versions instead of overwriting the prior financial estimate', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $this->post(route('finance.plans.store'), financialPlanPayload())->assertRedirect();
    $plan = ProjectFinancialPlan::query()->sole();
    $originalResult = $plan->versions()->firstOrFail()->calculation_results['ppl'];

    $payload = financialPlanPayload([
        'name' => $plan->name,
        'inputs' => ['contract_amount' => '224000.00'],
        'change_summary' => 'Updated contract estimate',
    ]);
    $this->put(route('finance.plans.update', $plan), $payload)->assertRedirect(route('finance.plans.show', $plan));

    expect($plan->fresh()->versions()->count())->toBe(2)
        ->and($plan->fresh()->versions()->first()->version_number)->toBe(2)
        ->and($plan->fresh()->versions()->reorder('version_number')->first()->calculation_results['ppl'])->toBe($originalResult)
        ->and($plan->fresh()->latestVersion->calculation_results['net_sales'])->toBe('200000.00');
});

it('supports existing project links and optional bidding lots without changing project implementation status', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $project = makeLegacyProject();
    $bidding = ProjectInformation::query()->create([
        'project_id' => (string) $project->project_id,
        'project_name' => 'Procurement lot group',
        'procuring_entity' => 'Test agency',
        'approved_budget_contract_abc' => 100000,
        'status' => 'Awarded',
    ]);
    $lot = ProjectLot::query()->create(['project_id' => $bidding->id, 'lot_no' => '1']);
    $payload = financialPlanPayload([
        'project_id' => $project->project_id,
        'project_information_id' => $bidding->id,
        'lot_id' => $lot->id,
    ]);

    $this->post(route('finance.plans.store'), $payload)->assertRedirect();

    $plan = ProjectFinancialPlan::query()->sole();
    expect($plan->project_id)->toBe($project->project_id)
        ->and($plan->project_information_id)->toBe($bidding->id)
        ->and($plan->lot_id)->toBe($lot->id)
        ->and($plan->project->status)->toBe('Ongoing')
        ->and($plan->bidding->status)->toBe('Awarded');
});

it('opens a prefilled PPL for a draft bid without an implementation project', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $bidding = ProjectInformation::query()->create([
        'project_id' => 'DRAFT-PPL',
        'project_name' => 'Draft bid for financial planning',
        'status' => 'Draft',
        'approved_budget_contract_abc' => '120000.00',
    ]);
    $createUrl = route('finance.plans.create', ['bidding' => $bidding->getKey()]);

    $this->get(route('bidding.show', $bidding))->assertOk()
        ->assertSee('Create PPL')
        ->assertSee($createUrl);

    $this->get($createUrl)->assertOk()
        ->assertViewHas('selectedBidding', fn (ProjectInformation $selected): bool => $selected->is($bidding))
        ->assertViewHas('defaultInputs', fn (array $inputs): bool => $inputs['abc'] === '120000.00')
        ->assertSee($bidding->project_name)
        ->assertSee('name="project_information_id" value="'.$bidding->getKey().'"', false);

    $this->post(route('finance.plans.store'), financialPlanPayload([
        'project_information_id' => $bidding->getKey(),
    ]))->assertRedirect();
    $plan = ProjectFinancialPlan::query()->sole();
    expect($plan->project_id)->toBeNull()
        ->and($plan->project_information_id)->toBe($bidding->getKey())
        ->and($bidding->fresh()->status)->toBe('Draft');

    $this->get(route('bidding.show', $bidding))->assertOk()
        ->assertSee('View PPL')
        ->assertSee(route('finance.plans.show', $plan))
        ->assertDontSee('Create PPL');
});

it('creates one finance PPL for the canonical awarded project and its awarded lot group', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $bidding = ProjectInformation::query()->create([
        'project_id' => '502698', 'project_code' => 'SME2', 'project_name' => 'SME2 award',
        'reference_no' => 'PH-502698', 'procuring_entity' => 'Department of Education',
        'approved_budget_contract_abc' => '595782000.00', 'contract_amount' => '557856078.56', 'status' => 'Awarded',
    ]);
    $project = Project::query()->create([
        'project_information_id' => $bidding->id, 'ref_no' => 'PH-502698', 'project_code' => 'SME2',
        'project_name' => 'SME2 award', 'agency' => 'Department of Education', 'contract_amount' => '557856078.56',
        'ABC' => '595782000.00', 'status' => 'Pending',
    ]);
    foreach (['2', '9', '11'] as $lotNumber) {
        ProjectLot::query()->create(['project_id' => $bidding->id, 'lot_no' => $lotNumber, 'is_awarded' => true]);
    }
    ProjectLot::query()->create(['project_id' => $bidding->id, 'lot_no' => '12', 'is_awarded' => false]);

    $this->get(route('bidding.show', $bidding))->assertOk()
        ->assertSee('Create PPL')
        ->assertSee(route('finance.projects.ppl.create', $project))
        ->assertDontSee('View PPL');

    $this->post(route('finance.projects.ppl.create', $project))->assertRedirect();
    $plan = ProjectFinancialPlan::query()->sole();
    $this->get(route('bidding.show', $bidding))->assertOk()
        ->assertSee('View PPL')
        ->assertSee(route('finance.plans.show', $plan))
        ->assertDontSee('Create PPL');

    $this->post(route('finance.projects.ppl.create', $project))->assertRedirect(route('finance.plans.show', $plan));
    expect($plan->versions()->count())->toBe(1);

    $this->put(route('finance.plans.update', $plan), financialPlanPayload([
        'project_id' => $project->project_id,
        'project_information_id' => $bidding->id,
        'inputs' => ['contract_amount' => '1.00', 'abc' => '2.00'],
    ]))->assertRedirect();

    expect($plan->lot_group_key)->toBe('2|9|11')
        ->and($plan->versions()->count())->toBe(2)
        ->and($plan->latestVersion->input_data['linked_award']['contract_amount'])->toBe('557856078.56')
        ->and($plan->latestVersion->calculation_results['contract_amount'])->toBe('557856078.56')
        ->and($plan->latestVersion->calculation_results['abc'])->toBe('595782000.00')
        ->and($plan->latestVersion->input_data['reconciliation_alert'])->toMatchArray([
            'tracker_abc' => '595782000.00', 'workbook_abc' => '595782408.27', 'difference' => '408.27',
        ])
        ->and($project->fresh()->contract_amount)->toBe('557856078.56')
        ->and((float) $project->fresh()->ABC)->toBe(595782000.0);
});

it('enforces finance access when creating an awarded project PPL', function () {
    $this->signInBiddingUser('user', 'MMC');
    $bidding = ProjectInformation::query()->create([
        'project_id' => '502698', 'project_name' => 'Awarded', 'approved_budget_contract_abc' => '12.00', 'status' => 'Awarded',
    ]);
    $project = Project::query()->create([
        'project_information_id' => $bidding->id, 'ref_no' => 'PH-502698', 'project_code' => 'SME2',
        'project_name' => 'Awarded', 'agency' => 'Agency', 'contract_amount' => '10.00', 'ABC' => '12.00', 'status' => 'Awarded',
    ]);
    ProjectLot::query()->create(['project_id' => $bidding->id, 'lot_no' => '2', 'is_awarded' => true]);

    $this->get(route('bidding.show', $bidding))->assertForbidden();
    $this->post(route('finance.projects.ppl.create', $project))->assertForbidden();

    expect(ProjectFinancialPlan::query()->count())->toBe(0);
});

it('keeps blank actuals incomplete and totals complete actual costs once using decimal arithmetic', function () {
    $user = $this->signInBiddingUser('finance', 'MMC');
    $payload = financialPlanPayload(['actual_inputs' => ['revenue' => '', 'factory_cost' => '']]);
    $this->post(route('finance.plans.store'), $payload)->assertRedirect();
    $plan = ProjectFinancialPlan::query()->sole();
    expect($plan->latestVersion->input_data['actual_summary']['status'])->toBe('incomplete_actuals')
        ->and($plan->latestVersion->input_data['actual_summary']['cost_of_sales'])->toBeNull();

    $payload['actual_inputs'] = [
        'revenue' => '100.00', 'factory_cost' => '0.10', 'logistics' => '0.20', 'brokerage' => '0.30',
        'financing' => '0.40', 'other_costs' => '0.50', 'operating_expenses' => '2.25',
    ];
    $this->put(route('finance.plans.update', $plan), $payload)->assertRedirect();

    expect($plan->fresh()->latestVersion->input_data['actual_summary'])
        ->toMatchArray(['cost_of_sales' => '1.50', 'net_sales' => null, 'gross_profit' => null, 'net_profit' => null])
        ->and($plan->fresh()->latestVersion->created_by)->toBe($user->getKey());
});

it('uses summed awarded project amounts for portfolio margins and excludes unawarded bids', function () {
    $user = $this->signInBiddingUser('finance', 'MMC');
    $companyId = (int) $user->currentCompany()->company_id;
    foreach ([
        ['Awarded A', 'Ongoing', 'Awarded', '100.00', '10.00', '5.00'],
        ['Awarded B', 'Ongoing', 'Awarded', '300.00', '90.00', '45.00'],
        ['Unawarded C', 'Ongoing', 'Draft', '100.00', '100.00', '100.00'],
    ] as [$name, $projectStatus, $biddingStatus, $sales, $gross, $ppl]) {
        $bidding = ProjectInformation::query()->create([
            'project_id' => $name, 'project_name' => $name, 'approved_budget_contract_abc' => '1.00', 'status' => $biddingStatus,
        ]);
        $project = Project::query()->create([
            'project_information_id' => $bidding->id, 'ref_no' => $name, 'project_code' => $name,
            'project_name' => $name, 'agency' => 'Agency', 'contract_amount' => '1.00', 'ABC' => '1.00', 'status' => $projectStatus,
        ]);
        $plan = ProjectFinancialPlan::query()->create([
            'company_id' => $companyId, 'project_id' => $project->project_id, 'project_information_id' => $bidding->id,
            'lot_group_key' => '1', 'name' => $name, 'status' => 'draft', 'created_by' => $user->getKey(), 'updated_by' => $user->getKey(),
        ]);
        $plan->versions()->create([
            'version_number' => 1, 'status' => 'draft', 'input_data' => ['actual_summary' => ['status' => 'incomplete_actuals']],
            'calculation_results' => ['net_sales' => $sales, 'gross_profit' => $gross, 'ppl' => $ppl], 'created_by' => $user->getKey(),
        ]);
    }

    $this->get(route('finance.ppl.dashboard'))->assertOk()->assertSee('25.00%')->assertSee('12.50%');
});

it('shows linked implementation status and all bidding PPL and lot sources in MMC monitoring', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $bidding = ProjectInformation::query()->create([
        'project_id' => 'SME-2025-2-9-11',
        'project_code' => 'SME 2',
        'project_name' => 'SME 2025 2, 9, 11',
        'procuring_entity' => 'Department of Education',
        'approved_budget_contract_abc' => '157751301.52',
        'status' => 'Draft',
    ]);
    $project = Project::query()->create([
        'project_information_id' => $bidding->id,
        'ref_no' => 'SME-MONITORING-001',
        'project_code' => 'SME 2',
        'project_name' => 'SME 2025 2, 9, 11',
        'agency' => 'Department of Education',
        'contract_amount' => '150000000.00',
        'ABC' => '157751301.52',
        'status' => 'Implementation',
    ]);
    $lot = ProjectLot::query()->create(['project_id' => $bidding->id, 'lot_no' => '2']);
    $pplForm = PplForm::query()->create([
        'project_code' => 'SME 2025 2, 9, 11',
        'lot_number' => '2',
        'project_title' => 'SME 2025 2, 9, 11',
        'abc' => '157751301.52',
    ]);

    $this->post(route('finance.plans.store'), financialPlanPayload([
        'project_id' => $project->project_id,
        'project_information_id' => $bidding->id,
        'lot_id' => $lot->id,
        'ppl_form_id' => $pplForm->id,
    ]))->assertRedirect();
    MmcPplSourceLink::query()->create([
        'company_id' => auth()->user()->currentCompany()->company_id,
        'ppl_form_id' => $pplForm->id,
        'project_id' => $project->project_id,
        'project_information_id' => $bidding->id,
        'bidding_lot_id' => $lot->id,
        'match_status' => 'verified',
        'match_origin' => 'manual',
    ]);

    $this->get(route('finance.ppl.dashboard'))
        ->assertOk()
        ->assertSee('Implementation')
        ->assertSee('Bid: SME 2025 2, 9, 11')
        ->assertSee('PPL: SME 2025 2, 9, 11 / Lot 2')
        ->assertSee('Bidding lot 2');

    $plan = ProjectFinancialPlan::query()->sole();

    expect($bidding->fresh()->status)->toBe('Draft')
        ->and($project->fresh()->status)->toBe('Implementation')
        ->and((float) $pplForm->fresh()->abc)->toBe(157751301.52)
        ->and($plan->project_id)->toBe($project->project_id)
        ->and($plan->project_information_id)->toBe($bidding->id)
        ->and($plan->lot_id)->toBe($lot->id)
        ->and($plan->ppl_form_id)->toBe($pplForm->id);
});

it('resolves the legacy bidding link by the shared project identifier when the foreign key column is absent', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $project = makeLegacyProject();
    $project->forceFill(['project_id' => 502682])->save();
    $bidding = ProjectInformation::query()->create([
        'project_id' => '502682',
        'project_name' => 'SME 2025 2, 9, 11',
        'procuring_entity' => 'Department of Education',
        'approved_budget_contract_abc' => '157751301.52',
        'status' => 'Draft',
    ]);

    Schema::table('projects', function (Blueprint $table): void {
        $table->dropForeign(['project_information_id']);
        $table->dropUnique('projects_bidding_link_unique');
        $table->dropColumn('project_information_id');
    });

    expect($project->fresh()->bidding?->id)->toBe($bidding->id)
        ->and($bidding->fresh()->implementationProject?->project_id)->toBe(502682);
});

it('fills blank ABC and contract inputs from selected MMC sources and preserves entered values', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $bidding = ProjectInformation::query()->create([
        'project_id' => 'BID-'.fake()->unique()->numerify('####'),
        'project_name' => 'Awarded procurement record',
        'procuring_entity' => 'Test agency',
        'approved_budget_contract_abc' => '250000.00',
        'contract_amount' => '224000.00',
        'status' => 'Awarded',
    ]);
    $pplForm = PplForm::query()->create([
        'project_code' => 'HIST-ABC',
        'lot_number' => '1',
        'project_title' => 'Historical PPL source',
        'abc' => '200000.00',
    ]);
    $payload = financialPlanPayload([
        'project_information_id' => $bidding->id,
        'ppl_form_id' => $pplForm->id,
    ]);
    unset($payload['inputs']['abc'], $payload['inputs']['contract_amount']);

    $this->post(route('finance.plans.store'), $payload)->assertRedirect();

    $version = ProjectFinancialPlan::query()->sole()->latestVersion;
    expect($version->input_data['inputs']['abc'])->toBe('250000.00')
        ->and($version->input_data['inputs']['contract_amount'])->toBe('224000.00')
        ->and($version->input_data['source_mapping']['abc'])->toBe([
            'source' => 'bidding_document',
            'record_id' => (string) $bidding->id,
            'value' => '250000.00',
        ])
        ->and($version->input_data['source_mapping']['contract_amount']['source'])->toBe('bidding_document');

    $manualPayload = financialPlanPayload([
        'name' => 'Manually overridden estimate',
        'project_information_id' => $bidding->id,
        'inputs' => ['abc' => '175000.00', 'contract_amount' => '196000.00'],
    ]);
    $this->post(route('finance.plans.store'), $manualPayload)->assertRedirect();

    $manualVersion = ProjectFinancialPlan::query()->where('name', 'Manually overridden estimate')->sole()->latestVersion;
    expect($manualVersion->input_data['inputs']['abc'])->toBe('175000.00')
        ->and($manualVersion->input_data['inputs']['contract_amount'])->toBe('196000.00')
        ->and($manualVersion->input_data['source_mapping'])->toBe([]);

    $project = makeLegacyProject(['ABC' => '180000.00', 'contract_amount' => '168000.00']);
    $projectPayload = financialPlanPayload([
        'name' => 'Implementation source estimate',
        'project_id' => $project->project_id,
    ]);
    unset($projectPayload['inputs']['abc'], $projectPayload['inputs']['contract_amount']);
    $this->post(route('finance.plans.store'), $projectPayload)->assertRedirect();

    $projectVersion = ProjectFinancialPlan::query()->where('name', 'Implementation source estimate')->sole()->latestVersion;
    expect($projectVersion->input_data['inputs']['abc'])->toBe('180000')
        ->and($projectVersion->input_data['inputs']['contract_amount'])->toBe('168000.00')
        ->and($projectVersion->input_data['source_mapping']['abc']['record_id'])->toBe((string) $project->project_id);
});

it('makes all existing MMC PPL records available as financial plan sources without changing them', function () {
    $this->signInBiddingUser('finance', 'MMC');
    foreach (range(1, 174) as $index) {
        PplForm::query()->create([
            'project_code' => 'HIST-'.$index,
            'lot_number' => '1',
            'project_title' => 'Historical PPL '.$index,
            'abc' => 100000,
        ]);
    }

    $this->get(route('finance.plans.create'))
        ->assertOk()
        ->assertViewHas('pplForms', fn ($pplForms): bool => $pplForms->count() === 174);

    expect(PplForm::query()->count())->toBe(174);
});

it('keeps historical PPL records and manually created projects independent of financial drafts', function () {
    $historical = PplForm::query()->create([
        'project_code' => 'HIST-1', 'lot_number' => '1', 'project_title' => 'Historical PPL', 'abc' => 250000,
    ]);
    $project = makeLegacyProject();

    expect($historical->fresh()->project_code)->toBe('HIST-1')
        ->and($project->fresh()->status)->toBe('Ongoing')
        ->and(ProjectFinancialPlan::query()->count())->toBe(0);
});

it('validates and persists PPL form fields using the actual database column names', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $this->post(route('ppl_forms.store'), [
        'project_code' => 'PPL-NEW', 'lot_number' => '1', 'project_title' => 'PPL validation case',
        'project_id_no' => 'ID-8', 'region' => 'Region VII', 'bid_opening' => '2026-10-01',
        'abc' => '200000.00', 'lcb_abc' => '190000.00', 'delivery_days_after_production' => '20',
        'pf1_contract_amt' => '1.50', 'full_payment_after_delivery' => '150', 'year_of_revenue_recognition' => '2026',
    ])->assertRedirect(route('ppl_forms.index'));

    $pplForm = PplForm::query()->sole();
    expect((float) $pplForm->lcb_abc)->toBe(190000.0)
        ->and($pplForm->delivery_days_after_production)->toBe(20)
        ->and((int) $pplForm->full_payment_after_delivery)->toBe(150)
        ->and((float) $pplForm->pf1_contract_amt)->toBe(1.5);

    $this->post(route('ppl_forms.store'), [
        'project_code' => 'PPL-INVALID', 'lot_number' => '2', 'project_title' => 'Invalid',
        'abc' => '-1', 'delivery_days_after_production' => '-2', 'full_payment_after_delivery' => '0.5',
    ])->assertSessionHasErrors(['abc', 'delivery_days_after_production', 'full_payment_after_delivery']);
    expect(PplForm::query()->count())->toBe(1);
});

it('shows workbook input columns on the create page and rejects rates the PPL schema would round', function () {
    $this->signInBiddingUser('finance', 'MMC');

    $this->get(route('ppl_forms.create'))
        ->assertOk()
        ->assertSee('1. FORM source')
        ->assertSee('name="source_project_information_id"', false)
        ->assertSee('name="lcb_abc"', false)
        ->assertSee('name="pf3_contract_amt"', false)
        ->assertSee('name="allowance_tax_lawyer"', false)
        ->assertSee('name="year_of_revenue_recognition"', false)
        ->assertSee('name="bidder"', false)
        ->assertSee('name="authorized_signatory"', false)
        ->assertSee('Project Code, Project ID No., ABC, and financial assumptions stay Finance-controlled');

    $payload = [
        'project_code' => 'SME 2026',
        'lot_number' => '4',
        'project_title' => 'SME 2026 Lot 4',
        'abc' => '327523242.63',
        'lcb_abc' => '0.2202',
        'pf3_contract_amt' => '',
    ];

    $this->post(route('ppl_forms.store'), $payload)->assertSessionHasErrors('lcb_abc');
    expect(PplForm::query()->count())->toBe(0);

    $this->post(route('ppl_forms.store'), array_replace($payload, ['lcb_abc' => '0.22']))
        ->assertRedirect(route('ppl_forms.index'));

    $form = PplForm::query()->sole();
    expect((string) $form->project_code)->toBe('SME 2026')
        ->and((string) $form->lot_number)->toBe('4')
        ->and((float) $form->lcb_abc)->toBe(0.22)
        ->and($form->pf3_contract_amt)->toBeNull();
});

it('prefills verified PPL project and lot fields from the existing MMC Operations Bidding Form', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $bidding = ProjectInformation::query()->create([
        'project_id' => 'PHILGEPS-501',
        'project_name' => 'SME 2025 2, 9, 11',
        'procuring_entity' => 'Fixture Agency',
        'approved_budget_contract_abc' => '500000.00',
        'region' => 'Region IV-A',
        'date_of_bid_opening' => '2026-09-10',
        'status' => 'Draft',
    ]);
    $lot = ProjectLot::query()->create([
        'project_id' => $bidding->id,
        'lot_no' => 'Lot 2',
        'region' => 'Region V',
    ]);

    $this->get(route('ppl_forms.source', [$bidding, $lot]))
        ->assertOk()
        ->assertExactJson([
            'project_title' => 'SME 2025 2, 9, 11',
            'lot_number' => 'Lot 2',
            'region' => 'Region V',
            'bid_opening' => '2026-09-10',
        ]);

    $this->get(route('ppl_forms.create'))
        ->assertOk()
        ->assertSee('bidding_source')
        ->assertSee('ABC, and financial assumptions stay Finance-controlled');

    expect($bidding->fresh()->status)->toBe('Draft')
        ->and(PplForm::query()->count())->toBe(0);
});

it('rejects a lot that belongs to another bidding project when prefilling PPL fields', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $bidding = ProjectInformation::query()->create([
        'project_id' => 'PHILGEPS-502', 'project_name' => 'Source A', 'approved_budget_contract_abc' => '100.00',
    ]);
    $otherBidding = ProjectInformation::query()->create([
        'project_id' => 'PHILGEPS-503', 'project_name' => 'Source B', 'approved_budget_contract_abc' => '100.00',
    ]);
    $lot = ProjectLot::query()->create(['project_id' => $otherBidding->id, 'lot_no' => 'Lot 1']);

    $this->get(route('ppl_forms.source', [$bidding, $lot]))->assertNotFound();
});

it('reuses a verified Project List legacy lot when the bidding record has no bidding lots', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $project = Project::query()->create([
        'project_name' => 'SME 2025 2, 9, 11',
        'project_code' => null,
        'ref_no' => 'PROJECT-LIST-502698',
        'agency' => 'Fixture Agency',
        'contract_amount' => '500000.00',
        'ABC' => '600000.00',
        'status' => 'Implementation',
        'keystage' => false,
    ]);
    $bidding = ProjectInformation::query()->create([
        'project_id' => (string) $project->project_id,
        'project_name' => 'SME 2025 2, 9, 11',
        'approved_budget_contract_abc' => '600000.00',
        'status' => 'Draft',
    ]);
    $legacyLot = LegacyLot::query()->create([
        'project_id' => $project->project_id,
        'lot_name' => '2',
        'contract_no' => 'TENDER-LOT-2',
    ]);

    $this->get(route('ppl_forms.legacy_source', [$bidding, $project, $legacyLot]))
        ->assertOk()
        ->assertExactJson([
            'project_title' => 'SME 2025 2, 9, 11',
            'lot_number' => '2',
            'region' => null,
            'bid_opening' => null,
        ]);

    $this->get(route('ppl_forms.create'))
        ->assertOk()
        ->assertSee('Project List Lot 2');
    expect($project->fresh()->status)->toBe('Implementation')
        ->and($bidding->fresh()->status)->toBe('Draft');
});

it('keeps the PPL source prefill endpoint inside the MMC finance workspace', function () {
    $bidding = ProjectInformation::query()->create([
        'project_id' => 'PHILGEPS-504', 'project_name' => 'MMC Source', 'approved_budget_contract_abc' => '100.00',
    ]);
    $lot = ProjectLot::query()->create(['project_id' => $bidding->id, 'lot_no' => 'Lot 1']);

    $this->signInBiddingUser('finance', 'MI');
    $this->get(route('ppl_forms.source', [$bidding, $lot]))->assertForbidden();

    $this->signInBiddingUser('user', 'MMC');
    $this->get(route('ppl_forms.source', [$bidding, $lot]))->assertForbidden();
});

it('denies non-finance users and isolates plans between company workspaces', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $this->post(route('finance.plans.store'), financialPlanPayload())->assertRedirect();
    $plan = ProjectFinancialPlan::query()->sole();
    $this->signInBiddingUser('finance', 'MI');
    $this->get(route('finance.plans.show', $plan))->assertNotFound();
    $this->put(route('finance.plans.update', $plan), financialPlanPayload())->assertNotFound();

    $this->signInBiddingUser('user', 'MMC');
    $this->get(route('finance.plans.index'))->assertForbidden();
    $this->post(route('finance.plans.store'), financialPlanPayload())->assertForbidden();

});

it('restricts legacy PPL forms to the MMC company context while keeping MI standalone planning available', function () {
    $this->signInBiddingUser('finance', 'MI');
    $this->get(route('ppl_forms.index'))->assertForbidden();
    $this->get(route('ppl_forms.create'))->assertForbidden();

    $this->get(route('finance.plans.create'))
        ->assertOk()
        ->assertViewHas('pplForms', fn ($pplForms): bool => $pplForms->isEmpty());

    $this->post(route('finance.plans.store'), financialPlanPayload(['name' => 'MI standalone draft']))
        ->assertRedirect();

    expect(ProjectFinancialPlan::query()->sole()->company_id)
        ->toBe(auth()->user()->currentCompany()->company_id);
});

it('uses the persisted company policy instead of a submitted company identifier', function (string $companyCode, string $expectedAllowance, string $expectedBase) {
    $this->signInBiddingUser('finance', $companyCode);
    $payload = financialPlanPayload([
        'name' => 'MI tax lawyer calculation policy',
        'inputs' => [
            'contract_amount' => '1120000.00',
            'abc' => '750000.00',
            'tax_lawyer_rate' => '0.05',
        ],
    ]);
    $payload['company_code'] = $companyCode === 'MMC' ? 'MI' : 'MMC';

    $this->post(route('finance.plans.store'), $payload)->assertRedirect();

    $plan = ProjectFinancialPlan::query()->sole();
    $version = $plan->latestVersion;
    expect($plan->company_id)->toBe(auth()->user()->currentCompany()->company_id)
        ->and($version->calculation_results['net_sales'])->toBe('1000000.00')
        ->and($version->calculation_results['costs']['tax_lawyer_allowance'])->toBe($expectedAllowance)
        ->and($version->assumptions_snapshot['formula_manifest']['tax_lawyer_allowance'])->toBe('tax_lawyer_rate * '.$expectedBase);
})->with([
    ['MMC', '37500.00', 'ABC'],
    ['MI', '50000.00', 'net_sales'],
]);

it('handles missing optional bidding and project source columns without database errors', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $project = makeLegacyProject();
    $bidding = ProjectInformation::query()->create([
        'project_id' => (string) $project->project_id,
        'project_name' => 'Optional fields unavailable',
        'procuring_entity' => 'Test agency',
        'approved_budget_contract_abc' => '250000.00',
        'contract_amount' => '224000.00',
        'status' => 'Awarded',
    ]);
    $pplForm = PplForm::query()->create([
        'project_code' => 'HIST-OPTIONAL',
        'lot_number' => '1',
        'project_title' => 'Historical PPL fallback',
        'abc' => '200000.00',
    ]);

    Schema::table('projects', function (Blueprint $table): void {
        $table->dropColumn(['ABC', 'contract_amount']);
    });
    Schema::table('project_information', function (Blueprint $table): void {
        $table->dropColumn('contract_amount');
    });

    $this->get(route('finance.plans.create'))->assertOk();
    $payload = financialPlanPayload([
        'project_id' => $project->project_id,
        'project_information_id' => $bidding->id,
        'ppl_form_id' => $pplForm->id,
    ]);
    unset($payload['inputs']['abc'], $payload['inputs']['contract_amount']);

    $this->from(route('finance.plans.create'))
        ->post(route('finance.plans.store'), $payload)
        ->assertRedirect(route('finance.plans.create'))
        ->assertSessionHasErrors('inputs.contract_amount');

    expect(ProjectFinancialPlan::query()->count())->toBe(0);
});

it('ignores client supplied status changes so a financial draft cannot alter project lifecycle status', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $project = makeLegacyProject(['status' => 'Ongoing']);
    $payload = financialPlanPayload(['project_id' => $project->project_id]);
    $payload['status'] = 'approved';

    $this->post(route('finance.plans.store'), $payload)->assertRedirect();

    expect(ProjectFinancialPlan::query()->sole()->status)->toBe('draft')
        ->and($project->fresh()->status)->toBe('Ongoing');
});

it('snapshots a selected MI factory cost without replacing the manual project-level factory total', function () {
    $this->signInBiddingUser('finance', 'MI');
    $productId = DB::table('mi_products')->insertGetId([
        'main_category' => 'Testing',
        'item_name' => 'Education kit component',
        'created_at' => now(),
        'updated_at' => now(),
    ], 'product_id');
    $product = MI_Product::query()->findOrFail($productId);
    $factoryCost = $product->factoryCosts()->create([
        'factory_name' => 'Factory A',
        'factory_cost' => '1250.00',
        'currency' => 'PHP',
        'effective_date' => '2026-09-01',
        'remarks' => 'Quoted cost',
        'is_primary' => true,
    ]);
    $payload = financialPlanPayload(['inputs' => ['factory_cost_id' => $factoryCost->id]]);

    $this->post(route('finance.plans.store'), $payload)->assertRedirect();

    $version = ProjectFinancialPlan::query()->sole()->versions()->sole();
    expect($version->factory_cost_snapshot['id'])->toBe($factoryCost->id)
        ->and($version->factory_cost_snapshot['product_name'])->toBe('Education kit component')
        ->and($version->factory_cost_snapshot['factory_cost'])->toBe('1250.00')
        ->and($version->input_data['inputs']['factory_cost'])->toBe('50000.00');
});

it('imports PPL rows by header name and preserves numeric zero values', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $csv = implode("\n", [
        'PROJECT CODE,LOT #,PROJECT TITLE,PROJECT ID NO.,REGION,BID OPENING,ABC,BIDDER,AUTHORIZED SIGNATORY',
        'PPL-CSV-1,1,CSV PPL Record,ID-CSV,Region IV,2026-10-01,0,Vendor,Authorized Person',
    ]);

    $this->post(route('ppl_forms.import'), ['file' => UploadedFile::fake()->createWithContent('ppl.csv', $csv)])
        ->assertRedirect()
        ->assertSessionHas('success', 'Import completed. Inserted: 1 | Failed: 0');

    $record = PplForm::query()->sole();
    expect($record->project_code)->toBe('PPL-CSV-1')
        ->and((float) $record->abc)->toBe(0.0)
        ->and($record->authorized_signatory)->toBe('Authorized Person');
});

it('shows a company-scoped finance dashboard using the latest version for each plan', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $this->post(route('finance.plans.store'), financialPlanPayload())->assertRedirect();
    $plan = ProjectFinancialPlan::query()->sole();
    $this->signInBiddingUser('finance', 'MI');
    $this->post(route('finance.plans.store'), financialPlanPayload(['name' => 'MI standalone estimate']))->assertRedirect();

    $this->get(route('finance.dashboard'))
        ->assertOk()
        ->assertViewHas('planCount', 1)
        ->assertViewHas('draftCount', 1)
        ->assertViewHas('recentPlans', fn ($plans): bool => $plans->count() === 1 && $plans->first()->name === 'MI standalone estimate');
});

it('filters MMC PPL monitoring by historical revenue year and linked project status', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $project = makeLegacyProject(['status' => 'Ongoing']);
    $pplForm = PplForm::query()->create([
        'project_code' => 'PPL-2026',
        'lot_number' => '1',
        'project_title' => 'Monitoring source',
        'abc' => '100000.00',
        'year_of_revenue_recognition' => '2026',
    ]);
    $payload = financialPlanPayload([
        'project_id' => $project->project_id,
        'ppl_form_id' => $pplForm->id,
    ]);
    unset($payload['inputs']['abc']);
    $this->post(route('finance.plans.store'), $payload)->assertRedirect();
    $plan = ProjectFinancialPlan::query()->sole();
    MmcPplSourceLink::query()->create([
        'company_id' => auth()->user()->currentCompany()->company_id,
        'ppl_form_id' => $pplForm->id,
        'project_id' => $project->project_id,
        'match_status' => 'verified',
        'match_origin' => 'manual',
    ]);

    $this->get(route('finance.ppl.dashboard', ['year' => '2026', 'status' => 'Ongoing']))
        ->assertOk()
        ->assertSee('ABC')
        ->assertSee('Factory cost')
        ->assertSee('Operating expenses')
        ->assertSee('Net profit after tax')
        ->assertSee('Version / sources')
        ->assertViewHas('monitoringPlans', fn ($plans): bool => $plans->count() === 1 && $plans->first()->is($plan))
        ->assertViewHas('isMmcPplWorkspace', true);
});

it('soft deletes eligible MMC financial plans while retaining source forms and versions', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $pplForm = PplForm::query()->create(['project_code' => 'PPL-KEEP', 'lot_number' => '2', 'project_title' => 'Retained source']);
    $payload = financialPlanPayload(['ppl_form_id' => $pplForm->id]);
    $this->post(route('finance.plans.store'), $payload)->assertRedirect();
    $plan = ProjectFinancialPlan::query()->with('versions')->sole();
    $versionCount = $plan->versions->count();

    $this->get(route('finance.plans.show', $plan))->assertOk();
    $this->get(route('finance.plans.edit', $plan))->assertOk();
    $this->delete(route('finance.plans.destroy', $plan))->assertRedirect(route('finance.dashboard'));

    expect(ProjectFinancialPlan::query()->find($plan->id))->toBeNull()
        ->and(ProjectFinancialPlan::withTrashed()->findOrFail($plan->id)->deleted_by)->toBe(auth()->id())
        ->and(ProjectFinancialPlan::withTrashed()->findOrFail($plan->id)->versions()->count())->toBe($versionCount)
        ->and(PplForm::query()->find($pplForm->id))->not->toBeNull();

    $this->get(route('finance.dashboard'))->assertOk()->assertDontSee('Pre-award profitability estimate');
});

it('rejects MMC plan deletion from unauthorized and MI company contexts', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $this->post(route('finance.plans.store'), financialPlanPayload())->assertRedirect();
    $plan = ProjectFinancialPlan::query()->sole();

    $this->signInBiddingUser('user', 'MMC');
    $this->delete(route('finance.plans.destroy', $plan))->assertForbidden();

    $this->signInBiddingUser('finance', 'MI');
    $this->delete(route('finance.plans.destroy', $plan))->assertForbidden();
    expect(ProjectFinancialPlan::query()->find($plan->id))->not->toBeNull();
});

it('rejects cross-company and non-draft plan deletion', function () {
    $this->signInBiddingUser('finance', 'MI');
    $this->post(route('finance.plans.store'), financialPlanPayload())->assertRedirect();
    $miPlan = ProjectFinancialPlan::query()->sole();

    $this->signInBiddingUser('finance', 'MMC');
    $this->delete(route('finance.plans.destroy', $miPlan))->assertNotFound();
    $this->post(route('finance.plans.store'), financialPlanPayload(['name' => 'Not eligible']))->assertRedirect();
    $draft = ProjectFinancialPlan::query()->where('name', 'Not eligible')->firstOrFail();
    $draft->update(['status' => 'approved']);
    $this->delete(route('finance.plans.destroy', $draft))->assertStatus(409);
    expect(ProjectFinancialPlan::query()->find($miPlan->id))->not->toBeNull()
        ->and(ProjectFinancialPlan::query()->find($draft->id))->not->toBeNull();
});

it('searches monitoring by plan name and renders long project names with compact actions', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $projectName = str_repeat('A very long MMC project name ', 8);
    $project = makeLegacyProject(['project_name' => $projectName]);
    $this->post(route('finance.plans.store'), financialPlanPayload([
        'name' => 'Searchable monitoring plan',
        'project_id' => $project->project_id,
    ]))->assertRedirect();

    $this->get(route('finance.ppl.dashboard', ['search' => 'Searchable monitoring']))
        ->assertOk()
        ->assertSee('Searchable monitoring plan')
        ->assertSee('line-clamp-2')
        ->assertSee('title="'.$projectName.'"', false)
        ->assertSee('Actions')
        ->assertSee('Delete financial plan?');

    $this->get(route('finance.ppl.dashboard', ['search' => 'no matching plan']))
        ->assertOk()
        ->assertSee('No financial plans match these monitoring filters.');
});

it('paginates monitoring results while keeping search and filters in the query string', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $userId = auth()->id();
    $companyId = auth()->user()->currentCompany()->company_id;
    foreach (range(1, 26) as $number) {
        $project = makeLegacyProject(['status' => 'Implementation']);
        ProjectFinancialPlan::query()->create([
            'company_id' => $companyId,
            'project_id' => $project->project_id,
            'name' => 'Pageable plan '.$number,
            'status' => 'draft',
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);
    }

    $this->get(route('finance.ppl.dashboard', ['search' => 'Pageable plan', 'status' => 'Implementation', 'page' => 2]))
        ->assertOk()
        ->assertViewHas('monitoringPlans', fn ($plans): bool => $plans->count() === 1
            && $plans->currentPage() === 2
            && $plans->total() === 26
            && str_contains($plans->url(1), 'search=Pageable%20plan')
            && str_contains($plans->url(1), 'status=Implementation'));
});

it('filters PPL monitoring by Project List status and keeps financial status independent', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $userId = auth()->id();
    $companyId = auth()->user()->currentCompany()->company_id;
    $project = makeLegacyProject(['status' => 'Implementation']);
    ProjectFinancialPlan::query()->create([
        'company_id' => $companyId,
        'project_id' => $project->project_id,
        'name' => 'Status source plan',
        'status' => 'draft',
        'created_by' => $userId,
        'updated_by' => $userId,
    ]);

    $this->get(route('finance.ppl.dashboard', ['status' => 'Implementation']))
        ->assertOk()
        ->assertViewHas('monitoringPlans', fn ($plans): bool => $plans->total() === 1);
    $this->get(route('finance.ppl.dashboard', ['status' => 'draft']))
        ->assertOk()
        ->assertViewHas('monitoringPlans', fn ($plans): bool => $plans->total() === 0);
});

it('exports the MMC monitoring report with saved calculations version and source references', function () {
    $this->signInBiddingUser('finance', 'MMC');
    $project = makeLegacyProject(['project_name' => 'Report source project']);
    $pplForm = PplForm::query()->create([
        'project_code' => 'PPL-REPORT',
        'lot_number' => '4',
        'project_title' => 'Report source project',
        'abc' => '100000.00',
        'year_of_revenue_recognition' => '2026',
    ]);
    $payload = financialPlanPayload([
        'project_id' => $project->project_id,
        'ppl_form_id' => $pplForm->id,
    ]);
    unset($payload['inputs']['abc']);
    $this->post(route('finance.plans.store'), $payload)->assertRedirect();
    MmcPplSourceLink::query()->create([
        'company_id' => auth()->user()->currentCompany()->company_id,
        'ppl_form_id' => $pplForm->id,
        'project_id' => $project->project_id,
        'match_status' => 'verified',
        'match_origin' => 'manual',
    ]);

    $response = $this->get(route('finance.plans.monitoring.export', ['year' => '2026', 'status' => 'Ongoing']))
        ->assertOk()
        ->assertDownload('mmc-ppl-monitoring.csv');

    ob_start();
    $response->sendContent();
    $csv = ob_get_clean();
    $csvRows = array_map('str_getcsv', array_filter(explode("\n", str_replace("\r", '', $csv))));
    $headers = array_map(fn (string $header): string => ltrim($header, "\xEF\xBB\xBF"), $csvRows[0]);
    $row = array_combine($headers, $csvRows[1]);

    expect($row['Project'])->toBe('Report source project')
        ->and($row['Lot'])->toBe('4')
        ->and($row['Revenue year'])->toBe('2026')
        ->and($row['ABC'])->toBe('120000.00')
        ->and($row['Contract amount'])->toBe('112000.00')
        ->and($row['Output VAT'])->toBe('12000.00')
        ->and($row['Net sales'])->toBe('100000.00')
        ->and($row['Factory cost'])->toBe('50000.00')
        ->and($row['Operating expenses'])->toBe('0.00')
        ->and($row['Version'])->toBe('1')
        ->and($row['Project ID'])->toBe((string) $project->project_id)
        ->and($row['PPL Form ID'])->toBe((string) $pplForm->id);

    $this->signInBiddingUser('finance', 'MI');
    $this->get(route('finance.plans.monitoring.export'))->assertForbidden();
});
