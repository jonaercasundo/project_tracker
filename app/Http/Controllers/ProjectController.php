<?php

namespace App\Http\Controllers;

use App\Models\Keystage;
use App\Models\LogisticsIntegration;
use App\Models\Project;
use App\Models\ProjectFinancialPlan;
use App\Models\ProjectInformation;
use App\Services\ProjectAwardSynchronizationService;
use App\Services\ProjectBiddingEvidenceService;
use App\Services\ProjectDetailsService;
use App\Services\ProjectLifecycleService;
use App\Services\ProjectLifecycleSourceMatcher;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProjectController extends Controller
{
    public function index(): View
    {
        $projectsQuery = Project::query()->orderBy('project_id');
        if (Schema::hasTable('project_information')) {
            $projectsQuery->with('bidding');
        }
        $projects = $projectsQuery->paginate(10);
        if (! Schema::hasTable('project_information')) {
            $projects->getCollection()->each(fn (Project $project) => $project->setRelation('bidding', null));
        }

        $yearExpression = DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y', created_at)"
            : 'YEAR(created_at)';
        $years = Project::selectRaw($yearExpression.' year')
            ->distinct()
            ->pluck('year');

        $agencies = Project::distinct()->pluck('agency');
        $agencyOptions = collect(['Deped', 'Dpwh'])
            ->merge($agencies)
            ->filter(fn (?string $agency): bool => filled($agency) && $agency !== '__other__')
            ->unique()
            ->values();
        $statuses = Project::distinct()->pluck('status');

        return view('projects.index', [
            'projects' => $projects,
            'years' => $years,
            'agencies' => $agencies,
            'agencyOptions' => $agencyOptions,
            'statuses' => $statuses,

            'totalProjects' => Project::count(),
            'pendingProjects' => Project::where('status', 'Pending')->count(),
            'deliveredProjects' => Project::where('status', 'Delivered')->count(),
        ]);
    }

    public function billingProjectOptions(Request $request): JsonResponse
    {
        if (! Schema::hasTable('project_information')) {
            return response()->json(['options' => []])->header('Cache-Control', 'private, no-store');
        }

        $validated = $request->validate(['q' => ['nullable', 'string', 'max:255']]);
        $columns = Schema::getColumnListing('project_information');
        if (! in_array('status', $columns, true)) {
            return response()->json(['options' => []])->header('Cache-Control', 'private, no-store');
        }

        $searchableColumns = array_values(array_intersect(['project_id', 'project_code', 'project_id_no', 'project_name', 'reference_no'], $columns));
        $query = DB::table('project_information')->where('status', 'Draft');
        $company = $request->user()?->currentCompany();
        if ($company !== null && in_array('company_id', $columns, true)) {
            $query->where(function ($owners) use ($company): void {
                $owners->where('company_id', $company->company_id);
                if ($company->code === 'MMC') {
                    $owners->orWhereNull('company_id');
                }
            });
        }
        $search = trim($validated['q'] ?? '');
        if ($search !== '' && $searchableColumns !== []) {
            $query->where(function ($query) use ($searchableColumns, $search): void {
                foreach ($searchableColumns as $column) {
                    $query->orWhere($column, 'like', '%'.$search.'%');
                }
            });
        }

        $options = $query->orderByDesc('id')->limit(20)->get()->map(function (object $billingProject) use ($columns): ?array {
            $projectNumber = collect(['project_id', 'project_code', 'project_id_no'])
                ->first(fn (string $column): bool => in_array($column, $columns, true) && filled($billingProject->{$column} ?? null));
            if ($projectNumber === null) {
                return null;
            }

            $value = trim((string) $billingProject->{$projectNumber});
            $contractAmount = $billingProject->contract_amount ?? $billingProject->calculated_total ?? null;

            return [
                'id' => (int) $billingProject->id,
                'project_number' => $value,
                'project_name' => $billingProject->project_name ?? '',
                'project_code' => $billingProject->project_code ?? '',
                'reference_no' => $billingProject->reference_no ?? '',
                'contract_amount' => is_numeric($contractAmount) ? number_format((float) $contractAmount, 2, '.', '') : '',
                'abc' => is_numeric($billingProject->approved_budget_contract_abc ?? null) ? number_format((float) $billingProject->approved_budget_contract_abc, 2, '.', '') : '',
                'agency' => $billingProject->procuring_entity ?? '',
                'notice_of_award_date' => $billingProject->notice_of_award_date ?? '',
                'start_date' => $billingProject->start_date ?? '',
                'end_date' => $billingProject->end_date ?? '',
                'status' => $billingProject->status ?? '',
            ];
        })->filter()->values();

        return response()->json(['options' => $options])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, ProjectLifecycleSourceMatcher $sourceMatcher, ProjectLifecycleService $lifecycle, ProjectAwardSynchronizationService $projectSync): RedirectResponse
    {
        $validated = $request->validate([
            'ref_no' => ['required', 'string', 'max:50', Rule::unique('projects', 'ref_no')],
            'contract_number' => ['required', 'string', 'max:255'],
            'project_information_id' => ['nullable', 'integer', 'exists:project_information,id'],
            'project_name' => 'required|string|max:1000',
            'agency' => 'required|string|max:255',
            'other_agency' => 'exclude_unless:agency,__other__|required|string|max:255',
            'contract_amount' => 'required|numeric|min:0.01',
            'ABC' => 'required|numeric|min:0.01',
            'notice_of_award_date' => ['nullable', 'date_format:Y-m-d', Rule::requiredIf($request->filled('project_information_id'))],
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'status' => ['required', Rule::in($this->projectStatuses())],
        ], [
            'ref_no.unique' => 'A project with this Reference No. already exists.',
            'other_agency.required' => 'Please enter an agency name.',
        ]);

        if ($validated['agency'] === '__other__') {
            $validated['agency'] = $validated['other_agency'];
        }

        unset($validated['other_agency']);

        $projectInformationId = $validated['project_information_id'] ?? null;
        unset($validated['project_information_id']);

        $validated['project_code'] = $validated['contract_number'] ?? null;
        unset($validated['contract_number']);
        $company = $request->user()->currentCompany();
        if ($company?->code === 'MMC' && Schema::hasColumn('projects', 'company_id')) {
            $validated['company_id'] = $company->company_id;
        }

        try {
            DB::transaction(function () use ($validated, $company, $sourceMatcher, $lifecycle, $request, $projectInformationId, $projectSync): void {
                if ($projectInformationId !== null) {
                    if (! Schema::hasColumn('projects', 'project_information_id')) {
                        throw ValidationException::withMessages([
                            'project_information_id' => 'Bidding document linking is not available yet.',
                        ]);
                    }

                    $bidding = ProjectInformation::query()->lockForUpdate()->findOrFail($projectInformationId);
                    Gate::authorize('update', $bidding);
                    $columns = Schema::getColumnListing('project_information');
                    $selectedNumberColumn = collect(['project_id', 'project_code', 'project_id_no'])
                        ->first(fn (string $column): bool => in_array($column, $columns, true) && filled($bidding->{$column} ?? null));
                    if ($selectedNumberColumn === null || trim((string) $bidding->{$selectedNumberColumn}) !== trim($validated['project_code'])) {
                        throw ValidationException::withMessages([
                            'contract_number' => 'The selected billing document does not match this Project Number. Select it again.',
                        ]);
                    }
                    if ($company !== null && in_array('company_id', $columns, true)
                        && $bidding->company_id !== null && (int) $bidding->company_id !== (int) $company->company_id) {
                        abort(404);
                    }

                    $statusBefore = $bidding->status;
                    $bidding->fill([
                        'reference_no' => $validated['ref_no'],
                        'project_name' => $validated['project_name'],
                        'procuring_entity' => $validated['agency'],
                        'contract_amount' => $validated['contract_amount'],
                        'approved_budget_contract_abc' => $validated['ABC'],
                        'notice_of_award_date' => $validated['notice_of_award_date'],
                        'start_date' => $validated['start_date'],
                        'end_date' => $validated['end_date'],
                        'status' => 'Awarded',
                    ])->saveQuietly();
                    $projectSync->syncFromBidding($bidding, true, $statusBefore !== 'Awarded', $statusBefore, $request->user()->user_id);

                    return;
                }

                $project = Project::create($validated);
                if ($company?->code === 'MMC' && $sourceMatcher->supportsDurableLinks()) {
                    $biddings = $sourceMatcher->biddingsForProject($project, $company);
                    if ($biddings->count() === 1) {
                        $sourceMatcher->autoLink($biddings->first(), $company, $request->user()->user_id, $lifecycle);
                    }
                }
            }, 3);
        } catch (QueryException $e) {
            // Fallback in case two submissions race each other and both
            // pass the validation check above before either one inserts.
            if (($e->errorInfo[1] ?? null) == 1062 && Project::query()->where('ref_no', $validated['ref_no'])->exists()) {
                return back()->withInput()->withErrors([
                    'ref_no' => 'A project with this Reference No. already exists.',
                ]);
            }

            throw $e;
        }

        return back()->with(
            'success',
            'Project added successfully.'
        );
    }

    public function edit(Project $project): View
    {
        if (($bidding = $project->bidding()->first()) !== null) {
            Gate::authorize('update', $bidding);
        }

        $projectStatuses = $this->projectStatuses();
        if (is_string($project->status) && ! in_array($project->status, $projectStatuses, true)) {
            $projectStatuses[] = $project->status;
        }

        return view('projects.edit', compact('project', 'projectStatuses'));
    }

    public function update(Request $request, Project $project, ProjectAwardSynchronizationService $projectSync): JsonResponse|RedirectResponse
    {
        if (($bidding = $project->bidding()->first()) !== null) {
            Gate::authorize('update', $bidding);
        }

        $validated = $request->validate([
            'ref_no' => ['required', 'string', 'max:50', Rule::unique('projects', 'ref_no')->ignore($project->getKey(), 'project_id')],
            'contract_number' => ['required', 'string', 'max:255'],
            'project_name' => ['required', 'string', 'max:1000'],
            'agency' => ['required', 'string', 'max:255'],
            'contract_amount' => ['required', 'numeric', 'min:0.01'],
            'ABC' => ['required', 'numeric', 'min:0.01'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'status' => ['required', Rule::in(array_values(array_unique([...$this->projectStatuses(), $project->status])))],
        ]);

        $validated['project_code'] = $validated['contract_number'] ?? null;
        unset($validated['contract_number']);

        DB::transaction(function () use ($project, $validated, $projectSync): void {
            $lockedProject = Project::query()->whereKey($project->getKey())->lockForUpdate()->firstOrFail();
            $lockedProject->update($validated);
            $projectSync->syncFromProject($lockedProject, $validated);
        }, 3);

        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->route('projects.index')->with('success', 'Project updated successfully.');
    }

    public function destroy(Project $project): RedirectResponse
    {
        return DB::transaction(function () use ($project): RedirectResponse {
            $lockedProject = Project::query()->whereKey($project->getKey())->lockForUpdate()->firstOrFail();

            if (in_array(mb_strtolower(trim((string) $lockedProject->status)), ['completed', 'ongoing', 'delivered'], true)) {
                return redirect()->route('projects.index')->with('error', 'Projects with a Completed, Ongoing, or Delivered status cannot be deleted.');
            }

            if (Schema::hasColumn('projects', 'project_information_id') && $lockedProject->bidding()->exists()) {
                return redirect()->route('projects.index')->with('error', 'Manage this project through its linked bidding record.');
            }

            if ($this->hasDependentRecords($lockedProject)) {
                return redirect()->route('projects.index')->with('error', 'This project has linked records and cannot be deleted.');
            }

            $lockedProject->delete();

            return redirect()->route('projects.index')->with('success', 'Project deleted successfully.');
        }, 3);
    }

    private function hasDependentRecords(Project $project): bool
    {
        foreach (['AR_settings', 'deliveries', 'documents', 'invoices', 'item', 'items', 'lot', 'sales_generation', 'schools_project', 'project_items', 'project_financial_plans'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'project_id') && DB::table($table)->where('project_id', $project->getKey())->exists()) {
                return true;
            }
        }

        return false;
    }

    public function filter(Request $request)
    {
        $query = Project::query();

        if ($request->year) {
            $query->whereYear(
                'created_at',
                $request->year
            );
        }

        if ($request->agency) {
            $query->where(
                'agency',
                $request->agency
            );
        }

        if ($request->status) {
            $query->where(
                'status',
                $request->status
            );
        }

        return response()->json(
            $query
                ->orderBy('project_id')
                ->get()
        );
    }

    public function show(Project $project, ProjectDetailsService $details, ProjectBiddingEvidenceService $biddingEvidenceService): View
    {
        if (Schema::hasTable('project_information')) {
            $project->load('bidding');
            if ($project->bidding && Schema::hasTable('project_award_events')) {
                $project->bidding->load('awardEvents');
            }
        }
        $pplPlan = null;
        $canViewPpl = auth()->user()?->hasRole('finance') === true
            && $project->bidding?->status === 'Awarded';
        if ($canViewPpl && Schema::hasColumn('project_financial_plans', 'lot_group_key')) {
            $awardedLotNumbers = $project->bidding->lots()->where('is_awarded', true)->get(['lot_no'])
                ->sort(fn ($left, $right): int => strnatcmp((string) $left->lot_no, (string) $right->lot_no))
                ->pluck('lot_no');
            if ($awardedLotNumbers->isNotEmpty()) {
                $lotGroupKey = $awardedLotNumbers->map(fn ($lot): string => trim((string) $lot))->implode('|');
                $pplPlan = ProjectFinancialPlan::query()
                    ->where('company_id', auth()->user()->currentCompany()?->company_id)
                    ->where('project_id', $project->project_id)
                    ->where('lot_group_key', $lotGroupKey)
                    ->first();
            }
        }
        /*
        |--------------------------------------------------------------------------
        | AR SETTINGS
        |--------------------------------------------------------------------------
        */

        $arSettings = DB::table('AR_settings as ar')
            ->leftJoin(
                'projects as p',
                'p.project_id',
                '=',
                'ar.project_id'
            )
            ->where(
                'ar.project_id',
                $project->project_id
            )
            ->select([
                DB::raw(
                    'COALESCE(ar.project_name, p.project_name) as project_name'
                ),

                'ar.company',
                'ar.client',
                'ar.ar_company_footer',
                'ar.ar_address_footer',
                'ar.ar_contact_footer',

                DB::raw(
                    'COALESCE(ar.display_label, 0) as display_label'
                ),

                DB::raw(
                    "COALESCE(ar.ar_logo, 'logo.webp') as ar_logo"
                ),

                DB::raw(
                    'COALESCE(ar.display_school_id, 0) as display_school_id'
                ),

                DB::raw(
                    'COALESCE(ar.label_school_id, 0) as label_school_id'
                ),

                DB::raw(
                    'COALESCE(ar.label_municipality, 0) as label_municipality'
                ),

                DB::raw(
                    'COALESCE(ar.label_division, 0) as label_division'
                ),

                DB::raw(
                    'COALESCE(ar.label_region, 0) as label_region'
                ),
            ])
            ->first();

        /*
        |--------------------------------------------------------------------------
        | CREATE DEFAULT AR SETTINGS IF NONE EXIST
        |--------------------------------------------------------------------------
        */

        if (! $arSettings) {

            $arSettings = (object) [
                'project_name' => $project->project_name,

                'company' => '',
                'client' => '',

                'ar_company_footer' => '',
                'ar_address_footer' => '',
                'ar_contact_footer' => '',

                'display_label' => 0,
                'display_school_id' => 0,

                'ar_logo' => 'logo.webp',

                'label_school_id' => 0,
                'label_municipality' => 0,
                'label_division' => 0,
                'label_region' => 0,
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | LOGO FILES
        |--------------------------------------------------------------------------
        */

        $logoPath = public_path(
            'assets/uploads/logo'
        );

        $logoFiles = [];

        if (is_dir($logoPath)) {

            $files = scandir($logoPath);

            foreach ($files as $file) {

                if (
                    $file === '.' ||
                    $file === '..'
                ) {
                    continue;
                }

                $extension = strtolower(
                    pathinfo(
                        $file,
                        PATHINFO_EXTENSION
                    )
                );

                if (
                    in_array(
                        $extension,
                        [
                            'png',
                            'jpg',
                            'jpeg',
                            'webp',
                        ]
                    )
                ) {
                    $logoFiles[] = $file;
                }
            }
        }

        /*
        |--------------------------------------------------------------------------
        | PROJECT STRUCTURE
        |--------------------------------------------------------------------------
        */

        $summary = $details->summary($project);
        $lotContractAmount = Schema::hasColumn('lot', 'contract_price')
            ? (DB::table('lot')->where('project_id', $project->project_id)->sum('contract_price') ?? 0)
            : 0;
        $biddingEvidence = $biddingEvidenceService->forProject($project, auth()->user()?->currentCompany());
        $structureIsSmall = $summary['lotCount'] <= 100 && $summary['keystageCount'] <= 100;
        $lots = $structureIsSmall ? $details->lotRecords($project)->limit(100)->get() : collect();
        $keystages = $structureIsSmall ? $details->keystageRecords($project)->limit(100)->get() : collect();
        $details->attachKeystages($lots, $keystages);
        $canViewLogisticsPartners = auth()->user()?->currentCompany()?->code === 'MMC'
            && Gate::allows('viewAny', LogisticsIntegration::class)
            && Schema::hasTable('logistics_integrations')
            && Schema::hasTable('logistics_integration_projects')
            && Schema::hasTable('logistics_integration_credentials');
        $logisticsPartners = $canViewLogisticsPartners
            ? LogisticsIntegration::query()
                ->whereHas('projects', fn ($query) => $query->where('projects.project_id', $project->project_id))
                ->where('status', 'active')
                ->where(function ($query): void {
                    $query->where('authentication_method', 'manual')
                        ->orWhereHas('credentials', fn ($credentials) => $credentials->where('status', 'active')
                            ->where(fn ($expires) => $expires->whereNull('expires_at')->orWhere('expires_at', '>', now())));
                })
                ->withCount('credentials')
                ->orderBy('name')
                ->get(['id', 'integration_id', 'name', 'authentication_method', 'status'])
            : collect();

        /*
        |--------------------------------------------------------------------------
        | PROJECT VIEW
        |--------------------------------------------------------------------------
        */

        return view('projects.show', [
            'project' => $project,
            'structureIsSmall' => $structureIsSmall,
            'lots' => $lots,
            'keystageLots' => DB::table('lot')->where('project_id', $project->project_id)->orderBy('lot_name')->get(['lot_id', 'lot_name']),
            'keystages' => $keystages,
            'arSettings' => $arSettings,
            'logoFiles' => $logoFiles,
            'biddingEvidence' => $biddingEvidence,
            'lotContractAmount' => $lotContractAmount,
            'canUpdateLotContractPrice' => $this->canUpdateLotContractPrice($project),
            'canViewPpl' => $canViewPpl,
            'pplPlan' => $pplPlan,
            'canViewLogisticsPartners' => $canViewLogisticsPartners,
            'canManageLogisticsPartners' => Gate::allows('create', LogisticsIntegration::class),
            'logisticsPartners' => $logisticsPartners,
        ] + $summary);
    }

    public function financeShow(Request $request, Project $project): View
    {
        Gate::authorize('viewAny', ProjectInformation::class);

        $company = $request->user()?->currentCompany();
        abort_unless($company?->code === 'MMC', 403);

        if (Schema::hasColumn('projects', 'company_id') && $project->company_id !== null) {
            abort_unless((int) $project->company_id === (int) $company->company_id, 404);
        }

        return view('finance.projects.show', [
            'project' => $project,
        ]);
    }

    /** @return list<string> */
    private function projectStatuses(): array
    {
        return [
            'Pending', 'Ongoing', 'Implementation', 'PDI', 'Delivered', 'Completed', 'Cancelled',
        ];
    }

    public function schoolsData(Request $request, Project $project, ProjectDetailsService $details): JsonResponse
    {
        return $this->detailData($request, $project, $details, 'schools');
    }

    public function itemsData(Request $request, Project $project, ProjectDetailsService $details): JsonResponse
    {
        return $this->detailData($request, $project, $details, 'items');
    }

    public function packagesData(Request $request, Project $project, ProjectDetailsService $details): JsonResponse
    {
        return $this->detailData($request, $project, $details, 'packages');
    }

    public function lotsData(Request $request, Project $project, ProjectDetailsService $details): JsonResponse
    {
        return $this->detailData($request, $project, $details, 'lots');
    }

    public function updateLotContractPrice(Request $request, Project $project, int $lotId): JsonResponse
    {
        if (Schema::hasTable('project_information') && ($bidding = $project->bidding()->first()) !== null) {
            Gate::authorize('update', $bidding);
        }

        $validated = $request->validate([
            'contract_price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
        ]);

        return DB::transaction(function () use ($project, $lotId, $validated): JsonResponse {
            $lot = DB::table('lot')
                ->where('lot_id', $lotId)
                ->where('project_id', $project->project_id)
                ->lockForUpdate()
                ->first();

            if (! $lot) {
                abort(404);
            }

            DB::table('lot')
                ->where('lot_id', $lotId)
                ->where('project_id', $project->project_id)
                ->update(['contract_price' => $validated['contract_price']]);
            $contractAmount = DB::table('lot')->where('project_id', $project->project_id)->sum('contract_price') ?? 0;

            return response()->json([
                'success' => true,
                'contract_price' => number_format((float) $validated['contract_price'], 2, '.', ''),
                'contract_price_display' => '₱'.number_format((float) $validated['contract_price'], 2),
                'contract_amount' => number_format((float) $contractAmount, 2, '.', ''),
                'contract_amount_display' => '₱'.number_format((float) $contractAmount, 2),
            ]);
        }, 3);
    }

    public function keystagesData(Request $request, Project $project, ProjectDetailsService $details): JsonResponse
    {
        return $this->detailData($request, $project, $details, 'keystage');
    }

    public function updateKeystage(Request $request, Project $project, Keystage $keystage): RedirectResponse
    {
        $this->authorizeKeystageProject($project, $keystage);

        $validated = $request->validate([
            'keystage_id' => ['sometimes', 'required', 'integer'],
            'lot_id' => ['sometimes', 'required', 'integer', 'exists:lot,lot_id'],
            'keystage_num' => ['sometimes', 'required', 'integer', 'min:1'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        if (isset($validated['lot_id']) && ! DB::table('lot')->where('lot_id', $validated['lot_id'])->where('project_id', $project->project_id)->exists()) {
            return back()->withInput()->withErrors(['lot_id' => 'Choose a lot in this project.']);
        }

        unset($validated['keystage_id']);

        $keystage->fill($validated)->save();

        return redirect()->route('projects.show', ['project' => $project, 'tab' => 'keystage'])->with('success', 'Key Stage updated successfully.');
    }

    public function destroyKeystage(Project $project, Keystage $keystage): RedirectResponse
    {
        $this->authorizeKeystageProject($project, $keystage);

        $dependentRecords = [];
        if (Schema::hasTable('deliveries') && DB::table('deliveries')->where('keystage_id', $keystage->keystage_id)->exists()) {
            $dependentRecords[] = 'deliveries';
        }
        if (Schema::hasTable('package') && Schema::hasColumn('package', 'keystage_id') && DB::table('package')->where('keystage_id', $keystage->keystage_id)->exists()) {
            $dependentRecords[] = 'packages';
        }

        if ($dependentRecords !== []) {
            return redirect()->route('projects.show', ['project' => $project, 'tab' => 'keystage'])->with('error', 'This Key Stage is linked to existing '.implode(' and ', $dependentRecords).'. Remove or reassign those records before deleting it.');
        }

        try {
            $keystage->delete();
        } catch (QueryException) {
            return redirect()->route('projects.show', ['project' => $project, 'tab' => 'keystage'])->with('error', 'This Key Stage is still used by another record and cannot be deleted.');
        }

        return redirect()->route('projects.show', ['project' => $project, 'tab' => 'keystage'])->with('success', 'Key Stage deleted successfully.');
    }

    private function authorizeKeystageProject(Project $project, Keystage $keystage): void
    {
        abort_unless(DB::table('lot')->where('lot_id', $keystage->lot_id)->where('project_id', $project->project_id)->exists(), 404);

        if (Schema::hasTable('project_information') && ($bidding = $project->bidding()->first()) !== null) {
            Gate::authorize('update', $bidding);
        }
    }

    public function detailOptions(Request $request, Project $project, ProjectDetailsService $details): JsonResponse
    {
        $filters = $this->detailFilters($request);
        $request->validate(['section' => ['required', 'in:schools,items,packages,keystage']]);
        if ($request->input('section') === 'schools') {
            $request->validate(['level' => ['required', 'in:region,division,municipality']]);
        }

        return response()->json($details->options($project, $request->input('section'), $filters))
            ->header('Cache-Control', 'private, no-store');
    }

    private function detailData(Request $request, Project $project, ProjectDetailsService $details, string $section): JsonResponse
    {
        $records = $details->records($project, $section, $this->detailFilters($request));
        $itemPackageQuantities = $section === 'items' ? $details->itemPackageQuantities($project, $records->getCollection()) : collect();
        $totalCount = match ($section) {
            'schools' => $details->schools($project)->count(),
            'items' => $details->items($project)->count(),
            'packages' => $details->packages($project)->count(),
            'lots' => $details->lots($project)->count(),
            'keystage' => $details->keystages($project)->count(),
        };

        return response()->json([
            'html' => view('projects.partials.'.$section.'-rows', [($section === 'keystage' ? 'keystages' : $section) => $records, 'project' => $project, 'itemPackageQuantities' => $itemPackageQuantities, 'canUpdateLotContractPrice' => $section === 'lots' && $this->canUpdateLotContractPrice($project), 'rowOffset' => ($records->currentPage() - 1) * $records->perPage()])->render(),
            'current_page' => $records->currentPage(),
            'last_page' => $records->lastPage(),
            'per_page' => $records->perPage(),
            'total' => $records->total(),
            'total_count' => $totalCount,
            'from' => $records->firstItem(),
            'to' => $records->lastItem(),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function canUpdateLotContractPrice(Project $project): bool
    {
        if (! Schema::hasTable('project_information')) {
            return true;
        }

        $bidding = $project->bidding()->first();

        return $bidding === null || Gate::allows('update', $bidding);
    }

    /** @return array<string, mixed> */
    private function detailFilters(Request $request): array
    {
        return $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'region' => ['nullable', 'string', 'max:255'],
            'division' => ['nullable', 'string', 'max:255'],
            'municipality' => ['nullable', 'string', 'max:255'],
            'item_type' => ['nullable', 'string', 'max:255'],
            'package_type' => ['nullable', 'string', 'max:255'],
            'lot' => ['nullable', 'integer', 'min:1'],
            'keystage' => ['nullable', 'integer', 'min:1'],
            'level' => ['nullable', 'in:region,division,municipality,lot,keystage,type'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
    }
}
