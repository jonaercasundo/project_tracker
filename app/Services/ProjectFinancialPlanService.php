<?php

namespace App\Services;

use App\Models\Company;
use App\Models\MI_Product_Factory_Cost;
use App\Models\PplForm;
use App\Models\Project;
use App\Models\ProjectFinancialPlan;
use App\Models\ProjectFinancialPlanVersion;
use App\Models\ProjectInformation;
use App\Models\ProjectLot;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ProjectFinancialPlanService
{
    /** @var array<string, string> */
    private const INPUT_DEFAULTS = [
        'importation_vat_rate' => '0.13',
        'sales_vat_rate' => '0.12',
    ];

    /** @var array<string, string> */
    private const COST_LABELS = [
        'factory_cost' => 'Factory Cost',
        'pf1' => 'PF1',
        'pf2' => 'PF2',
        'pf3' => 'PF3',
        'll_commission' => 'LL Commission',
        'interest_dst_working_capital' => 'Interest & DST for Working Capital',
        'shipping_brokerage' => 'Shipping / Brokerage',
        'logistics' => 'Logistics (Door to Door)',
        'warehouse_rental' => 'Warehouse Rental',
        'other_expenses' => 'Other Expenses',
        'manpower' => 'Manpower / Others',
        'assembly_service_center' => 'Assembly / Service Center',
        'research_and_development' => 'R&D (Samples, Courier Cost)',
        'facilitation' => 'Facilitation',
        'tax_lawyer_allowance' => 'Allowance for Tax Lawyer',
        'municipal_tax' => 'Business Permit / Municipal Tax',
        'performance_bond' => 'Performance Bond',
        'goods_insurance' => 'Goods Insurance',
        'additional_costs' => 'Additional Costs',
    ];

    /** @var array<string, string> */
    private const WORKBOOK_REFERENCES = [
        'factory_cost' => 'PPL!I:I · FACTORY COST',
        'pf1' => 'PPL!K:K · PF1',
        'pf2' => 'PPL!L:L · PF2',
        'pf3' => 'PPL!M:M · PF3',
        'll_commission' => 'PPL!N:N · LL COM',
        'interest_dst_working_capital' => 'PPL!O:O · INTEREST & DST FOR WORKING CAPITAL',
        'shipping_brokerage' => 'PPL!P:P · SHIPPING / BROKERAGE',
        'logistics' => 'PPL!Q:Q · LOGISTICS (DOOR TO DOOR)',
        'warehouse_rental' => 'PPL!R:R · WAREHOUSE RENTAL',
        'other_expenses' => 'PPL!S:S · OTHER EXPENSES',
        'manpower' => 'PPL!T:T · MANPOWER / OTHERS',
        'assembly_service_center' => 'PPL!U:U · ASSEMBLY / SERVICE CENTER',
        'research_and_development' => 'PPL!V:V · R&D',
        'facilitation' => 'PPL!W:W · FACILITATION',
        'tax_lawyer_allowance' => 'PPL!X:X · ALLOWANCE FOR TAX LAWYER',
        'municipal_tax' => 'PPL!Y:Y · BUSINESS PERMIT / MUNICIPAL TAX',
        'performance_bond' => 'PPL!Z:Z · PERFORMANCE BOND',
        'goods_insurance' => 'PPL!AA:AA · GOODS INSURANCE',
    ];

    /** @var array<string, string> */
    private const COST_RATE_INPUTS = [
        'pf1' => 'pf1_rate', 'pf2' => 'pf2_rate', 'pf3' => 'pf3_rate',
        'll_commission' => 'll_commission_rate', 'interest_dst_working_capital' => 'interest_dst_rate',
        'logistics' => 'logistics_rate', 'other_expenses' => 'other_expenses_rate',
        'manpower' => 'manpower_rate', 'assembly_service_center' => 'assembly_rate',
        'research_and_development' => 'rd_rate', 'facilitation' => 'facilitation_rate',
        'tax_lawyer_allowance' => 'tax_lawyer_rate',
    ];

    public function __construct(private ProjectFinancialPlanCalculator $calculator) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $user, int $companyId): ProjectFinancialPlan
    {
        return DB::transaction(function () use ($data, $user, $companyId): ProjectFinancialPlan {
            $this->authorizeLinkedSources($data, $companyId);
            $this->resolveLotProjectInformation($data);
            $plan = ProjectFinancialPlan::query()->create([
                ...Arr::only($data, ['project_id', 'project_information_id', 'lot_id', 'ppl_form_id']),
                'mmc_ppl_source_link_id' => $this->verifiedPplSourceLinkId($data, $companyId),
                'company_id' => $companyId,
                'name' => $data['name'],
                'status' => 'draft',
                'created_by' => $user->getKey(),
                'updated_by' => $user->getKey(),
            ]);

            $this->createVersion($plan, $data, $user, 1);

            return $plan->load(['latestVersion', 'project', 'bidding', 'lot']);
        }, 3);
    }

    /** @param array<string, mixed> $data */
    public function update(ProjectFinancialPlan $plan, array $data, User $user, int $companyId): ProjectFinancialPlan
    {
        return DB::transaction(function () use ($plan, $data, $user, $companyId): ProjectFinancialPlan {
            $lockedPlan = ProjectFinancialPlan::query()
                ->forCompany($companyId)
                ->whereKey($plan->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $data['actual_inputs'] ??= $lockedPlan->latestVersion?->input_data['actual_inputs'] ?? [];

            if ($lockedPlan->lot_group_key !== null) {
                $linkedProject = Project::query()->findOrFail($lockedPlan->project_id);
                $linkedBidding = $linkedProject->bidding;
                if ($linkedBidding?->status !== 'Awarded') {
                    throw ValidationException::withMessages(['project_id' => 'The linked project is no longer awarded. Finance must review this PPL before updating it.']);
                }
                $data['project_id'] = $lockedPlan->project_id;
                $data['project_information_id'] = $lockedPlan->project_information_id;
                $data['lot_id'] = null;
                $data['ppl_form_id'] = null;
                $data['inputs']['abc'] = (string) $linkedBidding->approved_budget_contract_abc;
                $data['inputs']['contract_amount'] = (string) $linkedBidding->contract_amount;
                $data['linked_award'] = $lockedPlan->latestVersion?->input_data['linked_award'] ?? null;
                $data['reconciliation_alert'] = $lockedPlan->latestVersion?->input_data['reconciliation_alert'] ?? null;
            }

            $this->authorizeLinkedSources($data, $companyId);
            $this->resolveLotProjectInformation($data);
            $lockedPlan->fill([
                ...Arr::only($data, ['project_id', 'project_information_id', 'lot_id', 'ppl_form_id']),
                'mmc_ppl_source_link_id' => $this->verifiedPplSourceLinkId($data, $companyId),
                'name' => $data['name'],
                'updated_by' => $user->getKey(),
            ])->save();

            $nextVersion = ((int) $lockedPlan->versions()->max('version_number')) + 1;
            $this->createVersion($lockedPlan, $data, $user, $nextVersion);

            return $lockedPlan->fresh()->load(['latestVersion', 'project', 'bidding', 'lot']);
        }, 3);
    }

    /** @param array<string, mixed> $data */
    private function createVersion(ProjectFinancialPlan $plan, array $data, User $user, int $versionNumber): ProjectFinancialPlanVersion
    {
        $inputs = array_replace(self::INPUT_DEFAULTS, Arr::except($data['inputs'], ['factory_cost_id']));
        foreach ($data['input_percent'] ?? [] as $key => $percentage) {
            if ($percentage !== null && $percentage !== '') {
                $inputs[$key] = $this->discountFraction($percentage);
            }
        }
        $lotRevenues = $inputs['lot_revenues'] ?? [];
        if (array_key_exists('bid_discount_percent', $inputs)) {
            if ($inputs['bid_discount_percent'] !== null && $inputs['bid_discount_percent'] !== '') {
                $inputs['bid_discount'] = $this->discountFraction($inputs['bid_discount_percent']);
            }
            unset($inputs['bid_discount_percent']);
        }
        foreach ($lotRevenues as &$lotRevenue) {
            if (array_key_exists('bid_discount_percent', $lotRevenue)) {
                if ($lotRevenue['bid_discount_percent'] !== null && $lotRevenue['bid_discount_percent'] !== '') {
                    $lotRevenue['bid_discount'] = $this->discountFraction($lotRevenue['bid_discount_percent']);
                }
                unset($lotRevenue['bid_discount_percent']);
            }
        }
        unset($lotRevenue);
        if ($lotRevenues !== []) {
            $inputs['lot_revenues'] = $lotRevenues;
        }

        $revenueTotals = null;
        if ($lotRevenues !== []) {
            $abcTotal = BigDecimal::zero();
            $discountTotal = BigDecimal::zero();
            $contractTotal = BigDecimal::zero();
            $netSalesTotal = BigDecimal::zero();
            $outputVatTotal = BigDecimal::zero();
            $vatDivisor = BigDecimal::one()->plus((string) ($inputs['sales_vat_rate'] ?? '0.12'));

            foreach ($lotRevenues as $lotRevenue) {
                $lotAbc = BigDecimal::of((string) $lotRevenue['abc'])->toScale(2, RoundingMode::HALF_UP);
                $discountRate = BigDecimal::of((string) ($lotRevenue['bid_discount'] ?? '0'));
                $discountTotal = $discountTotal->plus($lotAbc->multipliedBy($discountRate));
                $abcTotal = $abcTotal->plus($lotAbc);
                $confirmedContract = $lotRevenue['confirmed_contract_amount'] ?? null;
                $lotContract = $confirmedContract !== null && $confirmedContract !== ''
                    ? BigDecimal::of((string) $confirmedContract)->toScale(2, RoundingMode::HALF_UP)
                    : $lotAbc->multipliedBy(BigDecimal::one()->minus($discountRate))->toScale(2, RoundingMode::HALF_UP);
                $lotNetSales = $lotContract->dividedBy($vatDivisor, 2, RoundingMode::HALF_UP);
                $lotOutputVat = $lotContract->minus($lotNetSales);
                $contractTotal = $contractTotal->plus($lotContract);
                $netSalesTotal = $netSalesTotal->plus($lotNetSales);
                $outputVatTotal = $outputVatTotal->plus($lotOutputVat);
            }

            $inputs['abc'] = (string) $abcTotal->toScale(2, RoundingMode::HALF_UP);
            $inputs['bid_discount'] = $abcTotal->isGreaterThan('0')
                ? (string) $discountTotal->dividedBy($abcTotal, 6, RoundingMode::HALF_UP)
                : '0';
            $inputs['contract_amount'] = (string) $contractTotal->toScale(2, RoundingMode::HALF_UP);
            $revenueTotals = [
                'contract_amount' => $inputs['contract_amount'],
                'output_vat' => (string) $outputVatTotal->toScale(2, RoundingMode::HALF_UP),
                'net_sales' => (string) $netSalesTotal->toScale(2, RoundingMode::HALF_UP),
            ];
        }
        [$inputs, $pplForm, $sourceMapping] = $this->populateKnownSourceInputs($inputs, $data);
        if (($inputs['contract_amount'] ?? '') === '' && ($inputs['bid_discount'] ?? '') !== '' && ($inputs['abc'] ?? '') !== '') {
            $inputs['contract_amount'] = (string) BigDecimal::of((string) $inputs['abc'])
                ->multipliedBy(BigDecimal::one()->minus((string) $inputs['bid_discount']))
                ->toScale(2, RoundingMode::HALF_UP);
        }
        $requiredInputs = [
            'abc', 'factory_cost', 'pf1_rate', 'pf2_rate', 'pf3_rate',
            'll_commission_rate', 'interest_dst_rate', 'shipping_containers', 'rate_per_container',
            'logistics_rate', 'warehouse_area', 'warehouse_rent_per_sqm', 'warehouse_months',
            'other_expenses_rate', 'manpower_rate', 'assembly_rate', 'rd_rate', 'facilitation_rate',
            'tax_lawyer_rate', 'opex_rate', 'income_tax_rate', 'incentive_rate',
            'importation_vat_rate', 'sales_vat_rate',
        ];
        $missingInputs = array_filter($requiredInputs, fn (string $key): bool => ! array_key_exists($key, $inputs) || $inputs[$key] === null || $inputs[$key] === '');
        if ($missingInputs !== []) {
            $errors = [];
            foreach ($missingInputs as $key) {
                $errors['inputs.'.$key] = 'Enter a value from this project’s PPL assumptions. Use 0 when Finance confirms the item does not apply.';
            }

            throw ValidationException::withMessages($errors);
        }
        if (($inputs['contract_amount'] ?? '') === '') {
            throw ValidationException::withMessages(['inputs.contract_amount' => 'Enter a confirmed contract amount or an ABC and bid discount for an estimate.']);
        }
        $companyCode = $this->calculationCompanyCode($plan);
        $assumptions = array_replace($this->calculator->defaultAssumptions(), $data['assumptions'] ?? []);
        foreach ($data['assumption_percent'] ?? [] as $key => $percent) {
            if ($percent !== null && $percent !== '') {
                $assumptions[$key] = (string) BigDecimal::of((string) $percent)
                    ->dividedBy('100', 8, RoundingMode::HALF_UP)
                    ->stripTrailingZeros();
            }
        }
        $additionalCosts = $data['cost_items'] ?? [];
        foreach ($additionalCosts as &$cost) {
            $cost['category'] ??= 'other_expenses';
        }
        unset($cost);
        $formulaManifest = $this->calculator->formulaManifest($companyCode);
        $results = $this->calculator->calculate($companyCode, $inputs, $assumptions, $additionalCosts);
        if ($revenueTotals !== null) {
            $results['net_sales'] = $revenueTotals['net_sales'];
            $results['output_vat'] = $revenueTotals['output_vat'];
        }
        $factoryCostSnapshot = $this->factoryCostSnapshot($inputs, $data);

        $version = $plan->versions()->create([
            'version_number' => $versionNumber,
            'status' => 'draft',
            'change_summary' => $data['change_summary'] ?? ($versionNumber === 1 ? 'Initial financial draft' : 'Updated financial draft'),
            'input_data' => [
                'inputs' => $inputs,
                'timeline_financing' => $data['timeline_financing'] ?? [],
                'revenue_totals' => $revenueTotals,
                'actual_inputs' => $data['actual_inputs'] ?? [],
                'actual_summary' => $this->actualSummary($data['actual_inputs'] ?? []),
                'linked_award' => $data['linked_award'] ?? null,
                'reconciliation_alert' => $data['reconciliation_alert'] ?? null,
                'additional_cost_items' => $additionalCosts,
                'source_ppl_form' => $pplForm?->getAttributes(),
                'source_mapping' => $sourceMapping,
            ],
            'calculation_results' => $results,
            'assumptions_snapshot' => [
                'workbook' => 'PPL MONITORING_24 (Autosaved).xlsx',
                'worksheet' => 'PPL / 1. FORM / 2. FACTORY COST / 3. MUNICIPAL TAX & INSURANCE',
                'rates' => $assumptions,
                'formula_manifest' => $formulaManifest,
                'corrections' => [
                    $companyCode === 'MMC'
                        ? 'Tax lawyer allowance uses ABC per MMC workbook PPL column X.'
                        : 'Tax lawyer allowance uses net sales under the existing MI calculation policy.',
                    'Municipal tax uses first-tier and excess rates only on their corresponding portions of net sales.',
                    'Zero net sales returns a null margin instead of a spreadsheet division error.',
                ],
            ],
            'factory_cost_snapshot' => $factoryCostSnapshot,
            'created_by' => $user->getKey(),
        ]);

        foreach ($results['costs'] as $category => $amount) {
            if ($category === 'additional_costs') {
                continue;
            }

            $rateInput = self::COST_RATE_INPUTS[$category] ?? null;
            $version->costItems()->create([
                'category' => $category,
                'label' => self::COST_LABELS[$category] ?? str($category)->replace('_', ' ')->title()->toString(),
                'amount' => $amount,
                'calculation_basis' => $category,
                'rate' => $rateInput ? ($inputs[$rateInput] ?? null) : null,
                'source_type' => 'workbook_formula',
                'source_reference' => self::WORKBOOK_REFERENCES[$category] ?? 'PPL worksheet financial summary',
                'source_snapshot' => ['formula' => $formulaManifest[$category] ?? null],
            ]);
        }

        foreach ($additionalCosts as $cost) {
            $version->costItems()->create([
                'category' => 'additional_cost',
                'label' => $cost['label'],
                'amount' => $cost['amount'],
                'source_type' => $cost['source_type'] ?? null,
                'source_reference' => $cost['source_reference'] ?? null,
                'source_snapshot' => ['entry_type' => 'user_supplied'],
            ]);
        }

        return $version;
    }

    /** @param array<string, string|int|float|null> $actuals
     * @return array{status: string, cost_of_sales: ?string, net_sales: null, gross_profit: null, net_profit: null}
     */
    private function actualSummary(array $actuals): array
    {
        $costFields = ['factory_cost', 'logistics', 'brokerage', 'financing', 'other_costs'];
        $costsComplete = $actuals !== [] && ($actuals['revenue'] ?? null) !== null && ($actuals['revenue'] ?? '') !== '';
        foreach ($costFields as $field) {
            $costsComplete = $costsComplete && array_key_exists($field, $actuals) && $actuals[$field] !== null && $actuals[$field] !== '';
        }
        $complete = $costsComplete && ($actuals['operating_expenses'] ?? null) !== null && ($actuals['operating_expenses'] ?? '') !== '';

        $costOfSales = null;
        if ($costsComplete) {
            $costTotal = BigDecimal::zero();
            foreach ($costFields as $field) {
                $costTotal = $costTotal->plus((string) $actuals[$field]);
            }
            $costOfSales = (string) $costTotal->toScale(2, RoundingMode::HALF_UP);
        }

        return [
            'status' => $complete ? 'incomplete_formula_review' : 'incomplete_actuals',
            'cost_of_sales' => $costOfSales,
            'net_sales' => null,
            'gross_profit' => null,
            'net_profit' => null,
        ];
    }

    /**
     * Fill only blank ABC and contract inputs from explicitly linked MMC records.
     * User-entered values remain authoritative and are preserved in each version.
     *
     * @param  array<string, mixed>  $inputs
     * @param  array<string, mixed>  $data
     * @return array{array<string, mixed>, ?PplForm, array<string, array{source: string, record_id: string, value: string}>}
     */
    private function populateKnownSourceInputs(array $inputs, array $data): array
    {
        $project = ! empty($data['project_id']) ? Project::query()->findOrFail($data['project_id']) : null;
        $bidding = ! empty($data['project_information_id'])
            ? ProjectInformation::query()->findOrFail($data['project_information_id'])
            : null;
        $pplForm = ! empty($data['ppl_form_id']) ? PplForm::query()->findOrFail($data['ppl_form_id']) : null;

        $sourceCandidates = [
            'abc' => [
                ['source' => 'bidding_document', 'record' => $bidding, 'value' => $bidding?->approved_budget_contract_abc],
                ['source' => 'implementation_project', 'record' => $project, 'value' => $project?->ABC],
                ['source' => 'ppl_form', 'record' => $pplForm, 'value' => $pplForm?->abc],
            ],
            'contract_amount' => [
                ['source' => 'bidding_document', 'record' => $bidding, 'value' => $bidding?->contract_amount],
                ['source' => 'implementation_project', 'record' => $project, 'value' => $project?->contract_amount],
            ],
        ];
        $sourceMapping = [];

        foreach ($sourceCandidates as $inputKey => $candidates) {
            if (isset($inputs[$inputKey]) && $inputs[$inputKey] !== '') {
                continue;
            }

            foreach ($candidates as $candidate) {
                $value = $candidate['value'];
                if ($value === null || $value === '') {
                    continue;
                }

                $inputs[$inputKey] = (string) $value;
                $sourceMapping[$inputKey] = [
                    'source' => $candidate['source'],
                    'record_id' => (string) $candidate['record']->getKey(),
                    'value' => (string) $value,
                ];
                break;
            }
        }

        return [$inputs, $pplForm, $sourceMapping];
    }

    private function calculationCompanyCode(ProjectFinancialPlan $plan): string
    {
        $companyCode = Company::query()->whereKey($plan->company_id)->value('code');
        if (! in_array($companyCode, ['MMC', 'MI'], true)) {
            throw ValidationException::withMessages([
                'company_id' => 'Financial calculations require a supported MMC or MI company context.',
            ]);
        }

        return $companyCode;
    }

    /** @param array<string, mixed> $data */
    private function resolveLotProjectInformation(array &$data): void
    {
        if (! empty($data['lot_id'])) {
            $lot = ProjectLot::query()->findOrFail($data['lot_id']);
            if (! empty($data['project_information_id']) && (int) $data['project_information_id'] !== (int) $lot->project_id) {
                throw ValidationException::withMessages(['lot_id' => 'The selected lot does not belong to the selected bidding document.']);
            }

            $data['project_information_id'] = $lot->project_id;
        }
    }

    /** @param array<string, mixed> $data */
    private function authorizeLinkedSources(array $data, int $companyId): void
    {
        $companyCode = Company::query()->whereKey($companyId)->value('code');
        if ($companyCode !== 'MMC' && (isset($data['project_id']) || isset($data['project_information_id']) || isset($data['lot_id']) || isset($data['ppl_form_id']))) {
            throw ValidationException::withMessages(['project_id' => 'Project, bidding, and legacy PPL records are currently owned by the MMC workspace.']);
        }

        if ($companyCode === 'MMC') {
            foreach ([
                ['projects', Project::class, $data['project_id'] ?? null],
                ['project_information', ProjectInformation::class, $data['project_information_id'] ?? null],
                ['ppl_forms', PplForm::class, $data['ppl_form_id'] ?? null],
            ] as [$table, $model, $recordId]) {
                if ($recordId === null || ! Schema::hasColumn($table, 'company_id')) {
                    continue;
                }

                $owner = $model::query()->whereKey($recordId)->value('company_id');
                if ($owner !== null && (int) $owner !== $companyId) {
                    throw ValidationException::withMessages(['project_id' => 'A linked project, bidding record, or PPL Form belongs to a different company.']);
                }
            }

            if (! empty($data['project_id']) && ! empty($data['project_information_id'])) {
                $project = Project::query()->findOrFail($data['project_id']);
                $bidding = ProjectInformation::query()->findOrFail($data['project_information_id']);
                $isRelated = Schema::hasColumn('projects', 'project_information_id') && $project->project_information_id !== null
                    ? (int) $project->project_information_id === (int) $bidding->getKey()
                    : is_numeric($bidding->project_id) && (string) $project->getKey() === trim((string) $bidding->project_id);
                if (! $isRelated) {
                    throw ValidationException::withMessages(['project_information_id' => 'The selected bidding record does not have a verified relationship to the selected Project List record.']);
                }
            }
        }

        if (! empty($data['inputs']['factory_cost_id']) && $companyCode !== 'MI') {
            throw ValidationException::withMessages(['inputs.factory_cost_id' => 'MI factory-cost snapshots are available only in the MI company workspace.']);
        }
    }

    /** @param array<string, mixed> $data */
    private function verifiedPplSourceLinkId(array $data, int $companyId): ?int
    {
        if (empty($data['ppl_form_id']) || ! Schema::hasTable('mmc_ppl_source_links')
            || ! Schema::hasColumn('project_financial_plans', 'mmc_ppl_source_link_id')) {
            return null;
        }

        return DB::table('mmc_ppl_source_links')
            ->where('company_id', $companyId)
            ->where('ppl_form_id', $data['ppl_form_id'])
            ->where('match_status', 'verified')
            ->value('id');
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function factoryCostSnapshot(array $inputs, array $data): array
    {
        $factoryCostId = $data['inputs']['factory_cost_id'] ?? null;
        if ($factoryCostId) {
            $factoryCost = MI_Product_Factory_Cost::query()->with('product')->findOrFail($factoryCostId);

            return [
                'source' => 'mi_product_factory_costs',
                'id' => $factoryCost->getKey(),
                'product_id' => $factoryCost->product_id,
                'product_name' => $factoryCost->product?->item_name,
                'factory_name' => $factoryCost->factory_name,
                'factory_cost' => $factoryCost->factory_cost,
                'currency' => $factoryCost->currency,
                'effective_date' => $factoryCost->effective_date?->toDateString(),
                'remarks' => $factoryCost->remarks,
                'plan_factory_cost_input' => $inputs['factory_cost'],
            ];
        }

        return [
            'source' => 'manual_project_financial_plan_input',
            'factory_cost' => $inputs['factory_cost'],
            'currency' => 'PHP',
        ];
    }

    private function discountFraction(string|int|float $percentage): string
    {
        return (string) BigDecimal::of((string) $percentage)
            ->dividedBy('100', 8, RoundingMode::HALF_UP)
            ->stripTrailingZeros();
    }
}
