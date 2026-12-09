<?php

namespace App\Http\Controllers;

use App\Http\Requests\ImportPplFormRequest;
use App\Http\Requests\StorePplFactoryCostLineRequest;
use App\Http\Requests\StorePplFormRequest;
use App\Http\Requests\UpdatePplFormRequest;
use App\Models\BiddingKeyStage;
use App\Models\Company;
use App\Models\Lot as LegacyLot;
use App\Models\MmcPplSourceLink;
use App\Models\New\Item as CatalogItem;
use App\Models\PplFactoryCostLine;
use App\Models\PplForm;
use App\Models\Project;
use App\Models\ProjectFinancialPlan;
use App\Models\ProjectInformation;
use App\Models\ProjectItem;
use App\Models\ProjectLifecycleTrack;
use App\Models\ProjectLot;
use App\Services\AdminAuditLogger;
use App\Services\DashboardService;
use App\Services\MmcPplSourceLinkService;
use App\Services\PplFactoryCostService;
use App\Services\PplFormFinancialSummary;
use App\Services\ProjectDetailsService;
use App\Services\ProjectLifecycleService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class PplFormController extends Controller
{
    public function index(Request $request, DashboardService $dashboards, PplFormFinancialSummary $financialSummary): View
    {
        $company = $dashboards->currentCompany($request->user(), $request->session());
        abort_unless($company?->code === 'MMC', 403);
        Gate::authorize('viewAny', ProjectInformation::class);

        $hasSourceLinks = Schema::hasTable('mmc_ppl_source_links');
        $hasFinancialPlans = Schema::hasTable('project_financial_plans')
            && Schema::hasColumn('project_financial_plans', 'ppl_form_id')
            && Schema::hasColumn('project_financial_plans', 'company_id')
            && Schema::hasColumn('project_financial_plans', 'deleted_at');
        $query = PplForm::query();
        if (Schema::hasColumn('ppl_forms', 'company_id')) {
            $query->where(fn ($ownerQuery) => $ownerQuery->whereNull('company_id')->orWhere('company_id', $company->company_id));
        }
        $optionQuery = clone $query;

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in([...array_keys(config('project_lifecycle.project_status_mapping')), 'Unlinked'])],
            'year' => ['nullable', 'integer', 'between:1901,2155'],
            'display_basis' => ['nullable', Rule::in(['per_lot', 'per_contract'])],
            'lot' => ['nullable', 'string', 'max:255'],
            'linkage' => ['nullable', Rule::in(['linked', 'unlinked'])],
            'bidding_id' => ['nullable', 'integer', Rule::when($hasSourceLinks, ['exists:project_information,id'])],
            'financial_plan' => ['nullable', Rule::in(['linked', 'unlinked'])],
            'created_from' => ['nullable', 'date'],
            'created_to' => ['nullable', 'date', 'after_or_equal:created_from'],
            'sort_by' => ['nullable', Rule::in(['project_title', 'project_code', 'project_id_no', 'lot_number', 'created_at', 'abc', 'id'])],
            'sort_order' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', Rule::in(['10', '25', '50'])],
        ]);

        $verifiedLink = function ($links) use ($company): void {
            $links->where('match_status', 'verified');
            if (Schema::hasColumn('mmc_ppl_source_links', 'company_id')) {
                $links->where('company_id', $company->company_id);
            }
            if (Schema::hasColumn('projects', 'company_id')) {
                $links->whereHas('project', fn ($projects) => $projects->whereNull('company_id')->orWhere('company_id', $company->company_id));
            }
            if (Schema::hasColumn('project_information', 'company_id')) {
                $links->whereHas('bidding', fn ($biddings) => $biddings->whereNull('company_id')->orWhere('company_id', $company->company_id));
            }
        };

        if (($search = trim((string) ($filters['search'] ?? ''))) !== '') {
            $query->where(function ($q) use ($search, $hasSourceLinks, $verifiedLink): void {
                $q->where('project_code', 'like', "%{$search}%")
                    ->orWhere('project_title', 'like', "%{$search}%")
                    ->orWhere('project_id_no', 'like', "%{$search}%")
                    ->orWhere('lot_number', 'like', "%{$search}%")
                    ->orWhere('region', 'like', "%{$search}%")
                    ->orWhere('bidder', 'like', "%{$search}%");

                if (is_numeric($search)) {
                    $q->orWhere('id', (int) $search);
                }
                if ($hasSourceLinks) {
                    $q->orWhereHas('sourceLink', function ($links) use ($verifiedLink, $search): void {
                        $verifiedLink($links);
                        $links->where(function ($sourceQuery) use ($search): void {
                            $sourceQuery->whereHas('project', fn ($projects) => $projects->where('project_name', 'like', "%{$search}%")
                                ->orWhere('project_code', 'like', "%{$search}%")
                                ->orWhere('ref_no', 'like', "%{$search}%")
                                ->orWhere('agency', 'like', "%{$search}%"))
                                ->orWhereHas('bidding', fn ($biddings) => $biddings->where('project_name', 'like', "%{$search}%")
                                    ->orWhere('project_code', 'like', "%{$search}%")
                                    ->orWhere('project_id', 'like', "%{$search}%")
                                    ->orWhere('procuring_entity', 'like', "%{$search}%"));
                        });
                    });
                }
            });
        }

        if (isset($filters['year']) && Schema::hasColumn('ppl_forms', 'year_of_revenue_recognition')) {
            $query->where('year_of_revenue_recognition', $filters['year']);
        }
        $filters['display_basis'] ??= 'per_lot';
        if ($filters['display_basis'] === 'per_contract') {
            unset($filters['lot']);
        } elseif (isset($filters['lot'])) {
            $query->where('lot_number', $filters['lot']);
        }
        if (isset($filters['linkage']) && $hasSourceLinks) {
            $linkQuery = function ($links) use ($verifiedLink): void {
                $verifiedLink($links);
                $links->whereNotNull('project_id');
            };
            if ($filters['linkage'] === 'linked') {
                $query->whereHas('sourceLink', $linkQuery);
            } else {
                $query->whereDoesntHave('sourceLink', $linkQuery);
            }
        } elseif (($filters['linkage'] ?? null) === 'linked') {
            $query->whereRaw('1 = 0');
        } elseif (($filters['linkage'] ?? null) === 'unlinked' && ! $hasSourceLinks) {
            // Without durable source links, the existing forms are unlinked.
        }
        if (isset($filters['bidding_id']) && $hasSourceLinks) {
            $query->whereHas('sourceLink', function ($links) use ($verifiedLink, $filters): void {
                $verifiedLink($links);
                $links->where('project_information_id', $filters['bidding_id']);
            });
        }
        if (isset($filters['status'])) {
            if ($hasSourceLinks && Schema::hasTable('projects') && Schema::hasColumn('projects', 'status')) {
                if ($filters['status'] === 'Unlinked') {
                    $query->whereDoesntHave('sourceLink', function ($links) use ($verifiedLink): void {
                        $verifiedLink($links);
                        $links->whereNotNull('project_id');
                    });
                } else {
                    $query->whereHas('sourceLink', function ($links) use ($verifiedLink, $filters): void {
                        $verifiedLink($links);
                        $links->whereNotNull('project_id')->whereHas('project', fn ($projects) => $projects->where('status', $filters['status']));
                    });
                }
            } elseif ($filters['status'] !== 'Unlinked') {
                $query->whereRaw('1 = 0');
            }
        }
        if (isset($filters['financial_plan']) && $hasFinancialPlans) {
            $planFormIds = ProjectFinancialPlan::query()->where('company_id', $company->company_id)->whereNotNull('ppl_form_id');
            if (Schema::hasColumn('project_financial_plans', 'deleted_at')) {
                $planFormIds->whereNull('deleted_at');
            }
            if ($filters['financial_plan'] === 'linked') {
                $query->whereIn('ppl_forms.id', $planFormIds->select('ppl_form_id'));
            } else {
                $query->whereNotIn('ppl_forms.id', $planFormIds->select('ppl_form_id'));
            }
        }
        if (isset($filters['created_from'])) {
            $query->whereDate('created_at', '>=', $filters['created_from']);
        }
        if (isset($filters['created_to'])) {
            $query->whereDate('created_at', '<=', $filters['created_to']);
        }

        $summary = $hasFinancialPlans ? $financialSummary->forFilteredForms(clone $query, (int) $company->company_id) : null;

        $sortBy = $filters['sort_by'] ?? 'id';
        $sortOrder = $filters['sort_order'] ?? 'desc';
        $query->orderBy($sortBy, $sortOrder)->orderBy('id', 'desc');
        if ($hasFinancialPlans) {
            $query->withCount(['financialPlans as has_financial_plan' => function ($plans) use ($company): void {
                $plans->where('company_id', $company->company_id);
                if (Schema::hasColumn('project_financial_plans', 'deleted_at')) {
                    $plans->whereNull('deleted_at');
                }
            }]);
            $query->with(['financialPlans' => fn ($plans) => $plans->where('company_id', $company->company_id)->with('latestVersion')]);
        }
        $data = $query->with($hasSourceLinks ? [
            'sourceLink' => fn ($links) => $verifiedLink($links),
            'sourceLink.project',
            'sourceLink.bidding',
        ] : [])
            ->paginate((int) ($filters['per_page'] ?? 10))->withQueryString();

        $projectStatuses = collect();
        $biddingRecords = collect();
        $years = Schema::hasColumn('ppl_forms', 'year_of_revenue_recognition')
            ? (clone $optionQuery)->reorder()->whereNotNull('year_of_revenue_recognition')->distinct()->orderBy('year_of_revenue_recognition')->pluck('year_of_revenue_recognition')
            : collect();
        $lots = (clone $optionQuery)->reorder()->whereNotNull('lot_number')->distinct()->orderBy('lot_number')->pluck('lot_number');
        if ($hasSourceLinks) {
            $links = MmcPplSourceLink::query();
            $verifiedLink($links);
            if (Schema::hasTable('projects') && Schema::hasColumn('projects', 'status')) {
                $projectStatuses = Project::query()->whereIn('project_id', (clone $links)->whereNotNull('project_id')->select('project_id'))
                    ->whereNotNull('status')->distinct()->orderBy('status')->pluck('status');
            }
            if (Schema::hasTable('project_information')) {
                $biddingQuery = ProjectInformation::query()->whereIn('id', (clone $links)->whereNotNull('project_information_id')->select('project_information_id'));
                if (Schema::hasColumn('project_information', 'company_id')) {
                    $biddingQuery->where(fn ($ownerQuery) => $ownerQuery->whereNull('company_id')->orWhere('company_id', $company->company_id));
                }
                $biddingRecords = $biddingQuery->orderBy('project_name')->get(['id', 'project_name', 'project_code']);
            }
        }

        return view('finance.ppl_forms.index', [
            'data' => $data,
            'filters' => $filters,
            'projectStatuses' => $projectStatuses,
            'years' => $years,
            'lots' => $lots,
            'biddingRecords' => $biddingRecords,
            'hasSourceLinks' => $hasSourceLinks,
            'hasFinancialPlans' => $hasFinancialPlans,
            'financialSchemaIncomplete' => Schema::hasTable('project_financial_plans') && ! $hasFinancialPlans,
            'financialSummary' => $summary,
            'activeFilterCount' => count(array_filter($filters, fn ($value, $key): bool => ! in_array($key, ['sort_by', 'sort_order', 'per_page', 'display_basis'], true) && $value !== null && $value !== '', ARRAY_FILTER_USE_BOTH)),
        ]);
    }

    public function create(Request $request, DashboardService $dashboards)
    {
        Gate::authorize('viewAny', ProjectInformation::class);
        $company = $dashboards->currentCompany($request->user(), $request->session());
        abort_unless($company?->code === 'MMC', 403);

        $biddingQuery = ProjectInformation::query()
            ->with(['lots:id,project_id,lot_no,region'])
            ->orderBy('project_name');
        if (Schema::hasColumn('project_information', 'company_id')) {
            $biddingQuery->where(fn ($ownerQuery) => $ownerQuery->whereNull('company_id')->orWhere('company_id', $company->company_id));
        }
        $biddingProjects = $biddingQuery->get(['id', 'project_id', 'project_code', 'project_name', 'region', 'date_of_bid_opening', 'approved_budget_contract_abc']);

        $legacyProjectLots = collect();
        if (Schema::hasTable('projects') && Schema::hasTable('lot')) {
            $legacyProjectLots = DB::table('project_information as bidding')
                ->join('projects as project', 'project.project_id', '=', 'bidding.project_id')
                ->join('lot as legacy_lot', 'legacy_lot.project_id', '=', 'project.project_id')
                ->whereNotNull('bidding.project_id')
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('lots as bidding_lot')->whereColumn('bidding_lot.project_id', 'bidding.id'))
                ->orderBy('bidding.project_name')
                ->orderBy('legacy_lot.lot_name')
                ->when(Schema::hasColumn('project_information', 'company_id'), fn ($query) => $query->where(fn ($ownerQuery) => $ownerQuery->whereNull('bidding.company_id')->orWhere('bidding.company_id', $company->company_id)))
                ->when(Schema::hasColumn('projects', 'company_id'), fn ($query) => $query->where(fn ($ownerQuery) => $ownerQuery->whereNull('project.company_id')->orWhere('project.company_id', $company->company_id)))
                ->get([
                    'bidding.id as bidding_id', 'bidding.project_id as bidding_identifier', 'bidding.project_name as bidding_name',
                    'bidding.region as bidding_region', 'bidding.date_of_bid_opening', 'project.project_id as project_id',
                    'project.project_name as project_name', 'legacy_lot.lot_id as lot_id', 'legacy_lot.lot_name as lot_name',
                ]);
        }

        $factoryCostLines = collect();
        $factoryCostTotals = ['quote_php' => null, 'actual_php' => null, 'quote_incomplete' => 0, 'actual_incomplete' => 0, 'quote_count' => 0, 'actual_count' => 0];
        $factoryCostBudget = null;

        return view('finance.ppl_forms.create', compact('biddingProjects', 'legacyProjectLots', 'factoryCostLines', 'factoryCostTotals'));
    }

    public function sourceMapping(ProjectInformation $bidding, ProjectLot $lot, Request $request, DashboardService $dashboards): JsonResponse
    {
        Gate::authorize('view', $bidding);
        $company = $dashboards->currentCompany($request->user(), $request->session());
        abort_unless($company?->code === 'MMC', 403);
        abort_if(Schema::hasColumn('project_information', 'company_id') && $bidding->company_id !== null && (int) $bidding->company_id !== (int) $company->company_id, 404);

        abort_unless((int) $lot->project_id === (int) $bidding->getKey(), 404);

        return response()->json([
            'project_title' => $bidding->project_name,
            'lot_number' => $lot->lot_no,
            'region' => $lot->region,
            'bid_opening' => $bidding->date_of_bid_opening,
        ]);
    }

    public function factoryCostEntry(Request $request, DashboardService $dashboards, ProjectDetailsService $details, ProjectLifecycleService $lifecycle): View
    {
        Gate::authorize('viewAny', ProjectInformation::class);
        $company = $dashboards->currentCompany($request->user(), $request->session());
        abort_unless($company?->code === 'MMC', 403);
        $sourceIds = $this->validatedFactoryCostSourceIds($request);
        $context = $this->factoryCostEntryContext($sourceIds, $company);
        $sourceIds = $context['source_ids'];
        $keyStages = collect();
        $ungroupedProjectItems = collect();
        if ($context['lot'] instanceof ProjectLot && $context['bidding'] !== null) {
            $keyStages = BiddingKeyStage::query()->where('project_id', $context['bidding']->getKey())
                ->where('lot_id', $context['lot']->getKey())
                ->with(['items' => fn ($items) => $items->where('lot_id', $context['lot']->getKey())->with('catalogItem')])
                ->orderBy('id')->get();
            $ungroupedProjectItems = ProjectItem::query()->where('lot_id', $context['lot']->getKey())
                ->whereNull('keystage_id')->with('catalogItem')->orderBy('item_no')->get();
        }
        $linkedForm = $this->verifiedFactoryCostPplForm(
            array_intersect_key($sourceIds, array_flip(['project_id', 'project_information_id', 'bidding_lot_id', 'legacy_lot_id'])),
            (int) $company->company_id,
        );
        $projectItemIds = $keyStages->flatMap(fn (BiddingKeyStage $stage) => $stage->items->pluck('id'))
            ->merge($ungroupedProjectItems->pluck('id'))->unique();
        $implementationAllocations = null;
        $implementationAllocationLines = collect();
        if ($projectItemIds->isEmpty() && $context['project'] !== null && $context['lot'] !== null) {
            $implementationLot = $this->factoryCostImplementationLot($context, $details, $lifecycle);
            if ($implementationLot !== null && isset($implementationLot->lot_id)) {
                $implementationAllocations = $details->lotPackageAllocations($context['project'], (int) $implementationLot->lot_id);
                $allocationRows = ($implementationAllocations['items'] ?? collect())->flatten(1);
                if ($linkedForm !== null && $allocationRows->isNotEmpty()) {
                    $allocationPairs = $allocationRows->map(fn (object $item): array => [(int) $item->package_id, (int) $item->item_id]);
                    $implementationAllocationLines = PplFactoryCostLine::query()
                        ->where('company_id', $company->company_id)->where('ppl_form_id', $linkedForm->getKey())
                        ->where(function ($query) use ($allocationPairs): void {
                            foreach ($allocationPairs as [$packageId, $itemId]) {
                                $query->orWhere(fn ($pair) => $pair->where('implementation_package_id', $packageId)->where('implementation_item_id', $itemId));
                            }
                        })->orderBy('id')->get()
                        ->groupBy(fn (PplFactoryCostLine $line): string => $line->implementation_package_id.':'.$line->implementation_item_id);
                }
            }
        }
        $existingFactoryCostLines = $linkedForm === null || $projectItemIds->isEmpty()
            ? collect()
            : PplFactoryCostLine::query()->where('company_id', $company->company_id)
                ->where('ppl_form_id', $linkedForm->getKey())->whereIn('project_item_id', $projectItemIds)
                ->orderBy('id')->get()->groupBy('project_item_id');

        return view('finance.ppl_forms.factory-cost-entry', [
            'context' => $context,
            'sourceIds' => $sourceIds,
            'keyStages' => $keyStages,
            'ungroupedProjectItems' => $ungroupedProjectItems,
            'existingFactoryCostLines' => $existingFactoryCostLines,
            'implementationAllocations' => $implementationAllocations,
            'implementationAllocationLines' => $implementationAllocationLines,
        ]);
    }

    public function storeFactoryCostEntry(
        Request $request,
        DashboardService $dashboards,
        MmcPplSourceLinkService $sourceLinks,
        AdminAuditLogger $audit,
        ProjectDetailsService $details,
        ProjectLifecycleService $lifecycle,
    ): RedirectResponse {
        Gate::authorize('viewAny', ProjectInformation::class);
        $company = $dashboards->currentCompany($request->user(), $request->session());
        abort_unless($company?->code === 'MMC', 403);
        $sourceIds = $this->validatedFactoryCostSourceIds($request);
        $sourceIds = $this->factoryCostEntryContext($sourceIds, $company, true)['source_ids'];
        $validated = $request->validate([
            'project_item_id' => ['nullable', 'integer', 'exists:project_items,id'],
            'implementation_item_id' => ['nullable', 'integer'],
            'implementation_package_id' => ['nullable', 'integer'],
            'supplier_name' => ['required', 'string', 'max:255'],
            'quantity' => ['nullable', 'numeric', 'gt:0', 'decimal:0,3', 'max:999999999999.999'],
            'unit_cost' => ['nullable', 'numeric', 'min:0', 'decimal:0,4', 'max:99999999999.9999'],
            'purchase_origin' => ['nullable', Rule::in(['local', 'international'])],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'exchange_rate_php' => ['nullable', 'numeric', 'gt:0', 'decimal:0,6', 'max:999999999.999999'],
            'cost_type' => ['required', Rule::in(['quote', 'actual'])],
            'source_reference' => [Rule::requiredIf($request->input('cost_type') === 'actual'), 'nullable', 'string', 'max:255'],
            'tax_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,4', 'max:99999999999.9999'],
            'withholding_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,4', 'max:99999999999.9999'],
            'shipping_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,4', 'max:99999999999.9999'],
            'brokerage_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,4', 'max:99999999999.9999'],
            'other_cost_label' => ['nullable', 'string', 'max:100'],
            'other_cost_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,4', 'max:99999999999.9999'],
            'source_allocation_key' => [Rule::requiredIf($request->input('cost_type') === 'actual'), 'nullable', 'string', 'max:160'],
        ]);
        $validated['purchase_origin'] ??= $validated['currency'] === 'USD' ? 'international' : 'local';
        if ($validated['currency'] === 'PHP') {
            $validated['exchange_rate_php'] = '1';
        }

        $hasProjectItem = filled($validated['project_item_id'] ?? null);
        $hasImplementationAllocation = filled($validated['implementation_item_id'] ?? null) && filled($validated['implementation_package_id'] ?? null);
        if ($hasProjectItem === $hasImplementationAllocation) {
            throw ValidationException::withMessages(['item' => 'Select one allocated project item.']);
        }

        $form = DB::transaction(function () use ($sourceIds, $validated, $company, $request, $sourceLinks, $audit, $details, $lifecycle, $hasProjectItem): PplForm {
            $context = $this->factoryCostEntryContext($sourceIds, $company, true);
            abort_unless($context['lot'] instanceof ProjectLot && $context['bidding'] !== null, 404);
            $linkSourceIds = array_intersect_key($sourceIds, array_flip(['project_id', 'project_information_id', 'bidding_lot_id', 'legacy_lot_id']));
            $form = $this->verifiedFactoryCostPplForm($linkSourceIds, (int) $company->company_id);
            if ($form === null) {
                $projectCode = $context['project']?->project_code ?: $context['bidding']?->project_code ?: 'PROJECT-'.($context['project']?->project_id ?? $context['bidding']?->getKey());
                $lotNumber = $context['lot_label'] ?: 'Project level';
                $candidates = PplForm::query()->where('company_id', $company->company_id)
                    ->where('project_code', $projectCode)->where('lot_number', $lotNumber)->limit(2)->get();
                if ($candidates->count() > 1) {
                    throw ValidationException::withMessages(['source' => 'More than one PPL Form matches this project and lot. Ask Finance to review the PPL source link.']);
                }
                $candidate = $candidates->first();
                if ($candidate !== null && MmcPplSourceLink::query()->where('ppl_form_id', $candidate->getKey())->exists()) {
                    throw ValidationException::withMessages(['source' => 'The matching PPL Form already has a source link. Review the link before assigning costs.']);
                }
                $form = $candidate ?? PplForm::query()->create([
                    'company_id' => $company->company_id,
                    'project_code' => $projectCode,
                    'project_title' => $context['project']?->project_name ?: $context['bidding']?->project_name ?: 'Project',
                    'project_id_no' => $context['project']?->ref_no ?: $context['bidding']?->reference_no,
                    'lot_number' => $lotNumber,
                    'region' => $context['lot']?->region ?: $context['bidding']?->region,
                    'abc' => $context['project']?->ABC ?: $context['bidding']?->approved_budget_contract_abc,
                ]);
                $sourceLinks->recordManualPplLink($form, $linkSourceIds, $request->user(), (int) $company->company_id);
                $contextEvent = $candidate === null ? 'ppl.factory_cost.context_created' : 'ppl.factory_cost.context_linked';
                $contextMessage = $candidate === null
                    ? 'PPL Factory Cost context created from the selected project.'
                    : 'Existing PPL Form linked from the selected project for Factory Cost entry.';
                $audit->record($request->user(), $contextEvent, 'ppl_form', $form->getKey(), $contextMessage, (int) $company->company_id, $linkSourceIds);
            }

            if ($hasProjectItem) {
                $projectItem = ProjectItem::query()->with(['catalogItem', 'keyStage'])
                    ->where('lot_id', $context['lot']?->getKey())
                    ->whereKey((int) $validated['project_item_id'])->firstOrFail();
                if ($projectItem->keyStage !== null) {
                    abort_unless((int) $projectItem->keyStage->project_id === (int) $context['bidding']?->getKey()
                        && (int) $projectItem->keyStage->lot_id === (int) $context['lot']?->getKey(), 404);
                }
                $attributes = $this->factoryCostAttributesFromProjectItem($validated, $projectItem, (int) $company->company_id, $form);
            } else {
                $implementationItem = $this->factoryCostImplementationAllocation($context, $validated, $details, $lifecycle);
                $attributes = $this->factoryCostAttributesFromImplementationAllocation($validated, $implementationItem, (int) $company->company_id, $form);
            }
            $this->rejectDuplicateFactoryAllocation((int) $company->company_id, $attributes['source_allocation_key'] ?? null);
            $line = $form->factoryCostLines()->create($attributes);
            $audit->record($request->user(), 'ppl.factory_cost.created', 'ppl_factory_cost_line', $line->getKey(), 'Factory cost line recorded.', (int) $company->company_id, ['ppl_form_id' => $form->getKey(), 'cost_type' => $line->cost_type, 'source_reference' => $line->source_reference]);

            return $form;
        }, 3);

        return redirect()->route('finance.ppl.factory_cost_entry', $sourceIds)->with('success', 'Factory cost line saved.');
    }

    public function storeFactoryCostBatchEntry(
        Request $request,
        DashboardService $dashboards,
        MmcPplSourceLinkService $sourceLinks,
        AdminAuditLogger $audit,
        ProjectDetailsService $details,
        ProjectLifecycleService $lifecycle,
    ): RedirectResponse {
        Gate::authorize('viewAny', ProjectInformation::class);
        $company = $dashboards->currentCompany($request->user(), $request->session());
        abort_unless($company?->code === 'MMC', 403);
        $sourceIds = $this->validatedFactoryCostSourceIds($request);
        $sourceIds = $this->factoryCostEntryContext($sourceIds, $company, true)['source_ids'];
        $validated = $request->validate([
            'supplier_name' => ['required', 'string', 'max:255'],
            'selected_allocations' => ['required', 'array', 'min:1', 'max:500'],
            'selected_allocations.*' => ['required', 'string', 'distinct', 'regex:/^implementation:\\d+:\\d+$/D'],
            'purchase_origin' => ['required', Rule::in(['local', 'international'])],
            'exchange_rate_php' => [Rule::requiredIf($request->input('purchase_origin') === 'international'), 'nullable', 'numeric', 'gt:0', 'decimal:0,6', 'max:999999999.999999'],
            'costs' => ['required', 'array'],
            'costs.*.unit_cost' => ['nullable', 'numeric', 'min:0', 'decimal:0,4', 'max:99999999999.9999'],
            'costs.*.tax_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,4', 'max:99999999999.9999'],
            'costs.*.withholding_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,4', 'max:99999999999.9999'],
            'costs.*.shipping_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,4', 'max:99999999999.9999'],
            'costs.*.brokerage_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,4', 'max:99999999999.9999'],
            'costs.*.other_cost_label' => ['nullable', 'string', 'max:100'],
            'costs.*.other_cost_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,4', 'max:99999999999.9999'],
            'costs.*.source_allocation_key' => ['nullable', 'string', 'max:160'],
        ]);
        $validated = array_merge($validated, $this->factoryCostCurrencyAttributes($validated));
        $validated['cost_type'] = 'actual';

        DB::transaction(function () use ($sourceIds, $validated, $company, $request, $sourceLinks, $audit, $details, $lifecycle): void {
            $context = $this->factoryCostEntryContext($sourceIds, $company, true);
            abort_unless($context['lot'] instanceof ProjectLot && $context['bidding'] !== null, 404);
            $linkSourceIds = array_intersect_key($sourceIds, array_flip(['project_id', 'project_information_id', 'bidding_lot_id', 'legacy_lot_id']));
            $form = $this->verifiedFactoryCostPplForm($linkSourceIds, (int) $company->company_id);
            if ($form === null) {
                $projectCode = $context['project']?->project_code ?: $context['bidding']?->project_code ?: 'PROJECT-'.($context['project']?->project_id ?? $context['bidding']?->getKey());
                $lotNumber = $context['lot_label'] ?: 'Project level';
                $candidates = PplForm::query()->where('company_id', $company->company_id)
                    ->where('project_code', $projectCode)->where('lot_number', $lotNumber)->limit(2)->get();
                if ($candidates->count() > 1) {
                    throw ValidationException::withMessages(['source' => 'More than one PPL Form matches this project and lot. Ask Finance to review the PPL source link.']);
                }
                $candidate = $candidates->first();
                if ($candidate !== null && MmcPplSourceLink::query()->where('ppl_form_id', $candidate->getKey())->exists()) {
                    throw ValidationException::withMessages(['source' => 'The matching PPL Form already has a source link. Review the link before assigning costs.']);
                }
                $form = $candidate ?? PplForm::query()->create([
                    'company_id' => $company->company_id,
                    'project_code' => $projectCode,
                    'project_title' => $context['project']?->project_name ?: $context['bidding']?->project_name ?: 'Project',
                    'project_id_no' => $context['project']?->ref_no ?: $context['bidding']?->reference_no,
                    'lot_number' => $lotNumber,
                    'region' => $context['lot']?->region ?: $context['bidding']?->region,
                    'abc' => $context['project']?->ABC ?: $context['bidding']?->approved_budget_contract_abc,
                ]);
                $sourceLinks->recordManualPplLink($form, $linkSourceIds, $request->user(), (int) $company->company_id);
                $audit->record(
                    $request->user(),
                    $candidate === null ? 'ppl.factory_cost.context_created' : 'ppl.factory_cost.context_linked',
                    'ppl_form',
                    $form->getKey(),
                    $candidate === null ? 'PPL Factory Cost context created from the selected project.' : 'Existing PPL Form linked from the selected project for Factory Cost entry.',
                    (int) $company->company_id,
                    $linkSourceIds,
                );
            }

            foreach ($validated['selected_allocations'] as $allocationToken) {
                [, $packageId, $itemId] = explode(':', $allocationToken);
                $allocation = $this->factoryCostImplementationAllocation($context, [
                    'implementation_package_id' => (int) $packageId,
                    'implementation_item_id' => (int) $itemId,
                ], $details, $lifecycle);
                $itemCosts = $validated['costs'][$allocationToken] ?? [];
                $itemCosts['supplier_name'] = $validated['supplier_name'];
                $itemCosts['purchase_origin'] = $validated['purchase_origin'];
                $itemCosts['currency'] = $validated['currency'];
                $itemCosts['exchange_rate_php'] = $validated['exchange_rate_php'] ?? null;
                $itemCosts['cost_type'] = $validated['cost_type'];
                $itemCosts['source_reference'] = null;
                $attributes = $this->factoryCostAttributesFromImplementationAllocation($itemCosts, $allocation, (int) $company->company_id, $form);
                $this->rejectDuplicateFactoryAllocation((int) $company->company_id, $attributes['source_allocation_key'] ?? null);
                $line = $form->factoryCostLines()->create($attributes);
                $audit->record($request->user(), 'ppl.factory_cost.created', 'ppl_factory_cost_line', $line->getKey(), 'Factory cost line recorded.', (int) $company->company_id, [
                    'ppl_form_id' => $form->getKey(),
                    'implementation_item_id' => $line->implementation_item_id,
                    'implementation_package_id' => $line->implementation_package_id,
                    'supplier_name' => $line->supplier_name,
                    'cost_type' => $line->cost_type,
                    'source_reference' => $line->source_reference,
                ]);
            }
        }, 3);

        return redirect()->route('finance.ppl.factory_cost_entry', $sourceIds)->with('success', 'Factory costs saved for the selected items.');
    }

    public function legacyLotSourceMapping(ProjectInformation $bidding, Project $project, LegacyLot $lot, Request $request, DashboardService $dashboards): JsonResponse
    {
        Gate::authorize('view', $bidding);
        $company = $dashboards->currentCompany($request->user(), $request->session());
        abort_unless($company?->code === 'MMC', 403);
        abort_if((Schema::hasColumn('project_information', 'company_id') && $bidding->company_id !== null && (int) $bidding->company_id !== (int) $company->company_id)
            || (Schema::hasColumn('projects', 'company_id') && $project->company_id !== null && (int) $project->company_id !== (int) $company->company_id), 404);

        abort_unless(is_numeric($bidding->project_id)
            && (string) $project->getKey() === trim((string) $bidding->project_id)
            && (int) $lot->project_id === (int) $project->getKey()
            && ! $bidding->lots()->exists(), 404);

        return response()->json([
            'project_title' => $bidding->project_name,
            'lot_number' => $lot->lot_name,
            'region' => null,
            'bid_opening' => $bidding->date_of_bid_opening,
        ]);
    }

    public function store(StorePplFormRequest $request, DashboardService $dashboards, MmcPplSourceLinkService $sourceLinks)
    {
        $company = $dashboards->currentCompany($request->user(), $request->session());
        abort_unless($company?->code === 'MMC', 403);
        $validated = $request->validated();
        $sourceIds = [
            'project_id' => $validated['source_project_id'] ?? null,
            'project_information_id' => $validated['source_project_information_id'] ?? null,
            'bidding_lot_id' => $validated['source_bidding_lot_id'] ?? null,
            'legacy_lot_id' => $validated['source_legacy_lot_id'] ?? null,
        ];
        unset($validated['source_project_id'], $validated['source_project_information_id'], $validated['source_bidding_lot_id'], $validated['source_legacy_lot_id']);
        if (Schema::hasColumn('ppl_forms', 'company_id')) {
            $validated['company_id'] = $company->company_id;
        }

        DB::transaction(function () use ($validated, $sourceIds, $request, $company, $sourceLinks): void {
            $pplForm = PplForm::query()->create($validated);
            $sourceLinks->recordManualPplLink($pplForm, $sourceIds, $request->user(), (int) $company->company_id);
        });

        return redirect()->route('ppl_forms.index')->with('success', 'Saved successfully');
    }

    public function import(ImportPplFormRequest $request, DashboardService $dashboards)
    {
        $request->validated();
        $company = $dashboards->currentCompany($request->user(), $request->session());
        abort_unless($company?->code === 'MMC', 403);

        $file = $request->file('file');
        $spreadsheet = IOFactory::load($file->getPathname());
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray();

        $inserted = 0;
        $failed = 0;

        $headerRow = $this->findHeaderRow($rows);
        if ($headerRow === null) {
            return back()->withErrors(['file' => 'The workbook needs a recognizable project code and lot header row.']);
        }

        [$headerIndex, $columns] = $headerRow;
        foreach (array_slice($rows, $headerIndex + 1) as $row) {
            $projectCode = $this->clean($row[$columns['project_code']] ?? null);
            $lotNumber = $this->clean($row[$columns['lot_number']] ?? null);
            $projectTitle = $this->clean($row[$columns['project_title']] ?? null);
            if ($projectCode === null || $lotNumber === null || $projectTitle === null) {
                continue;
            }

            try {
                $attributes = [
                    'project_code' => $projectCode,
                    'lot_number' => $lotNumber,
                    'project_title' => $projectTitle,
                    'project_id_no' => $this->clean($row[$columns['project_id_no']] ?? null),
                    'region' => $this->clean($row[$columns['region']] ?? null),
                    'bid_opening' => $this->cleanDate($row[$columns['bid_opening']] ?? null),
                    'abc' => $this->cleanNumber($row[$columns['abc']] ?? null),
                    'bidder' => $this->clean($row[$columns['bidder']] ?? null),
                    'authorized_signatory' => $this->clean($row[$columns['authorized_signatory']] ?? null),
                ];
                if (Schema::hasColumn('ppl_forms', 'company_id')) {
                    $attributes['company_id'] = $company->company_id;
                }
                PplForm::create($attributes);
                $inserted++;
            } catch (\Throwable $exception) {
                report($exception);
                $failed++;
            }
        }

        return back()->with('success',
            "Import completed. Inserted: $inserted | Failed: $failed"
        );
    }

    // ---------------- HELPERS ----------------

    private function clean(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        return trim(mb_convert_encoding($value, 'UTF-8', 'auto'));
    }

    private function cleanDate(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        try {
            if (is_numeric($value)) {
                return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
            }

            $timestamp = strtotime((string) $value);

            return $timestamp === false ? null : date('Y-m-d', $timestamp);
        } catch (\Exception $e) {
            return null;
        }
    }

    private function cleanNumber(mixed $value): ?float
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $normalized = str_replace([',', ' ', '₱'], '', (string) $value);

        return is_numeric($normalized) ? (float) $normalized : null;
    }

    /** @param array<int, array<int, mixed>> $rows
     * @return array{int, array<string, int>}|null
     */
    private function findHeaderRow(array $rows): ?array
    {
        $requiredHeaders = [
            'project_code' => ['PROJECTCODE'],
            'lot_number' => ['LOT', 'LOTNUMBER', 'LOTNO'],
            'project_title' => ['PROJECTTITLE', 'PROJECTNAME'],
            'project_id_no' => ['PROJECTIDNO', 'PROJECTIDNUMBER'],
            'region' => ['REGION'],
            'bid_opening' => ['BIDOPENING', 'DATEOFBIDOPENING'],
            'abc' => ['ABC', 'APPROVEDBUDGETCONTRACT'],
            'bidder' => ['BIDDER'],
            'authorized_signatory' => ['AUTHORIZEDSIGNATORY'],
        ];

        foreach (array_slice($rows, 0, 10, true) as $rowIndex => $row) {
            $normalized = [];
            foreach ($row as $columnIndex => $value) {
                if (is_string($value)) {
                    $normalized[preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($value))] = $columnIndex;
                }
            }

            $columns = [];
            foreach ($requiredHeaders as $field => $aliases) {
                foreach ($aliases as $alias) {
                    if (array_key_exists($alias, $normalized)) {
                        $columns[$field] = $normalized[$alias];
                        break;
                    }
                }
            }

            if (isset($columns['project_code'], $columns['lot_number'], $columns['project_title'])) {
                foreach (['project_id_no', 'region', 'bid_opening', 'abc', 'bidder', 'authorized_signatory'] as $optionalField) {
                    $columns[$optionalField] ??= -1;
                }

                return [$rowIndex, $columns];
            }
        }

        return null;
    }

    public function show(Request $request, DashboardService $dashboards, PplFactoryCostService $factoryCosts, int $id): View
    {
        $company = $dashboards->currentCompany($request->user(), $request->session());
        abort_unless($company?->code === 'MMC', 403);
        $query = PplForm::query()->whereKey($id);
        if (Schema::hasColumn('ppl_forms', 'company_id')) {
            $query->where(fn ($ownerQuery) => $ownerQuery->whereNull('company_id')->orWhere('company_id', $company->company_id));
        }
        $data = $query->firstOrFail();

        $source = null;
        if (Schema::hasTable('mmc_ppl_source_links')
            && Schema::hasColumn('mmc_ppl_source_links', 'company_id')
            && Schema::hasColumn('mmc_ppl_source_links', 'ppl_form_id')
            && Schema::hasColumn('mmc_ppl_source_links', 'match_status')) {
            $sourceQuery = MmcPplSourceLink::query()
                ->where('ppl_form_id', $data->getKey())
                ->where('company_id', $company->company_id)
                ->where('match_status', 'verified');
            if (Schema::hasColumn('projects', 'company_id')) {
                $sourceQuery->where(fn ($links) => $links->whereNull('project_id')
                    ->orWhereHas('project', fn ($projects) => $projects->whereNull('company_id')->orWhere('company_id', $company->company_id)));
            }
            if (Schema::hasColumn('project_information', 'company_id')) {
                $sourceQuery->where(fn ($links) => $links->whereNull('project_information_id')
                    ->orWhereHas('bidding', fn ($biddings) => $biddings->whereNull('company_id')->orWhere('company_id', $company->company_id)));
            }
            $source = $sourceQuery->with(['project', 'bidding', 'biddingLot', 'legacyLot'])->first();
            if ($source !== null && (
                ($source->biddingLot !== null && (int) $source->biddingLot->project_id !== (int) $source->project_information_id)
                || ($source->legacyLot !== null && (int) $source->legacyLot->project_id !== (int) $source->project_id)
            )) {
                $source = null;
            }
        }

        $plans = collect();
        $financialSchemaIncomplete = Schema::hasTable('project_financial_plans')
            && ! Schema::hasColumn('project_financial_plans', 'deleted_at');
        if (Schema::hasTable('project_financial_plans')
            && Schema::hasTable('project_financial_plan_versions')
            && Schema::hasColumn('project_financial_plans', 'company_id')
            && Schema::hasColumn('project_financial_plans', 'ppl_form_id')
            && ! $financialSchemaIncomplete) {
            $plans = ProjectFinancialPlan::query()->forCompany((int) $company->company_id)
                ->where('ppl_form_id', $data->getKey())->with('latestVersion')->orderBy('id')->get();
        }

        $factoryCostLines = PplFactoryCostLine::query()->where('company_id', $company->company_id)
            ->where('ppl_form_id', $data->getKey())->orderBy('id')->get();
        $factoryCostTotals = $factoryCosts->totals($factoryCostLines);
        $factoryCostBudget = $plans->count() === 1
            ? $plans->first()->latestVersion?->calculation_results['factory_cost'] ?? null
            : null;

        return view('finance.ppl_forms.show', compact('data', 'source', 'plans', 'financialSchemaIncomplete', 'factoryCostLines', 'factoryCostTotals', 'factoryCostBudget'));
    }

    public function edit(Request $request, DashboardService $dashboards, PplFactoryCostService $factoryCosts, int $id): View
    {
        $company = $dashboards->currentCompany($request->user(), $request->session());
        abort_unless($company?->code === 'MMC', 403);
        Gate::authorize('viewAny', ProjectInformation::class);

        $query = PplForm::query()->whereKey($id);
        if (Schema::hasColumn('ppl_forms', 'company_id')) {
            $query->where(fn ($ownerQuery) => $ownerQuery->whereNull('company_id')->orWhere('company_id', $company->company_id));
        }

        $data = $query->firstOrFail();
        $factoryCostLines = PplFactoryCostLine::query()->where('company_id', $company->company_id)
            ->where('ppl_form_id', $data->getKey())->orderBy('id')->get();
        $factoryCostTotals = $factoryCosts->totals($factoryCostLines);
        $linkedPlans = collect();
        if (Schema::hasTable('project_financial_plans')
            && Schema::hasTable('project_financial_plan_versions')
            && Schema::hasColumn('project_financial_plans', 'company_id')
            && Schema::hasColumn('project_financial_plans', 'ppl_form_id')) {
            $linkedPlans = ProjectFinancialPlan::query()->forCompany((int) $company->company_id)
                ->where('ppl_form_id', $data->getKey())->with('latestVersion')->get();
        }
        $factoryCostBudget = $linkedPlans->count() === 1
            ? $linkedPlans->first()->latestVersion?->calculation_results['factory_cost'] ?? null
            : null;

        return view('finance.ppl_forms.edit', compact('data', 'factoryCostLines', 'factoryCostTotals', 'factoryCostBudget'));
    }

    public function inventoryItems(Request $request, DashboardService $dashboards, int $id): JsonResponse
    {
        $company = $dashboards->currentCompany($request->user(), $request->session());
        abort_unless($company?->code === 'MMC', 403);
        $form = PplForm::query()->where('company_id', $company->company_id)->whereKey($id)->firstOrFail();
        $projectInformationId = MmcPplSourceLink::query()->where('company_id', $company->company_id)
            ->where('ppl_form_id', $form->getKey())->where('match_status', 'verified')->value('project_information_id');
        $search = trim((string) $request->query('q', ''));
        abort_if(mb_strlen($search) < 2, 422, 'Enter at least two characters to search inventory.');

        $items = CatalogItem::query()->where('active', true)
            ->where(fn ($query) => $query->whereNull('project_id')->orWhere('project_id', $projectInformationId ?? 0))
            ->where(fn ($query) => $query->where('item_id', 'like', '%'.$search.'%')->orWhere('item_name', 'like', '%'.$search.'%'))
            ->orderBy('item_name')->limit(25)->get(['id', 'item_id', 'item_name', 'description', 'unit']);

        return response()->json($items->map(fn (CatalogItem $item): array => [
            'id' => $item->getKey(), 'sku' => $item->item_id, 'name' => $item->item_name,
            'description' => $item->description ?: $item->item_name, 'unit' => $item->unit,
        ]));
    }

    public function storeFactoryCostLine(
        StorePplFactoryCostLineRequest $request,
        DashboardService $dashboards,
        AdminAuditLogger $audit,
        int $id,
    ): RedirectResponse {
        $company = $dashboards->currentCompany($request->user(), $request->session());
        abort_unless($company?->code === 'MMC', 403);
        $form = PplForm::query()->where('company_id', $company->company_id)->whereKey($id)->firstOrFail();
        $validated = $request->validated();
        $line = DB::transaction(function () use ($form, $validated, $company, $request, $audit): PplFactoryCostLine {
            $form = PplForm::query()->where('company_id', $company->company_id)->whereKey($form->getKey())->lockForUpdate()->firstOrFail();
            $item = $this->factoryCostCatalogItem($form, $company->company_id, (int) $validated['catalog_item_id']);
            $attributes = $this->factoryCostAttributes($validated, $item, (int) $company->company_id, $form);
            $this->rejectDuplicateFactoryAllocation((int) $company->company_id, $attributes['source_allocation_key'] ?? null);
            $line = $form->factoryCostLines()->create($attributes);
            $audit->record($request->user(), 'ppl.factory_cost.created', 'ppl_factory_cost_line', $line->getKey(), 'Factory cost line recorded.', (int) $company->company_id, ['ppl_form_id' => $form->getKey(), 'cost_type' => $line->cost_type, 'source_reference' => $line->source_reference]);

            return $line;
        });

        return redirect()->route('ppl_forms.edit', ['id' => $form->getKey()])->with('success', 'Factory cost line saved.');
    }

    public function updateFactoryCostLine(
        StorePplFactoryCostLineRequest $request,
        DashboardService $dashboards,
        AdminAuditLogger $audit,
        int $id,
        int $line,
    ): RedirectResponse {
        $company = $dashboards->currentCompany($request->user(), $request->session());
        abort_unless($company?->code === 'MMC', 403);
        $form = PplForm::query()->where('company_id', $company->company_id)->whereKey($id)->firstOrFail();
        $validated = $request->validated();
        DB::transaction(function () use ($form, $line, $validated, $company, $request, $audit): void {
            $form = PplForm::query()->where('company_id', $company->company_id)->whereKey($form->getKey())->lockForUpdate()->firstOrFail();
            $costLine = PplFactoryCostLine::query()->where('company_id', $company->company_id)
                ->where('ppl_form_id', $form->getKey())->whereKey($line)->lockForUpdate()->firstOrFail();
            $item = $this->factoryCostCatalogItem($form, (int) $company->company_id, (int) $validated['catalog_item_id']);
            $attributes = $this->factoryCostAttributes($validated, $item, (int) $company->company_id, $form);
            $this->rejectDuplicateFactoryAllocation((int) $company->company_id, $attributes['source_allocation_key'] ?? null, $costLine->getKey());
            $before = $costLine->only(['supplier_name', 'purchase_origin', 'quantity', 'unit_cost', 'currency', 'exchange_rate_php', 'tax_amount', 'withholding_amount', 'shipping_amount', 'brokerage_amount', 'other_cost_label', 'other_cost_amount', 'cost_type', 'source_reference', 'source_allocation_key']);
            $costLine->update($attributes);
            $audit->record($request->user(), 'ppl.factory_cost.updated', 'ppl_factory_cost_line', $costLine->getKey(), 'Factory cost line updated; prior values retained in the audit log.', (int) $company->company_id, ['before' => $before, 'after' => $costLine->only(array_keys($before))]);
        });

        return redirect()->route('ppl_forms.edit', ['id' => $form->getKey()])->with('success', 'Factory cost line updated.');
    }

    /** @return array{currency: string, exchange_rate_php: string|null} */
    private function factoryCostCurrencyAttributes(array $validated): array
    {
        $isInternational = $validated['purchase_origin'] === 'international';

        return [
            'currency' => $isInternational ? 'USD' : 'PHP',
            'exchange_rate_php' => $isInternational ? ($validated['exchange_rate_php'] ?? null) : '1',
        ];
    }

    /** @return array<string, mixed> */
    private function factoryCostAttributes(array $validated, CatalogItem $item, int $companyId, PplForm $form): array
    {
        return [
            'company_id' => $companyId, 'ppl_form_id' => $form->getKey(), 'catalog_item_id' => $item->getKey(),
            'project_code' => $form->project_code, 'project_title' => $form->project_title,
            'lot_number' => $form->lot_number, 'region' => $form->region,
            'item_code' => $item->item_id, 'description' => $item->description ?: $item->item_name,
            'unit' => $item->unit ?: '—', 'supplier_name' => $validated['supplier_name'],
            'purchase_origin' => $validated['purchase_origin'] ?? null,
            'quantity' => $validated['quantity'] ?? null, 'unit_cost' => $validated['unit_cost'] ?? null,
            'currency' => $validated['currency'],
            'exchange_rate_php' => $validated['currency'] === 'PHP' ? '1' : ($validated['exchange_rate_php'] ?? null),
            'tax_amount' => $validated['tax_amount'] ?? null,
            'withholding_amount' => $validated['withholding_amount'] ?? null,
            'shipping_amount' => $validated['shipping_amount'] ?? null,
            'brokerage_amount' => $validated['brokerage_amount'] ?? null,
            'other_cost_label' => $validated['other_cost_label'] ?? null,
            'other_cost_amount' => $validated['other_cost_amount'] ?? null,
            'cost_type' => $validated['cost_type'], 'source_reference' => $validated['source_reference'] ?? null,
            'source_allocation_key' => $validated['source_allocation_key'] ?? null,
        ];
    }

    /** @return array<string, mixed> */
    private function factoryCostAttributesFromProjectItem(array $validated, ProjectItem $projectItem, int $companyId, PplForm $form): array
    {
        $catalogItem = $projectItem->catalogItem;

        return [
            'company_id' => $companyId,
            'ppl_form_id' => $form->getKey(),
            'catalog_item_id' => $projectItem->catalog_item_id,
            'project_item_id' => $projectItem->getKey(),
            'keystage_id' => $projectItem->keystage_id,
            'project_code' => $form->project_code,
            'project_title' => $form->project_title,
            'lot_number' => $form->lot_number,
            'region' => $form->region,
            'item_code' => $catalogItem?->item_id ?: ($projectItem->item_no === null ? 'PROJECT-ITEM-'.$projectItem->getKey() : 'ITEM-'.$projectItem->item_no),
            'description' => $projectItem->item_description ?: $catalogItem?->description ?: $catalogItem?->item_name ?: 'Project item',
            'unit' => $projectItem->unit ?: $catalogItem?->unit ?: '—',
            'supplier_name' => $validated['supplier_name'],
            'purchase_origin' => $validated['purchase_origin'] ?? null,
            'quantity' => $validated['quantity'] ?? null,
            'unit_cost' => $validated['unit_cost'] ?? null,
            'currency' => $validated['currency'],
            'exchange_rate_php' => $validated['currency'] === 'PHP' ? '1' : ($validated['exchange_rate_php'] ?? null),
            'tax_amount' => $validated['tax_amount'] ?? null,
            'withholding_amount' => $validated['withholding_amount'] ?? null,
            'shipping_amount' => $validated['shipping_amount'] ?? null,
            'brokerage_amount' => $validated['brokerage_amount'] ?? null,
            'other_cost_label' => $validated['other_cost_label'] ?? null,
            'other_cost_amount' => $validated['other_cost_amount'] ?? null,
            'cost_type' => $validated['cost_type'],
            'source_reference' => $validated['source_reference'] ?? null,
            'source_allocation_key' => $validated['source_allocation_key'] ?? null,
        ];
    }

    private function factoryCostImplementationLot(array $context, ProjectDetailsService $details, ProjectLifecycleService $lifecycle): ?object
    {
        if (! ($context['lot'] instanceof ProjectLot) || $context['project'] === null || ! Schema::hasTable('lot')) {
            return null;
        }

        $lotNumber = $lifecycle->normalizeLotNumber((string) $context['lot']->lot_no);
        $matches = $details->lots($context['project'])->get()->filter(
            fn (object $lot): bool => $lotNumber !== '' && $lifecycle->normalizeLotNumber((string) $lot->lot_name) === $lotNumber
        );

        return $matches->count() === 1 ? $matches->first() : null;
    }

    private function factoryCostImplementationAllocation(
        array $context,
        array $validated,
        ProjectDetailsService $details,
        ProjectLifecycleService $lifecycle,
    ): object {
        $implementationLot = $this->factoryCostImplementationLot($context, $details, $lifecycle);
        abort_unless($implementationLot !== null && isset($implementationLot->lot_id), 404);

        $allocations = $details->lotPackageAllocations($context['project'], (int) $implementationLot->lot_id);
        abort_unless($allocations !== null, 404);

        $item = $allocations['items']->flatten(1)->first(fn (object $allocation): bool => (int) $allocation->package_id === (int) $validated['implementation_package_id']
            && (int) $allocation->item_id === (int) $validated['implementation_item_id']
        );
        abort_unless($item !== null, 404);

        return $item;
    }

    /** @return array<string, mixed> */
    private function factoryCostAttributesFromImplementationAllocation(array $validated, object $item, int $companyId, PplForm $form): array
    {
        return [
            'company_id' => $companyId,
            'ppl_form_id' => $form->getKey(),
            'implementation_item_id' => (int) $item->item_id,
            'implementation_package_id' => (int) $item->package_id,
            'implementation_keystage_id' => $item->keystage_id === null ? null : (int) $item->keystage_id,
            'project_code' => $form->project_code,
            'project_title' => $form->project_title,
            'lot_number' => $form->lot_number,
            'region' => $form->region,
            'item_code' => (string) $item->item_id,
            'description' => $item->item_name ?: 'Implementation item '.$item->item_id,
            'unit' => $item->unit ?: '—',
            'supplier_name' => $validated['supplier_name'],
            'purchase_origin' => $validated['purchase_origin'] ?? null,
            'quantity' => $item->qty === null ? null : (string) $item->qty,
            'unit_cost' => $validated['unit_cost'] ?? null,
            'currency' => $validated['currency'],
            'exchange_rate_php' => $validated['currency'] === 'PHP' ? '1' : ($validated['exchange_rate_php'] ?? null),
            'tax_amount' => $validated['tax_amount'] ?? null,
            'withholding_amount' => $validated['withholding_amount'] ?? null,
            'shipping_amount' => $validated['shipping_amount'] ?? null,
            'brokerage_amount' => $validated['brokerage_amount'] ?? null,
            'other_cost_label' => $validated['other_cost_label'] ?? null,
            'other_cost_amount' => $validated['other_cost_amount'] ?? null,
            'cost_type' => $validated['cost_type'],
            'source_reference' => $validated['source_reference'] ?? null,
            'source_allocation_key' => $validated['source_allocation_key'] ?? null,
        ];
    }

    /** @return array<string, int|null> */
    private function validatedFactoryCostSourceIds(Request $request): array
    {
        $validated = $request->validate([
            'project_id' => ['nullable', 'integer'],
            'project_information_id' => ['nullable', 'integer'],
            'bidding_lot_id' => ['nullable', 'integer'],
            'legacy_lot_id' => ['nullable', 'integer'],
            'track_id' => ['nullable', 'integer'],
        ]);
        $sourceIds = [];
        foreach (['project_id', 'project_information_id', 'bidding_lot_id', 'legacy_lot_id', 'track_id'] as $key) {
            $sourceIds[$key] = isset($validated[$key]) ? (int) $validated[$key] : null;
        }
        if ($sourceIds['project_id'] === null && $sourceIds['project_information_id'] === null) {
            throw ValidationException::withMessages(['source' => 'Select a project from the Project & Bidding List first.']);
        }

        return $sourceIds;
    }

    /** @return array<string, mixed> */
    private function factoryCostEntryContext(array $sourceIds, Company $company, bool $requireLot = false): array
    {
        $companyId = (int) $company->company_id;
        $project = null;
        if ($sourceIds['project_id'] !== null) {
            $projectQuery = Project::query()->whereKey($sourceIds['project_id']);
            if (Schema::hasColumn('projects', 'company_id')) {
                $projectQuery->where(fn ($owners) => $owners->whereNull('company_id')->orWhere('company_id', $companyId));
            }
            $project = $projectQuery->firstOrFail();
        }

        $bidding = null;
        if ($sourceIds['project_information_id'] !== null) {
            $biddingQuery = ProjectInformation::query()->whereKey($sourceIds['project_information_id']);
            if (Schema::hasColumn('project_information', 'company_id')) {
                $biddingQuery->where(fn ($owners) => $owners->whereNull('company_id')->orWhere('company_id', $companyId));
            }
            $bidding = $biddingQuery->firstOrFail();
        }

        if ($project !== null && $bidding !== null) {
            $isRelated = (int) ($bidding->implementationProject?->project_id ?? 0) === (int) $project->project_id
                || (int) ($project->project_information_id ?? 0) === (int) $bidding->getKey();
            if ($sourceIds['track_id'] !== null) {
                $track = ProjectLifecycleTrack::query()->where('company_id', $companyId)->whereKey($sourceIds['track_id'])->firstOrFail();
                abort_unless((int) $track->project_information_id === (int) $bidding->getKey()
                    && ($track->project_id === null || (int) $track->project_id === (int) $project->project_id), 404);
            }
            abort_unless($isRelated, 404);
        }

        $biddingLots = $bidding?->lots()->orderBy('lot_no')->get() ?? collect();
        $legacyLots = collect();
        if ($biddingLots->isEmpty() && $project !== null && Schema::hasTable('lot')) {
            $legacyLots = LegacyLot::query()->where('project_id', $project->project_id)->orderBy('lot_name')->get();
        }

        $lot = null;
        if ($sourceIds['bidding_lot_id'] !== null) {
            $lot = $biddingLots->firstWhere('id', $sourceIds['bidding_lot_id']);
            abort_unless($lot !== null, 404);
        } elseif ($sourceIds['legacy_lot_id'] !== null) {
            $lot = $legacyLots->firstWhere('lot_id', $sourceIds['legacy_lot_id']);
            abort_unless($lot !== null, 404);
        } elseif ($biddingLots->count() === 1) {
            $lot = $biddingLots->first();
            $sourceIds['bidding_lot_id'] = (int) $lot->getKey();
        } elseif ($legacyLots->count() === 1) {
            $lot = $legacyLots->first();
            $sourceIds['legacy_lot_id'] = (int) $lot->getKey();
        }

        if ($sourceIds['track_id'] !== null) {
            $track = ProjectLifecycleTrack::query()->where('company_id', $companyId)->whereKey($sourceIds['track_id'])->firstOrFail();
            if ($track->bidding_lot_id !== null) {
                abort_unless((int) $sourceIds['bidding_lot_id'] === (int) $track->bidding_lot_id, 404);
            }
            if ($track->legacy_lot_id !== null) {
                abort_unless((int) $sourceIds['legacy_lot_id'] === (int) $track->legacy_lot_id, 404);
            }
        }

        if ($requireLot && $lot === null && ($biddingLots->isNotEmpty() || $legacyLots->isNotEmpty())) {
            throw ValidationException::withMessages(['lot' => 'Select the project lot for this factory cost.']);
        }

        $sourceIds['bidding_lot_id'] = $sourceIds['bidding_lot_id'] ?: null;
        $sourceIds['legacy_lot_id'] = $sourceIds['legacy_lot_id'] ?: null;

        return [
            'project' => $project,
            'bidding' => $bidding,
            'lot' => $lot,
            'lot_label' => $lot?->lot_no ?? $lot?->lot_name,
            'bidding_lots' => $biddingLots,
            'legacy_lots' => $legacyLots,
            'source_ids' => $sourceIds,
        ];
    }

    private function verifiedFactoryCostPplForm(array $sourceIds, int $companyId): ?PplForm
    {
        $query = MmcPplSourceLink::query()
            ->where('company_id', $companyId)
            ->where('match_status', 'verified')
            ->where('project_id', $sourceIds['project_id'])
            ->where('project_information_id', $sourceIds['project_information_id'])
            ->where('bidding_lot_id', $sourceIds['bidding_lot_id'])
            ->where('legacy_lot_id', $sourceIds['legacy_lot_id'])
            ->with(['pplForm' => fn ($forms) => $forms->where('company_id', $companyId)]);

        return $query->get()->pluck('pplForm')->filter()->first();
    }

    private function factoryCostCatalogItem(PplForm $form, int $companyId, int $itemId): CatalogItem
    {
        $projectInformationId = MmcPplSourceLink::query()->where('company_id', $companyId)
            ->where('ppl_form_id', $form->getKey())->where('match_status', 'verified')->value('project_information_id');

        return CatalogItem::query()->where('active', true)->whereKey($itemId)
            ->where(fn ($query) => $query->whereNull('project_id')->orWhere('project_id', $projectInformationId ?? 0))
            ->firstOrFail();
    }

    private function rejectDuplicateFactoryAllocation(int $companyId, ?string $key, ?int $ignoreId = null): void
    {
        if ($key !== null && PplFactoryCostLine::query()->where('company_id', $companyId)
            ->where('source_allocation_key', $key)->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))->exists()) {
            throw ValidationException::withMessages(['source_allocation_key' => 'This source allocation is already charged to a PPL Factory Cost line.']);
        }
    }

    public function update(UpdatePplFormRequest $request, DashboardService $dashboards, int $id)
    {
        $company = $dashboards->currentCompany($request->user(), $request->session());
        abort_unless($company?->code === 'MMC', 403);
        Gate::authorize('viewAny', ProjectInformation::class);

        DB::transaction(function () use ($request, $company, $id): void {
            $query = PplForm::query()->whereKey($id);
            if (Schema::hasColumn('ppl_forms', 'company_id')) {
                $query->where(fn ($ownerQuery) => $ownerQuery->whereNull('company_id')->orWhere('company_id', $company->company_id));
            }

            $form = $query->lockForUpdate()->firstOrFail();
            if ($form->factoryCostLines()->exists() && collect(['project_code', 'project_title', 'lot_number', 'region'])
                ->contains(fn (string $field): bool => (string) $form->getAttribute($field) !== (string) $request->validated($field, $form->getAttribute($field)))) {
                throw ValidationException::withMessages(['project_code' => 'Project, lot, and region are locked while factory cost lines are attached. Review or remove the cost lines before changing this PPL context.']);
            }
            $form->update($request->validated());
        });

        return redirect()->route('ppl_forms.show', ['id' => $id] + $request->query())
            ->with('success', 'PPL Form updated. Saved financial-plan versions were not recalculated.');
    }
}
