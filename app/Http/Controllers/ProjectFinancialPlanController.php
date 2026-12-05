<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProjectFinancialPlanRequest;
use App\Http\Requests\UpdateProjectFinancialPlanRequest;
use App\Http\Requests\UpdateProjectFinancialPlanRevenueRequest;
use App\Models\MI_Product_Factory_Cost;
use App\Models\PplForm;
use App\Models\Project;
use App\Models\ProjectFinancialPlan;
use App\Models\ProjectInformation;
use App\Models\ProjectLot;
use App\Services\ProjectFinancialPlanCalculator;
use App\Services\ProjectFinancialPlanService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectFinancialPlanController extends Controller
{
    public function createForAwardedProject(Request $request, Project $project): RedirectResponse
    {
        abort_unless($request->user()?->hasRole('finance'), 403);
        abort_unless($request->user()?->currentCompany()?->code === 'MMC', 403);
        abort_unless(Schema::hasColumn('project_financial_plans', 'lot_group_key'), 503, 'Apply the awarded lot group migration first.');

        if (Schema::hasColumn('projects', 'company_id') && $project->company_id !== null) {
            abort_unless((int) $project->company_id === (int) $request->user()->currentCompany()->company_id, 404);
        }

        $bidding = $project->bidding;
        abort_unless($bidding?->status === 'Awarded', 404);

        $awardedLots = $bidding->lots()->where('is_awarded', true)->get(['id', 'lot_no'])
            ->sort(fn (ProjectLot $left, ProjectLot $right): int => strnatcmp((string) $left->lot_no, (string) $right->lot_no))
            ->values();
        abort_unless($awardedLots->isNotEmpty(), 409, 'This award has no confirmed awarded lots.');

        $lotGroupKey = $awardedLots->pluck('lot_no')->map(fn ($lotNumber): string => trim((string) $lotNumber))->implode('|');
        $companyId = (int) $request->user()->currentCompany()->company_id;

        $existingPlan = ProjectFinancialPlan::query()->forCompany($companyId)
            ->where('project_id', $project->getKey())->where('lot_group_key', $lotGroupKey)->first();
        if ($existingPlan !== null) {
            return redirect()->route('finance.plans.show', $existingPlan);
        }

        try {
            $plan = DB::transaction(function () use ($project, $bidding, $awardedLots, $lotGroupKey, $companyId, $request): ProjectFinancialPlan {
                $plan = ProjectFinancialPlan::query()->create([
                    'company_id' => $companyId,
                    'project_id' => $project->getKey(),
                    'project_information_id' => $bidding->getKey(),
                    'lot_group_key' => $lotGroupKey,
                    'name' => $project->project_code.' · Lot group '.$lotGroupKey,
                    'status' => 'draft',
                    'created_by' => $request->user()->getKey(),
                    'updated_by' => $request->user()->getKey(),
                ]);

                $plan->versions()->create([
                    'version_number' => 1,
                    'status' => 'draft',
                    'change_summary' => 'PPL started from an awarded project',
                    'input_data' => [
                        'inputs' => ['abc' => (string) $bidding->approved_budget_contract_abc, 'contract_amount' => (string) $bidding->contract_amount],
                        'budget_inputs' => [],
                        'actual_inputs' => [],
                        'actual_summary' => ['status' => 'incomplete_actuals', 'cost_of_sales' => null, 'net_sales' => null, 'gross_profit' => null, 'net_profit' => null],
                        'linked_award' => [
                            'project_id' => (string) $project->getKey(),
                            'bidding_id' => (string) $bidding->getKey(),
                            'lot_ids' => $awardedLots->pluck('id')->all(),
                            'lot_numbers' => $awardedLots->pluck('lot_no')->all(),
                            'abc' => (string) $bidding->approved_budget_contract_abc,
                            'contract_amount' => (string) $bidding->contract_amount,
                        ],
                        ...($project->project_code === 'SME2' && trim((string) $bidding->project_id) === '502698'
                            && number_format((float) $project->ABC, 2, '.', '') === '595782000.00'
                            ? ['reconciliation_alert' => [
                                'tracker_abc' => number_format((float) $project->ABC, 2, '.', ''),
                                'workbook_abc' => '595782408.27',
                                'difference' => '408.27',
                            ]]
                            : []),
                    ],
                    'calculation_results' => null,
                    'assumptions_snapshot' => [
                        'formula_status' => 'pending_finance_workbook_verification',
                        'note' => 'VAT, tax, incentive, and incomplete actual treatment require Finance confirmation.',
                    ],
                    'created_by' => $request->user()->getKey(),
                ]);

                return $plan;
            }, 3);
        } catch (QueryException $exception) {
            $plan = ProjectFinancialPlan::query()->forCompany($companyId)
                ->where('project_id', $project->getKey())->where('lot_group_key', $lotGroupKey)->first();
            if ($plan === null) {
                throw $exception;
            }
        }

        return redirect()->route('finance.plans.show', $plan)->with('success', 'PPL created for the awarded project and lot group.');
    }

    public function dashboard(Request $request): View
    {
        $companyId = $this->currentCompanyId();
        $isMmcPplWorkspace = $request->routeIs('finance.ppl.dashboard');
        if ($isMmcPplWorkspace) {
            abort_unless($request->user()?->currentCompany()?->code === 'MMC', 403);
            if (! Schema::hasTable('project_financial_plans') || ! Schema::hasTable('project_financial_plan_versions')
                || ! Schema::hasColumn('project_financial_plans', 'deleted_at')) {
                return view('finance.ppl_management.schema_required');
            }
        }
        $plans = ProjectFinancialPlan::query()
            ->forCompany($companyId)
            ->with(['latestVersion', 'project', 'bidding'])
            ->latest('updated_at')
            ->get();
        $totalPlans = $isMmcPplWorkspace
            ? $plans->filter(fn (ProjectFinancialPlan $plan): bool => $plan->project !== null && $plan->bidding?->status === 'Awarded')
            : $plans;
        $versions = $totalPlans->map(fn (ProjectFinancialPlan $plan) => $plan->latestVersion)
            ->filter(fn ($version): bool => $version !== null && isset($version->calculation_results['ppl']));

        $monitoringPlans = null;
        $monitoringYears = collect();
        $monitoringStatuses = collect();
        $monitoringProjects = collect();
        $monitoringLotGroups = collect();
        $portfolioSummary = ['gross_margin' => null, 'net_margin' => null, 'incomplete_actuals' => 0, 'formula_review_pending' => 0];
        $filters = ['year' => null, 'status' => null, 'search' => null, 'project' => null, 'lot_group' => null];

        if ($isMmcPplWorkspace) {
            $filters = $this->monitoringFilters($request);
            $monitoringPlans = $this->monitoringQuery($companyId, $filters)->paginate(25)->withQueryString();
            $portfolioSummary = $this->portfolioSummary($this->monitoringQuery($companyId, $filters)->get());
            $monitoringLotGroups = ProjectFinancialPlan::query()->forCompany($companyId)->whereNotNull('lot_group_key')->distinct()->orderBy('lot_group_key')->pluck('lot_group_key');
            $monitoringProjects = Project::query()->whereIn('project_id', ProjectFinancialPlan::query()->forCompany($companyId)->whereNotNull('project_id')->select('project_id'))
                ->orderBy('project_name')->get(['project_id', 'project_code', 'project_name']);
            $linkedFormYears = PplForm::query()
                ->whereIn('id', ProjectFinancialPlan::query()
                    ->forCompany($companyId)
                    ->whereNotNull('ppl_form_id')
                    ->select('ppl_form_id'))
                ->whereNotNull('year_of_revenue_recognition')
                ->distinct()
                ->orderBy('year_of_revenue_recognition')
                ->pluck('year_of_revenue_recognition');
            $importedPlanYears = Schema::hasColumn('project_financial_plans', 'revenue_year')
                ? ProjectFinancialPlan::query()->forCompany($companyId)->whereNotNull('revenue_year')->distinct()->orderBy('revenue_year')->pluck('revenue_year')
                : collect();
            $monitoringYears = $linkedFormYears->merge($importedPlanYears)->unique()->sort()->values();
            $statusQuery = Project::query()->whereNotNull('status');
            if (Schema::hasColumn('projects', 'company_id')) {
                $statusQuery->where(fn (Builder $projectQuery) => $projectQuery->whereNull('company_id')->orWhere('company_id', $companyId));
            }
            $monitoringStatuses = $statusQuery->distinct()->orderBy('status')->pluck('status');
        }

        return view('finance.dashboard', [
            'planCount' => $plans->count(),
            'draftCount' => $plans->where('status', 'draft')->count(),
            'projectCount' => $plans->whereNotNull('project_id')->pluck('project_id')->unique()->count(),
            'projectedPplTotal' => $this->sumCalculation($versions, 'ppl'),
            'recentPlans' => $plans->take(8),
            'isMmcPplWorkspace' => $isMmcPplWorkspace,
            'monitoringPlans' => $monitoringPlans,
            'monitoringYears' => $monitoringYears,
            'monitoringStatuses' => $monitoringStatuses,
            'monitoringProjects' => $monitoringProjects,
            'monitoringLotGroups' => $monitoringLotGroups,
            'portfolioSummary' => $portfolioSummary,
            'filters' => $filters,
            'hasVerifiedSourceLinks' => Schema::hasTable('mmc_ppl_source_links'),
        ]);
    }

    public function exportMonitoring(Request $request): StreamedResponse
    {
        abort_unless(request()->user()?->currentCompany()?->code === 'MMC', 403, 'MMC company context is required for PPL monitoring reports.');

        $filters = $this->monitoringFilters($request);
        $plans = $this->monitoringQuery($this->currentCompanyId(), $filters);
        $hasSourceLinks = Schema::hasTable('mmc_ppl_source_links');

        return response()->streamDownload(function () use ($plans, $hasSourceLinks): void {
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                throw new \RuntimeException('Unable to open the MMC PPL monitoring report stream.');
            }

            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, [
                'Project', 'Lot', 'Revenue year', 'Status', 'ABC', 'Contract amount', 'Output VAT', 'Net sales',
                'Factory cost', 'Total cost of sales', 'Operating expenses', 'Gross profit', 'Gross margin', 'Net profit after tax', 'Projected PPL',
                'Net margin', 'Version', 'Project ID', 'Bidding ID', 'PPL Form ID',
            ]);

            $plans->chunk(500, function ($rows) use ($output, $hasSourceLinks): void {
                foreach ($rows as $plan) {
                    $version = $plan->latestVersion;
                    $results = $version?->calculation_results ?? [];
                    $fputCsv = fn (mixed $value): mixed => is_string($value) ? $this->safeCsvValue($value) : $value;
                    $outputVat = isset($results['output_vat'])
                        ? $results['output_vat']
                        : (isset($results['contract_amount'], $results['net_sales'])
                            ? (string) BigDecimal::of((string) $results['contract_amount'])->minus((string) $results['net_sales'])->toScale(2, RoundingMode::HALF_UP)
                            : '');

                    $project = $plan->ppl_form_id !== null
                        ? ($hasSourceLinks ? $plan->pplForm?->sourceLink?->project : null)
                        : $plan->project;
                    fputcsv($output, [
                        $fputCsv($plan->project?->project_name ?? $plan->bidding?->implementationProject?->project_name ?? $plan->bidding?->project_name ?? $plan->pplForm?->project_title ?? $plan->name),
                        $plan->lot?->lot_no ?? $plan->pplForm?->lot_number,
                        $plan->revenue_year ?? $plan->pplForm?->year_of_revenue_recognition ?? data_get($version?->input_data, 'workbook_import.revenue_year'),
                        $fputCsv($project?->status ?? 'Unlinked'),
                        $results['abc'] ?? '', $results['contract_amount'] ?? '', $outputVat, $results['net_sales'] ?? '',
                        $results['factory_cost'] ?? '', $results['total_cost_of_sales'] ?? '', $results['opex'] ?? '',
                        $results['gross_profit'] ?? '', $results['gpm'] ?? '',
                        $results['net_profit_after_tax'] ?? '', $results['ppl'] ?? '', $results['npm'] ?? '',
                        $version?->version_number, $plan->project_id, $plan->project_information_id, $plan->ppl_form_id,
                    ]);
                }
            });

            fclose($output);
        }, 'mmc-ppl-monitoring.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function index(): View
    {
        $plans = ProjectFinancialPlan::query()
            ->forCompany($this->currentCompanyId())
            ->with(['latestVersion', 'project'])
            ->withCount('versions')
            ->latest('updated_at')
            ->paginate(20);

        return view('finance.project-financial-plans.index', compact('plans'));
    }

    public function create(Request $request): View
    {
        if (! $request->filled('bidding')) {
            return view('finance.project-financial-plans.form', $this->formData());
        }

        $company = $request->user()?->currentCompany();
        abort_unless($request->user()?->hasRole('finance') && $company?->code === 'MMC', 403);

        $bidding = ProjectInformation::query()->findOrFail($request->integer('bidding'));
        abort_if($bidding->company_id !== null && (int) $bidding->company_id !== (int) $company->company_id, 404);

        $data = $this->formData();
        $data['selectedBidding'] = $bidding;
        $data['defaultInputs']['abc'] = $bidding->approved_budget_contract_abc ?? '';
        $data['defaultInputs']['contract_amount'] = $bidding->contract_amount ?? '';

        return view('finance.project-financial-plans.form', $data);
    }

    public function store(StoreProjectFinancialPlanRequest $request, ProjectFinancialPlanService $service): RedirectResponse
    {
        $plan = $service->create($request->validated(), $request->user(), $this->currentCompanyId());

        return redirect()->route('finance.plans.show', $plan)->with('success', 'Financial draft created.');
    }

    public function show(ProjectFinancialPlan $financialPlan): View
    {
        $plan = $this->scopedPlan($financialPlan)->load(['project', 'bidding', 'lot', 'pplForm', 'versions.costItems']);

        return view('finance.project-financial-plans.show', compact('plan'));
    }

    public function edit(ProjectFinancialPlan $financialPlan): View
    {
        $plan = $this->scopedPlan($financialPlan)->load(['latestVersion', 'project', 'bidding.lots', 'lot', 'pplForm']);
        $data = $this->formData();
        $data['plan'] = $plan;
        $data['version'] = $plan->latestVersion;
        $data['inputValues'] = array_replace(
            $data['defaultInputs'],
            $plan->latestVersion?->input_data['inputs'] ?? [],
            ['factory_cost_id' => $plan->latestVersion?->factory_cost_snapshot['id'] ?? ''],
        );
        $data['assumptionValues'] = $plan->latestVersion?->assumptions_snapshot['rates'] ?? $data['defaultAssumptions'];
        $data['additionalCostItems'] = $plan->latestVersion?->input_data['additional_cost_items'] ?? [];

        $lotNumbers = collect($plan->latestVersion?->input_data['linked_award']['lot_numbers'] ?? explode('|', (string) $plan->lot_group_key))
            ->map(fn ($number): string => trim((string) $number))
            ->filter()
            ->values();
        $projectCodes = collect([$plan->project?->project_code, $plan->bidding?->project_code, $plan->pplForm?->project_code])
            ->filter(fn ($value): bool => is_string($value) && trim($value) !== '')
            ->map(fn (string $value): string => trim($value))
            ->unique()
            ->values();
        $projectTitles = collect([$plan->project?->project_name, $plan->bidding?->project_name, $plan->pplForm?->project_title])
            ->filter(fn ($value): bool => is_string($value) && trim($value) !== '')
            ->map(fn (string $value): string => trim($value))
            ->unique()
            ->values();
        $lotForms = collect();
        if ($plan->lot_group_key !== null && $lotNumbers->isNotEmpty() && ($projectCodes->isNotEmpty() || $projectTitles->isNotEmpty())) {
            $lotFormQuery = PplForm::query()->whereIn('lot_number', $lotNumbers);
            if (Schema::hasColumn('ppl_forms', 'company_id')) {
                $companyId = $this->currentCompanyId();
                $lotFormQuery->where(fn (Builder $query) => $query->whereNull('company_id')->orWhere('company_id', $companyId));
            }
            $lotFormQuery->where(function (Builder $query) use ($projectCodes, $projectTitles): void {
                if ($projectCodes->isNotEmpty()) {
                    $query->whereIn('project_code', $projectCodes);
                }
                if ($projectTitles->isNotEmpty()) {
                    $method = $projectCodes->isNotEmpty() ? 'orWhereIn' : 'whereIn';
                    $query->{$method}('project_title', $projectTitles);
                }
            });
            $lotForms = $lotFormQuery->with(['financialPlans' => fn ($plans) => $plans
                ->where('company_id', $this->currentCompanyId())
                ->with('latestVersion')])->get();
        }

        $parentInputs = $data['inputValues'];
        $parentResults = $plan->latestVersion?->calculation_results ?? [];
        $parentAbc = (float) ($parentInputs['abc'] ?? 0);
        $parentContract = (float) ($parentInputs['contract_amount'] ?? 0);
        $parentDiscountRate = (float) ($parentInputs['bid_discount'] ?? 0);
        $parentVatRate = (float) ($parentInputs['sales_vat_rate'] ?? '0.12');
        $parentNetSales = is_numeric($parentResults['net_sales'] ?? null)
            ? (float) $parentResults['net_sales']
            : ($parentContract / (1 + $parentVatRate));
        $contractLotReports = collect();
        foreach ($lotNumbers as $lotNumber) {
            $form = $lotForms->first(fn (PplForm $candidate): bool => (string) $candidate->lot_number === $lotNumber);
            $sourcePlan = $form?->financialPlans->count() === 1 ? $form->financialPlans->first() : null;
            $sourceVersion = $sourcePlan?->latestVersion;
            $sourceInputs = $sourceVersion?->input_data['inputs'] ?? [];
            $sourceResults = $sourceVersion?->calculation_results ?? [];
            $abc = is_numeric($sourceInputs['abc'] ?? null) ? (float) $sourceInputs['abc'] : (float) ($form?->abc ?? 0);
            $discountRate = is_numeric($sourceInputs['bid_discount'] ?? null)
                ? (float) $sourceInputs['bid_discount']
                : (float) ($form?->lcb_abc ?? 0);
            $contract = is_numeric($sourceResults['contract_amount'] ?? null)
                ? (float) $sourceResults['contract_amount']
                : round($abc * (1 - $discountRate), 2);
            $vatRate = is_numeric($sourceInputs['sales_vat_rate'] ?? null) ? (float) $sourceInputs['sales_vat_rate'] : $parentVatRate;
            $netSales = is_numeric($sourceResults['net_sales'] ?? null)
                ? (float) $sourceResults['net_sales']
                : ($contract / (1 + $vatRate));

            $contractLotReports->push([
                'lot_number' => $lotNumber,
                'has_source' => $form !== null && (is_numeric($form->abc) || is_numeric($sourceInputs['abc'] ?? null)),
                'project_code' => $form?->project_code,
                'project_title' => $form?->project_title,
                'project_id_no' => $form?->project_id_no,
                'region' => $form?->region ?? $plan->bidding?->lots->firstWhere('lot_no', $lotNumber)?->region ?? '',
                'warehouse_location' => $form?->warehouse_location ?? '',
                'abc' => $abc,
                'discount_rate' => $discountRate,
                'discount_amount' => round($abc * $discountRate, 2),
                'contract_amount' => $contract,
                'vat_rate' => $vatRate,
                'output_vat' => $contract - $netSales,
                'net_sales' => $netSales,
                'costs' => $sourceResults['costs'] ?? [],
                'total_cost_of_sales' => $sourceResults['total_cost_of_sales'] ?? null,
                'results' => $sourceResults,
                'inputs' => $sourceInputs,
                'timeline_financing_source' => [
                    'bid_opening_date' => $form?->bid_opening?->format('Y-m-d'),
                    'noa_months' => $form?->noa_months,
                    'ntp_months' => $form?->ntp_months,
                    'delivery_period_days' => $form?->delivery_period,
                    'production_lead_time_days' => $form?->production_lead_time,
                    'collection_period_days' => $form?->collection_period,
                    'forex_rate' => $form?->forex,
                    'interest_rate_per_annum_percent' => $form?->interest_rate_dst_per_annum,
                    'project_interest_rate_percent' => $form?->interest_rate_dst,
                ],
            ]);
        }
        $contractRevenueTotal = [
            'abc' => $parentAbc,
            'discount_rate' => $parentDiscountRate,
            'discount_amount' => $parentDiscountRate > 0 ? round($parentAbc * $parentDiscountRate, 2) : max(0, $parentAbc - $parentContract),
            'contract_amount' => $parentContract,
            'vat_rate' => $parentVatRate,
            'output_vat' => $parentContract - $parentNetSales,
            'net_sales' => $parentNetSales,
        ];
        if ($contractLotReports->isNotEmpty() && $contractLotReports->every(fn (array $lotReport): bool => $lotReport['has_source'])) {
            $contractRevenueTotal = [
                'abc' => $contractLotReports->sum('abc'),
                'discount_rate' => $contractLotReports->sum('abc') > 0
                    ? $contractLotReports->sum('discount_amount') / $contractLotReports->sum('abc')
                    : 0,
                'discount_amount' => $contractLotReports->sum('discount_amount'),
                'contract_amount' => $contractLotReports->sum('contract_amount'),
                'vat_rate' => $contractLotReports->sum('net_sales') > 0
                    ? ($contractLotReports->sum('contract_amount') / $contractLotReports->sum('net_sales')) - 1
                    : $parentVatRate,
                'output_vat' => $contractLotReports->sum('output_vat'),
                'net_sales' => $contractLotReports->sum('net_sales'),
            ];
        }
        if (($data['inputValues']['bid_discount'] ?? '') === '') {
            $data['inputValues']['bid_discount'] = (string) $contractRevenueTotal['discount_rate'];
        }
        $data['contractLotReports'] = $contractLotReports;
        $data['contractRevenueTotal'] = $contractRevenueTotal;
        $data['useLotRevenueTotal'] = $contractLotReports->isNotEmpty() && $contractLotReports->every(fn (array $lotReport): bool => $lotReport['has_source']);

        return view('finance.project-financial-plans.form', $data);
    }

    public function update(UpdateProjectFinancialPlanRequest $request, ProjectFinancialPlan $financialPlan, ProjectFinancialPlanService $service): RedirectResponse
    {
        $plan = $this->scopedPlan($financialPlan);
        $updated = $service->update($plan, $request->validated(), $request->user(), $this->currentCompanyId());

        return redirect()->route('finance.plans.show', $updated)->with('success', 'A new financial draft version was saved.');
    }

    public function updateRevenue(UpdateProjectFinancialPlanRevenueRequest $request, ProjectFinancialPlan $financialPlan, ProjectFinancialPlanService $service): RedirectResponse
    {
        $plan = $this->scopedPlan($financialPlan)->load('latestVersion');
        $version = $plan->latestVersion;
        abort_unless($version !== null, 409, 'Save the financial draft before updating its revenue section.');

        $storedInputData = $version->input_data ?? [];
        $inputs = array_replace($storedInputData['inputs'] ?? [], $request->validated()['inputs'] ?? []);
        $data = [
            'name' => $plan->name,
            'project_id' => $plan->project_id,
            'project_information_id' => $plan->project_information_id,
            'lot_id' => $plan->lot_id,
            'ppl_form_id' => $plan->ppl_form_id,
            'inputs' => $inputs,
            'timeline_financing' => $storedInputData['timeline_financing'] ?? [],
            'assumptions' => $version->assumptions_snapshot['rates'] ?? [],
            'cost_items' => $storedInputData['additional_cost_items'] ?? [],
            'actual_inputs' => $storedInputData['actual_inputs'] ?? [],
            'linked_award' => $storedInputData['linked_award'] ?? null,
            'reconciliation_alert' => $storedInputData['reconciliation_alert'] ?? null,
            'change_summary' => 'Revenue section updated',
        ];

        $service->update($plan, $data, $request->user(), $this->currentCompanyId());

        return redirect()->route('finance.plans.edit', $plan)->with('success', 'Revenue section saved as a new version.');
    }

    public function destroy(Request $request, ProjectFinancialPlan $financialPlan): RedirectResponse
    {
        abort_unless($request->user()?->currentCompany()?->code === 'MMC', 403, 'MMC company context is required.');

        DB::transaction(function () use ($request, $financialPlan): void {
            $plan = ProjectFinancialPlan::query()
                ->forCompany($this->currentCompanyId())
                ->whereKey($financialPlan->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($plan->status === 'draft', 409, 'Only draft financial plans can be deleted.');
            $plan->deleted_by = $request->user()->getAuthIdentifier();
            $plan->save();
            $plan->delete();
        });

        return redirect()->route('finance.dashboard')->with('success', 'Financial plan removed from active monitoring.');
    }

    /** @return array<string, mixed> */
    private function formData(): array
    {
        return [
            'factoryCosts' => $this->factoryCosts(),
            'defaultInputs' => [
                'contract_amount' => '', 'bid_discount' => '', 'abc' => '', 'factory_cost' => '',
                'pf1_rate' => '', 'pf2_rate' => '', 'pf3_rate' => '',
                'll_commission_rate' => '', 'interest_dst_rate' => '',
                'shipping_containers' => '', 'rate_per_container' => '', 'logistics_rate' => '',
                'warehouse_area' => '', 'warehouse_rent_per_sqm' => '', 'warehouse_months' => '',
                'other_expenses_rate' => '', 'manpower_rate' => '', 'assembly_rate' => '',
                'rd_rate' => '', 'facilitation_rate' => '', 'tax_lawyer_rate' => '',
                'opex_rate' => '', 'income_tax_rate' => '', 'incentive_rate' => '',
                'importation_vat_rate' => '0.13', 'sales_vat_rate' => '0.12',
            ],
            'defaultAssumptions' => app(ProjectFinancialPlanCalculator::class)->defaultAssumptions(),
        ];
    }

    private function currentCompanyId(): int
    {
        $company = request()->user()?->currentCompany();
        abort_unless($company !== null && $company->is_active, 403, 'Select an active company to access financial plans.');

        return (int) $company->company_id;
    }

    /** @return array{year?: string, status?: string, search?: string, project?: string, lot_group?: string} */
    private function monitoringFilters(Request $request): array
    {
        return $request->validate([
            'year' => ['nullable', 'digits:4'],
            'status' => ['nullable', 'string', 'max:50'],
            'search' => ['nullable', 'string', 'max:120'],
            'project' => ['nullable', 'integer', 'min:1'],
            'lot_group' => ['nullable', 'string', 'max:255'],
        ]);
    }

    /** @param array{year?: string, status?: string} $filters */
    private function monitoringQuery(int $companyId, array $filters): Builder
    {
        $projectOwnerScope = function ($projectQuery) use ($companyId): void {
            if (Schema::hasColumn('projects', 'company_id')) {
                $projectQuery->where(fn (Builder $ownerQuery) => $ownerQuery->whereNull('company_id')->orWhere('company_id', $companyId));
            }
        };
        $biddingOwnerScope = function ($biddingQuery) use ($companyId): void {
            if (Schema::hasColumn('project_information', 'company_id')) {
                $biddingQuery->where(fn (Builder $ownerQuery) => $ownerQuery->whereNull('company_id')->orWhere('company_id', $companyId));
            }
        };
        $query = ProjectFinancialPlan::query()
            ->forCompany($companyId)
            ->with([
                'latestVersion',
                'project' => $projectOwnerScope,
                'bidding' => function ($biddingQuery) use ($biddingOwnerScope, $projectOwnerScope): void {
                    $biddingOwnerScope($biddingQuery);
                    $biddingQuery->with(['implementationProject' => $projectOwnerScope]);
                },
                'lot',
                'pplForm' => function ($pplQuery) use ($companyId, $projectOwnerScope): void {
                    if (Schema::hasColumn('ppl_forms', 'company_id')) {
                        $pplQuery->where(fn (Builder $ownerQuery) => $ownerQuery->whereNull('company_id')->orWhere('company_id', $companyId));
                    }
                    if (Schema::hasTable('mmc_ppl_source_links')) {
                        $pplQuery->with(['sourceLink' => function ($links) use ($companyId, $projectOwnerScope): void {
                            $links->where('company_id', $companyId)->where('match_status', 'verified')->with(['project' => $projectOwnerScope]);
                        }]);
                    }
                },
            ])
            ->latest('updated_at');

        if (! empty($filters['year'])) {
            $query->where(function (Builder $planQuery) use ($filters): void {
                if (Schema::hasColumn('project_financial_plans', 'revenue_year')) {
                    $planQuery->where('revenue_year', $filters['year'])
                        ->orWhereHas('pplForm', fn (Builder $pplQuery) => $pplQuery->where('year_of_revenue_recognition', $filters['year']));

                    return;
                }

                $planQuery->whereHas('pplForm', fn (Builder $pplQuery) => $pplQuery->where('year_of_revenue_recognition', $filters['year']));
            });
        }

        if (! empty($filters['status'])) {
            $status = $filters['status'];
            $query->where(function (Builder $planQuery) use ($status): void {
                $planQuery->whereNull('ppl_form_id')->whereHas('project', function (Builder $projectQuery) use ($status): void {
                    $projectQuery->where('status', $status);
                    if (Schema::hasColumn('projects', 'company_id')) {
                        $projectQuery->where(fn (Builder $ownerQuery) => $ownerQuery->whereNull('company_id')->orWhere('company_id', $this->currentCompanyId()));
                    }
                });
                if (Schema::hasTable('mmc_ppl_source_links')) {
                    $planQuery->orWhereHas('pplForm.sourceLink', function (Builder $links) use ($status): void {
                        $links->where('company_id', $this->currentCompanyId())->where('match_status', 'verified')
                            ->whereHas('project', function (Builder $projects) use ($status): void {
                                $projects->where('status', $status);
                                if (Schema::hasColumn('projects', 'company_id')) {
                                    $projects->where(fn (Builder $owners) => $owners->whereNull('company_id')->orWhere('company_id', $this->currentCompanyId()));
                                }
                            });
                    });
                }
            });
        }

        if (! empty($filters['project'])) {
            $query->where('project_id', (int) $filters['project']);
        }
        if (! empty($filters['lot_group'])) {
            $query->where('lot_group_key', $filters['lot_group']);
        }

        if (! empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(function (Builder $planQuery) use ($search): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
                $planQuery->where('name', 'like', $like)
                    ->orWhereHas('project', fn (Builder $sourceQuery) => $sourceQuery->where('project_name', 'like', $like)->orWhere('project_code', 'like', $like))
                    ->orWhereHas('bidding', fn (Builder $sourceQuery) => $sourceQuery->where('project_name', 'like', $like)->orWhere('project_id', 'like', $like))
                    ->orWhereHas('pplForm', fn (Builder $sourceQuery) => $sourceQuery->where('project_title', 'like', $like)->orWhere('project_code', 'like', $like)->orWhere('lot_number', 'like', $like))
                    ->orWhereHas('lot', fn (Builder $sourceQuery) => $sourceQuery->where('lot_no', 'like', $like));
            });
        }

        return $query;
    }

    /** @param Collection<int, ProjectFinancialPlan> $plans
     * @return array{gross_margin: ?string, net_margin: ?string, incomplete_actuals: int, formula_review_pending: int}
     */
    private function portfolioSummary(Collection $plans): array
    {
        $grossProfit = BigDecimal::zero();
        $grossSales = BigDecimal::zero();
        $netProfit = BigDecimal::zero();
        $netSales = BigDecimal::zero();
        $incompleteActuals = 0;
        $formulaReviewPending = 0;

        foreach ($plans as $plan) {
            if ($plan->project === null || $plan->bidding?->status !== 'Awarded') {
                continue;
            }
            $version = $plan->latestVersion;
            $actualStatus = data_get($version?->input_data, 'actual_summary.status');
            if ($actualStatus === 'incomplete_actuals') {
                $incompleteActuals++;
            } elseif ($actualStatus !== null && $actualStatus !== 'complete') {
                $formulaReviewPending++;
            }
            $results = $version?->calculation_results ?? [];
            if (! isset($results['net_sales'], $results['gross_profit'], $results['ppl']) || BigDecimal::of($results['net_sales'])->isZero()) {
                continue;
            }
            $grossProfit = $grossProfit->plus($results['gross_profit']);
            $grossSales = $grossSales->plus($results['net_sales']);
            $netProfit = $netProfit->plus($results['ppl']);
            $netSales = $netSales->plus($results['net_sales']);
        }

        return [
            'gross_margin' => $grossSales->isZero() ? null : (string) $grossProfit->dividedBy($grossSales, 8, RoundingMode::HALF_UP),
            'net_margin' => $netSales->isZero() ? null : (string) $netProfit->dividedBy($netSales, 8, RoundingMode::HALF_UP),
            'incomplete_actuals' => $incompleteActuals,
            'formula_review_pending' => $formulaReviewPending,
        ];
    }

    private function safeCsvValue(string $value): string
    {
        return preg_match('/^[\s]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }

    private function scopedPlan(ProjectFinancialPlan $plan): ProjectFinancialPlan
    {
        return ProjectFinancialPlan::query()
            ->forCompany($this->currentCompanyId())
            ->whereKey($plan->getKey())
            ->firstOrFail();
    }

    /** @return Collection<int, MI_Product_Factory_Cost> */
    private function factoryCosts(): Collection
    {
        if (request()->user()?->currentCompany()?->code !== 'MI' || ! DB::getSchemaBuilder()->hasTable('mi_product_factory_costs')) {
            return collect();
        }

        return MI_Product_Factory_Cost::query()->with('product')->latest('effective_date')->limit(100)->get();
    }

    /** @param Collection<int, mixed> $versions */
    private function sumCalculation(Collection $versions, string $key): string
    {
        return $versions->reduce(function (string $sum, $version) use ($key): string {
            return (string) BigDecimal::of($sum)->plus((string) ($version->calculation_results[$key] ?? '0'))->toScale(2);
        }, '0.00');
    }
}
