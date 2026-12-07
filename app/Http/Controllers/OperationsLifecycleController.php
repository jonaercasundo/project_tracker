<?php

namespace App\Http\Controllers;

use App\Models\BiddingDocument;
use App\Models\Company;
use App\Models\Delivery;
use App\Models\DeliveryBillingRecord;
use App\Models\Lot;
use App\Models\MmcPplSourceLink;
use App\Models\PplForm;
use App\Models\Project;
use App\Models\ProjectInformation;
use App\Models\ProjectLifecycleEvent;
use App\Models\ProjectLifecycleTask;
use App\Models\ProjectLifecycleTrack;
use App\Models\ProjectLot;
use App\Models\User;
use App\Services\ProjectDeliveryProgressService;
use App\Services\ProjectLifecycleService;
use App\Services\ProjectLifecycleSourceMatcher;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OperationsLifecycleController extends Controller
{
    public function reconcile(Request $request, ProjectLifecycleSourceMatcher $matcher): View
    {
        Gate::authorize('verifyLifecycleEvidence', ProjectInformation::class);
        $company = $this->requireMmcCompany($request->user());
        abort_unless($matcher->supportsDurableLinks(), 409);
        $biddings = ProjectInformation::query()->with('lots')->where('company_id', $company->company_id)
            ->whereDoesntHave('implementationProject')->latest('id')->paginate(20)->withQueryString();
        $candidates = $biddings->getCollection()->mapWithKeys(fn (ProjectInformation $bidding): array => [
            $bidding->getKey() => $matcher->candidates($bidding, $company),
        ]);

        return view('operation.lifecycle.reconcile', compact('biddings', 'candidates'));
    }

    public function confirmSourceLink(Request $request, ProjectLifecycleSourceMatcher $matcher, ProjectLifecycleService $lifecycle): RedirectResponse
    {
        Gate::authorize('verifyLifecycleEvidence', ProjectInformation::class);
        $company = $this->requireMmcCompany($request->user());
        abort_unless($matcher->supportsDurableLinks(), 409);
        $validated = $request->validate([
            'bidding_id' => ['required', 'integer', 'exists:project_information,id'],
            'project_id' => ['required', 'integer', 'exists:projects,project_id'],
        ]);

        $matcher->link(
            ProjectInformation::query()->findOrFail($validated['bidding_id']),
            Project::query()->findOrFail($validated['project_id']),
            $company, $request->user()->user_id, $lifecycle, 'source_link_confirmed',
        );

        return back()->with('success', 'Existing Bidding and Project List records linked. Their statuses were not changed.');
    }

    public function index(Request $request, ProjectLifecycleService $lifecycle, ProjectDeliveryProgressService $deliveryProgress): View
    {
        Gate::authorize('viewAny', ProjectInformation::class);
        $company = $this->requireMmcCompany($request->user());
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'agency' => ['nullable', 'string', 'max:255'],
            'stage' => ['nullable', Rule::in(array_keys(config('project_lifecycle.stages')))],
            'status' => ['nullable', Rule::in(array_unique(array_merge(
                array_keys(config('project_lifecycle.project_status_mapping')),
                array_keys(config('project_lifecycle.bidding_status_mapping')),
                config('project_lifecycle.outcomes'),
                ['open'],
            )))],
            'owner' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'overdue' => ['nullable', Rule::in(['1'])],
            'lot' => ['nullable', 'string', 'max:50'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'bidding_status' => ['nullable', Rule::in(array_keys(config('project_lifecycle.bidding_status_mapping')))],
            'operational_status' => ['nullable', Rule::in(array_keys(config('project_lifecycle.project_status_mapping')))],
            'link' => ['nullable', Rule::in(['linked', 'unlinked'])],
        ]);

        $tracksQuery = ProjectLifecycleTrack::query()
            ->where('company_id', $company->company_id)
            ->with(['project', 'bidding', 'legacyLot', 'biddingLot', 'owner']);
        if (Schema::hasColumn('projects', 'company_id')) {
            $tracksQuery->where(fn ($query) => $query->whereNull('project_id')
                ->orWhereHas('project', fn ($projects) => $this->scopeCompanyOwned($projects, 'projects', $company)));
        }
        if (Schema::hasColumn('project_information', 'company_id')) {
            $tracksQuery->where(fn ($query) => $query->whereNull('project_information_id')
                ->orWhereHas('bidding', fn ($biddings) => $this->scopeCompanyOwned($biddings, 'project_information', $company)));
        }
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $tracksQuery->where(function ($query) use ($search): void {
                $query->whereHas('project', fn ($projects) => $projects->where('project_name', 'like', '%'.$search.'%')
                    ->orWhere('project_code', 'like', '%'.$search.'%')->orWhere('ref_no', 'like', '%'.$search.'%'))
                    ->orWhereHas('bidding', fn ($biddings) => $biddings->where('project_name', 'like', '%'.$search.'%')
                        ->orWhere('project_id', 'like', '%'.$search.'%')->orWhere('project_code', 'like', '%'.$search.'%')
                        ->orWhere('reference_no', 'like', '%'.$search.'%'))
                    ->orWhereHas('legacyLot', fn ($lots) => $lots->where('lot_name', 'like', '%'.$search.'%'))
                    ->orWhereHas('biddingLot', fn ($lots) => $lots->where('lot_no', 'like', '%'.$search.'%'));
            });
        }
        if (! empty($filters['agency'])) {
            $agency = $filters['agency'];
            $tracksQuery->where(fn ($query) => $query->whereHas('project', fn ($projects) => $projects->where('agency', $agency))
                ->orWhereHas('bidding', fn ($biddings) => $biddings->where('procuring_entity', $agency)));
        }
        if (! empty($filters['stage'])) {
            $projectStatuses = collect(config('project_lifecycle.project_status_mapping'))->filter(fn (array $mapping): bool => $mapping['stage'] === $filters['stage'])->keys();
            $biddingStatuses = collect(config('project_lifecycle.bidding_status_mapping'))->filter(fn (array $mapping): bool => $mapping['stage'] === $filters['stage'])->keys();
            $tracksQuery->where(fn ($query) => $query->whereHas('project', fn ($projects) => $projects->whereIn('status', $projectStatuses))
                ->orWhere(fn ($unlinked) => $unlinked->whereNull('project_id')->whereHas('bidding', fn ($biddings) => $biddings->whereIn('status', $biddingStatuses))));
        }
        if (! empty($filters['bidding_status'])) {
            $tracksQuery->whereHas('bidding', fn ($biddings) => $biddings->where('status', $filters['bidding_status']));
        }
        if (! empty($filters['operational_status'])) {
            $tracksQuery->whereHas('project', fn ($projects) => $projects->where('status', $filters['operational_status']));
        }
        if (! empty($filters['link'])) {
            $tracksQuery->{$filters['link'] === 'linked' ? 'whereNotNull' : 'whereNull'}('project_id');
        }
        if (! empty($filters['year'])) {
            $tracksQuery->where(fn ($query) => $query->whereHas('project', fn ($projects) => $projects->whereYear('start_date', $filters['year']))
                ->orWhereHas('bidding', fn ($biddings) => $biddings->whereYear('created_at', $filters['year'])));
        }
        if (array_key_exists('status', $filters) && $filters['status'] !== '') {
            $isOutcome = in_array($filters['status'], config('project_lifecycle.outcomes'), true);
            $isLegacyStatus = array_key_exists($filters['status'], config('project_lifecycle.project_status_mapping'))
                || array_key_exists($filters['status'], config('project_lifecycle.bidding_status_mapping'));
            if ($isOutcome && $isLegacyStatus) {
                $tracksQuery->where(fn ($query) => $query->where('outcome', $filters['status'])
                    ->orWhereHas('project', fn ($projects) => $projects->where('status', $filters['status']))
                    ->orWhereHas('bidding', fn ($biddings) => $biddings->where('status', $filters['status'])));
            } elseif ($isOutcome) {
                $tracksQuery->where('outcome', $filters['status']);
            } elseif ($filters['status'] === 'open') {
                $tracksQuery->whereNull('outcome');
            } else {
                $tracksQuery->where(fn ($query) => $query->whereHas('project', fn ($projects) => $projects->where('status', $filters['status']))
                    ->orWhereHas('bidding', fn ($biddings) => $biddings->where('status', $filters['status'])));
            }
        }
        if (! empty($filters['owner'])) {
            $tracksQuery->where(fn ($query) => $query->where('owner_user_id', $filters['owner'])
                ->orWhereHas('tasks', fn ($tasks) => $tasks->where('owner_user_id', $filters['owner'])));
        }
        if (! empty($filters['from'])) {
            $tracksQuery->where(fn ($query) => $query->whereDate('next_action_due_at', '>=', $filters['from'])
                ->orWhereHas('tasks', fn ($tasks) => $tasks->whereDate('due_at', '>=', $filters['from'])));
        }
        if (! empty($filters['to'])) {
            $tracksQuery->where(fn ($query) => $query->whereDate('next_action_due_at', '<=', $filters['to'])
                ->orWhereHas('tasks', fn ($tasks) => $tasks->whereDate('due_at', '<=', $filters['to'])));
        }
        if (! empty($filters['overdue'])) {
            $tracksQuery->whereNull('outcome')->where(fn ($query) => $query
                ->where(fn ($actions) => $actions->whereNotNull('next_action_due_at')->where('next_action_due_at', '<', now()))
                ->orWhereHas('tasks', fn ($tasks) => $tasks->where('status', 'open')->whereNotNull('due_at')->where('due_at', '<', now())));
        }
        if (! empty($filters['lot'])) {
            $lot = $filters['lot'];
            $tracksQuery->where(fn ($query) => $query->whereHas('legacyLot', fn ($lots) => $lots->where('lot_name', $lot))
                ->orWhereHas('biddingLot', fn ($lots) => $lots->where('lot_no', $lot)));
        }

        $tracks = $tracksQuery->latest('updated_at')->get();
        $tracks->each(function (ProjectLifecycleTrack $track) use ($lifecycle): void {
            $track->setAttribute('display_state', $lifecycle->displayState($track->project, $track->bidding));
        });
        $biddingsQuery = $this->scopeCompanyOwned(ProjectInformation::query()->with('lots'), 'project_information', $company);
        if ($search !== '') {
            $biddingsQuery->where(fn ($query) => $query->where('project_name', 'like', '%'.$search.'%')
                ->orWhere('project_id', 'like', '%'.$search.'%')->orWhere('project_code', 'like', '%'.$search.'%')
                ->orWhere('reference_no', 'like', '%'.$search.'%')
                ->orWhere('procuring_entity', 'like', '%'.$search.'%')
                ->orWhereHas('implementationProject', fn ($projects) => $this->scopeCompanyOwned($projects, 'projects', $company)
                    ->where(fn ($match) => $match->where('project_name', 'like', '%'.$search.'%')
                        ->orWhere('project_code', 'like', '%'.$search.'%')->orWhere('ref_no', 'like', '%'.$search.'%')))
                ->orWhereHas('lots', fn ($lots) => $lots->where('lot_no', 'like', '%'.$search.'%')));
        }
        if (! empty($filters['agency'])) {
            $biddingsQuery->where('procuring_entity', $filters['agency']);
        }
        if (! empty($filters['stage'])) {
            $biddingsQuery->where(fn ($query) => $query->whereHas('implementationProject', fn ($projects) => $this->scopeCompanyOwned($projects->whereIn('status', $projectStatuses), 'projects', $company))
                ->orWhere(fn ($unlinked) => $unlinked->whereDoesntHave('implementationProject', fn ($projects) => $this->scopeCompanyOwned($projects, 'projects', $company))->whereIn('status', $biddingStatuses)));
        }
        if (! empty($filters['bidding_status'])) {
            $biddingsQuery->where('status', $filters['bidding_status']);
        }
        if (! empty($filters['operational_status'])) {
            $biddingsQuery->whereHas('implementationProject', fn ($projects) => $this->scopeCompanyOwned($projects->where('status', $filters['operational_status']), 'projects', $company));
        }
        if (! empty($filters['link'])) {
            $biddingsQuery->{$filters['link'] === 'linked' ? 'whereHas' : 'whereDoesntHave'}('implementationProject',
                fn ($projects) => $this->scopeCompanyOwned($projects, 'projects', $company));
        }
        if (! empty($filters['year'])) {
            $biddingsQuery->whereYear('created_at', $filters['year']);
        }
        if (! empty($filters['status'])) {
            if (array_key_exists($filters['status'], config('project_lifecycle.bidding_status_mapping'))) {
                $biddingsQuery->where('status', $filters['status']);
            } elseif ($filters['status'] === 'open') {
                $biddingsQuery->whereNotIn('status', ['Cancelled', 'Completed']);
            } elseif (! in_array($filters['status'], config('project_lifecycle.project_status_mapping'), true)) {
                $biddingsQuery->whereRaw('1 = 0');
            }
        }
        if (! empty($filters['lot'])) {
            $biddingsQuery->whereHas('lots', fn ($lots) => $lots->where('lot_no', $filters['lot']));
        }
        if (! empty($filters['from'])) {
            $biddingsQuery->whereDate('bid_submission_deadline', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $biddingsQuery->whereDate('bid_submission_deadline', '<=', $filters['to']);
        }
        if (! empty($filters['overdue'])) {
            $biddingsQuery->whereNotNull('bid_submission_deadline')->whereDate('bid_submission_deadline', '<', today())
                ->whereNotIn('status', ['Awarded', 'Cancelled', 'Completed']);
        }
        $biddings = $biddingsQuery->latest('id')->get();
        $pageBiddings = $biddings;
        if (Schema::hasColumn('projects', 'project_information_id')) {
            $projectMatches = $this->scopeCompanyOwned(Project::query(), 'projects', $company)
                ->whereIn('project_information_id', $pageBiddings->modelKeys())->get()->groupBy('project_information_id');
            $verifiedProjects = $pageBiddings->mapWithKeys(fn (ProjectInformation $bidding): array => [
                $bidding->getKey() => $projectMatches->get($bidding->getKey(), collect())->count() === 1
                    ? $projectMatches->get($bidding->getKey())->first() : null,
            ]);
        } else {
            $legacyIds = $pageBiddings->pluck('project_id')->filter(fn ($id): bool => ctype_digit((string) $id))->unique();
            $legacyCounts = ProjectInformation::query()->whereIn('project_id', $legacyIds)
                ->selectRaw('project_id, COUNT(*) as total')->groupBy('project_id')->pluck('total', 'project_id');
            $legacyProjects = $this->scopeCompanyOwned(Project::query(), 'projects', $company)
                ->whereIn('project_id', $legacyIds)->get()->keyBy('project_id');
            $verifiedProjects = $pageBiddings->mapWithKeys(fn (ProjectInformation $bidding): array => [
                $bidding->getKey() => (int) $legacyCounts->get($bidding->project_id) === 1
                    ? $legacyProjects->get((int) $bidding->project_id) : null,
            ]);
        }
        $pageBiddings->each(function (ProjectInformation $bidding) use ($lifecycle, $verifiedProjects): void {
            $project = $verifiedProjects->get($bidding->getKey());
            $bidding->setRelation('verifiedLifecycleProject', $project);
            $bidding->setAttribute('display_state', $lifecycle->displayState($project, $bidding));
        });
        $projectsQuery = $this->scopeCompanyOwned(Project::query(), 'projects', $company);
        if (! empty($filters['stage'])) {
            $projectsQuery->whereIn('status', $projectStatuses);
        }
        if ($search !== '') {
            $projectsQuery->where(fn ($query) => $query->where('project_name', 'like', '%'.$search.'%')
                ->orWhere('project_code', 'like', '%'.$search.'%')->orWhere('ref_no', 'like', '%'.$search.'%'));
        }
        $projects = $projectsQuery->orderByDesc('project_id')->get();
        $sourceRows = $this->buildLifecycleIndexRows($tracks, $biddings, $projects, $lifecycle);
        $perPage = 20;
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $pageRows = $sourceRows->forPage($currentPage, $perPage)->values();
        $projectIds = $pageRows->pluck('project')->filter()->pluck('project_id')->map(fn ($projectId): int => (int) $projectId)->unique()->values()->all();
        if ($projectIds !== []) {
            $operationalProjects = $deliveryProgress->lifecycleCounts($projectIds);
            $pageRows->transform(function (array $row) use ($operationalProjects): array {
                $row['display'] = $this->withOperationalStage($row['display'], $operationalProjects->get($row['project']?->project_id));

                return $row;
            });
        }
        $pageRows = $this->attachFactoryCostForms($pageRows, $company);
        $records = new LengthAwarePaginator(
            $pageRows,
            $sourceRows->count(),
            $perPage,
            $currentPage,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return view('operation.lifecycle.index', [
            'records' => $records,
            'filters' => $filters,
            'stages' => array_keys(config('project_lifecycle.stages')),
            'readOnly' => request()->routeIs('finance.operations.lifecycle.*'),
        ]);
    }

    /**
     * Add verified, company-owned PPL forms to their corresponding finance project rows.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function attachFactoryCostForms(Collection $rows, Company $company): Collection
    {
        if (! request()->routeIs('finance.operations.lifecycle.*')
            || $rows->isEmpty()
            || ! Schema::hasTable('mmc_ppl_source_links')
            || ! Schema::hasTable('ppl_factory_cost_lines')
            || ! Schema::hasColumn('ppl_forms', 'company_id')) {
            return $rows;
        }

        $projectIds = $rows->pluck('project')->filter()->pluck('project_id')->unique()->values();
        $biddingIds = $rows->pluck('bidding')->filter()->map(fn (ProjectInformation $bidding): int => (int) $bidding->getKey())->unique()->values();
        $links = MmcPplSourceLink::query()
            ->where('company_id', $company->company_id)
            ->where('match_status', 'verified')
            ->where(fn ($query) => $query
                ->when($projectIds->isNotEmpty(), fn ($matches) => $matches->whereIn('project_id', $projectIds))
                ->when($biddingIds->isNotEmpty(), fn ($matches) => $matches->orWhereIn('project_information_id', $biddingIds)))
            ->with(['pplForm' => fn ($forms) => $forms
                ->where('company_id', $company->company_id)
                ->withCount(['factoryCostLines' => fn ($lines) => $lines->where('company_id', $company->company_id)])])
            ->get();

        return $rows->map(function (array $row) use ($links): array {
            $track = $row['track'];
            $projectId = $row['project']?->project_id;
            $biddingId = $row['bidding']?->getKey();
            $row['factory_cost_forms'] = $links->filter(function (MmcPplSourceLink $link) use ($track, $projectId, $biddingId): bool {
                if ($link->pplForm === null
                    || ($projectId !== null && (int) $link->project_id !== (int) $projectId)
                    || ($biddingId !== null && (int) $link->project_information_id !== (int) $biddingId)) {
                    return false;
                }

                if ($track?->legacy_lot_id !== null && (int) $link->legacy_lot_id !== (int) $track->legacy_lot_id) {
                    return false;
                }

                return $track?->bidding_lot_id === null || (int) $link->bidding_lot_id === (int) $track->bidding_lot_id;
            })->map(fn (MmcPplSourceLink $link): PplForm => $link->pplForm)->values();

            return $row;
        });
    }

    /**
     * Combine explicit lifecycle tracking rows with all matching Project List and Bidding records.
     *
     * @param  Collection<int, ProjectLifecycleTrack>  $tracks
     * @param  Collection<int, ProjectInformation>  $biddings
     * @param  Collection<int, Project>  $projects
     * @return Collection<int, array{track: ?ProjectLifecycleTrack, project: ?Project, bidding: ?ProjectInformation, display: array{bidding_status: ?string, project_status: ?string, effective_stage: string, linked: bool, discrepancy: bool}, lot_label: ?string, detail_url: string, sort_timestamp: int}>
     */
    private function buildLifecycleIndexRows(Collection $tracks, Collection $biddings, Collection $projects, ProjectLifecycleService $lifecycle): Collection
    {
        $rows = collect();
        $coveredProjectIds = [];
        $coveredBiddingIds = [];

        foreach ($tracks as $track) {
            $project = $track->project;
            $bidding = $track->bidding;
            if ($bidding) {
                $bidding = $biddings->first(fn (ProjectInformation $candidate): bool => (int) $candidate->getKey() === (int) $bidding->getKey()) ?? $bidding;
            }
            if ($project && ! $bidding) {
                $bidding = $biddings->first(fn (ProjectInformation $candidate): bool => $candidate->verifiedLifecycleProject?->project_id === $project->project_id);
            }
            if ($bidding && ! $project) {
                $project = $bidding->verifiedLifecycleProject;
            }
            if ($project) {
                $coveredProjectIds[(string) $project->getKey()] = true;
            }
            if ($bidding) {
                $coveredBiddingIds[(string) $bidding->getKey()] = true;
            }

            $rows->push($this->lifecycleIndexRow($track, $project, $bidding, $lifecycle));
        }

        foreach ($biddings as $bidding) {
            $project = $bidding->verifiedLifecycleProject;
            if (isset($coveredBiddingIds[(string) $bidding->getKey()])
                || ($project && isset($coveredProjectIds[(string) $project->getKey()]))) {
                continue;
            }

            if ($project) {
                $coveredProjectIds[(string) $project->getKey()] = true;
            }
            $coveredBiddingIds[(string) $bidding->getKey()] = true;
            $rows->push($this->lifecycleIndexRow(null, $project, $bidding, $lifecycle));
        }

        foreach ($projects as $project) {
            if (isset($coveredProjectIds[(string) $project->getKey()])) {
                continue;
            }

            $bidding = $biddings->first(fn (ProjectInformation $candidate): bool => $candidate->verifiedLifecycleProject?->project_id === $project->project_id);
            if ($bidding && isset($coveredBiddingIds[(string) $bidding->getKey()])) {
                continue;
            }

            $coveredProjectIds[(string) $project->getKey()] = true;
            if ($bidding) {
                $coveredBiddingIds[(string) $bidding->getKey()] = true;
            }
            $rows->push($this->lifecycleIndexRow(null, $project, $bidding, $lifecycle));
        }

        return $rows->sortByDesc('sort_timestamp')->values();
    }

    /** @return array{track: ?ProjectLifecycleTrack, project: ?Project, bidding: ?ProjectInformation, display: array{bidding_status: ?string, project_status: ?string, effective_stage: string, linked: bool, discrepancy: bool}, lot_label: ?string, detail_url: string, sort_timestamp: int} */
    private function lifecycleIndexRow(?ProjectLifecycleTrack $track, ?Project $project, ?ProjectInformation $bidding, ProjectLifecycleService $lifecycle): array
    {
        $lotLabel = $track?->legacyLot?->lot_name ?? $track?->biddingLot?->lot_no;
        if ($lotLabel === null && $bidding?->relationLoaded('lots') && $bidding->lots->isNotEmpty()) {
            $lotLabel = 'Lots '.$bidding->lots->pluck('lot_no')->join(', ');
        }
        $timestamp = $track?->updated_at?->timestamp
            ?? $bidding?->updated_at?->timestamp
            ?? (int) ($project?->project_id ?? 0);
        $financeReadOnly = request()->routeIs('finance.operations.lifecycle.*');
        $detailUrl = $financeReadOnly && $bidding !== null
            ? route('bidding.show', $bidding)
            : ($track !== null
                ? route($financeReadOnly ? 'finance.operations.lifecycle.show' : 'operations.lifecycle.show', $track)
                : ($bidding !== null
                    ? route($financeReadOnly ? 'bidding.show' : 'project.bidding.show', $bidding)
                    : route($financeReadOnly ? 'finance.projects.show' : 'projects.show', $project)));

        return [
            'track' => $track,
            'project' => $project,
            'bidding' => $bidding,
            'display' => $lifecycle->displayState($project, $bidding),
            'lot_label' => $lotLabel,
            'detail_url' => $detailUrl,
            'sort_timestamp' => $timestamp,
        ];
    }

    public function store(Request $request, ProjectLifecycleService $lifecycle): RedirectResponse
    {
        Gate::authorize('create', ProjectInformation::class);
        $company = $this->requireMmcCompany($request->user());
        $validated = $request->validate([
            'project_id' => ['nullable', 'integer', 'exists:projects,project_id'],
            'bidding_id' => ['nullable', 'integer', 'exists:project_information,id'],
            'legacy_lot_id' => ['nullable', 'integer', 'exists:lot,lot_id'],
            'bidding_lot_id' => ['nullable', 'integer', 'exists:lots,id'],
            'owner_user_id' => ['nullable', 'integer'],
            'next_action' => ['nullable', 'string', 'max:255'],
            'next_action_due_at' => ['nullable', 'date'],
        ]);

        if (empty($validated['project_id']) && empty($validated['bidding_id'])) {
            throw ValidationException::withMessages(['project_id' => 'Select an existing Project List record or Bidding record.']);
        }

        $project = isset($validated['project_id']) ? Project::query()->findOrFail($validated['project_id']) : null;
        $bidding = isset($validated['bidding_id']) ? ProjectInformation::query()->findOrFail($validated['bidding_id']) : null;
        $legacyLot = isset($validated['legacy_lot_id']) ? Lot::query()->findOrFail($validated['legacy_lot_id']) : null;
        $biddingLot = isset($validated['bidding_lot_id']) ? ProjectLot::query()->findOrFail($validated['bidding_lot_id']) : null;

        if (! $project && $bidding) {
            $project = $lifecycle->verifiedProjectForBidding($bidding);
        }

        if ($bidding) {
            Gate::authorize($project ? 'update' : 'view', $bidding);
        }
        $this->assertVerifiedSources($project, $bidding, $legacyLot, $biddingLot, $lifecycle);
        $this->assertCompanyMember($validated['owner_user_id'] ?? null, $company);
        $initialState = $lifecycle->initialState($project, $bidding);
        $scopeKey = $lifecycle->scopeKey($project, $bidding, $legacyLot?->lot_name ?? $biddingLot?->lot_no);

        try {
            $track = DB::transaction(function () use ($request, $company, $project, $bidding, $legacyLot, $biddingLot, $validated, $initialState, $scopeKey): ProjectLifecycleTrack {
                $existing = ProjectLifecycleTrack::query()->where('company_id', $company->company_id)->where('scope_key', $scopeKey)->first();
                if ($existing) {
                    throw ValidationException::withMessages(['project_id' => 'Lifecycle tracking already exists for this project and lot.']);
                }

                $track = ProjectLifecycleTrack::query()->create([
                    'company_id' => $company->company_id,
                    'project_id' => $project?->project_id,
                    'project_information_id' => $bidding?->getKey(),
                    'legacy_lot_id' => $legacyLot?->lot_id,
                    'bidding_lot_id' => $biddingLot?->getKey(),
                    'scope_key' => $scopeKey,
                    'current_stage' => $initialState['stage'],
                    'outcome' => $initialState['outcome'],
                    'owner_user_id' => $validated['owner_user_id'] ?? null,
                    'next_action' => $validated['next_action'] ?? null,
                    'next_action_due_at' => $validated['next_action_due_at'] ?? null,
                    'created_by' => $request->user()->user_id,
                ]);
                ProjectLifecycleEvent::query()->create([
                    'project_lifecycle_track_id' => $track->getKey(),
                    'actor_user_id' => $request->user()->user_id,
                    'event_type' => 'tracking_started',
                    'to_stage' => $initialState['stage'],
                    'outcome' => $initialState['outcome'],
                    'note' => 'Lifecycle tracking started from existing source records.',
                    'metadata' => ['scope_key' => $scopeKey],
                    'created_at' => now(),
                ]);

                return $track;
            });
        } catch (QueryException $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'unique')) {
                throw ValidationException::withMessages(['project_id' => 'Lifecycle tracking already exists for this project and lot.']);
            }
            throw $exception;
        }

        return redirect()->route('operations.lifecycle.show', $track)->with('success', 'Lifecycle tracking started for the existing record.');
    }

    /**
     * @param  array{bidding_status: ?string, project_status: ?string, effective_stage: string, linked: bool, discrepancy: bool}  $state
     * @return array{bidding_status: ?string, project_status: ?string, effective_stage: string, linked: bool, discrepancy: bool}
     */
    private function withOperationalStage(array $state, ?object $operational): array
    {
        if ($operational === null || $state['effective_stage'] === 'Completed' || $state['project_status'] === 'Cancelled') {
            return $state;
        }

        if ($operational->billing_drs_count > 0) {
            $state['effective_stage'] = 'Billing';
            $state['project_status'] = $operational->billed_drs_count >= $operational->billing_drs_count ? 'Billed' : 'For Billing';
        } elseif ($operational->total_deliveries_count > 0 && $state['effective_stage'] !== 'Billing') {
            $state['effective_stage'] = 'Delivery';
            $state['project_status'] = $operational->completed_deliveries_count >= $operational->total_deliveries_count ? 'Delivered' : 'PDI';
        }

        return $state;
    }

    public function show(Request $request, ProjectLifecycleTrack $track, ProjectLifecycleService $lifecycle, ProjectLifecycleSourceMatcher $matcher, ProjectDeliveryProgressService $deliveryProgress): View
    {
        Gate::authorize('viewAny', ProjectInformation::class);
        $company = $this->requireMmcCompany($request->user());
        abort_unless((int) $track->company_id === (int) $company->company_id, 404);

        $track->load(['project', 'bidding.documents.folder', 'legacyLot', 'biddingLot', 'owner', 'events.actor']);
        if (! $track->project && $track->bidding) {
            $verifiedProject = $lifecycle->verifiedProjectForBidding($track->bidding);
            if ($verifiedProject && ($verifiedProject->company_id === null || (int) $verifiedProject->company_id === (int) $company->company_id)) {
                $track->setRelation('project', $verifiedProject);
            }
        }
        if (! $track->project && $track->bidding) {
            $candidates = $matcher->candidates($track->bidding, $company);
            $candidate = $candidates->count() === 1 ? $candidates->first()['project'] : null;
            if ($candidate === null && trim((string) $track->bidding->project_name) !== '') {
                $nameMatches = Project::query()
                    ->whereRaw('LOWER(TRIM(project_name)) = ?', [mb_strtolower(trim((string) $track->bidding->project_name))]);
                if (Schema::hasColumn('projects', 'company_id')) {
                    $nameMatches->where('company_id', $company->company_id);
                }
                $nameMatches = $nameMatches->limit(2)->get();
                if ($nameMatches->count() === 1) {
                    $candidate = $nameMatches->first();
                }
            }

            if ($candidate !== null) {
                $candidateLink = $candidate->project_information_id;
                $linkedProjectId = Schema::hasColumn('projects', 'project_information_id')
                    ? Project::query()->where('project_information_id', $track->bidding->getKey())->value('project_id')
                    : null;
                $linkedElsewhere = $linkedProjectId !== null && (int) $linkedProjectId !== (int) $candidate->project_id;
                if (($candidateLink === null || (int) $candidateLink === (int) $track->bidding->getKey()) && ! $linkedElsewhere) {
                    $track->setRelation('project', $candidate);
                }
            }
        }
        if ($track->project && Schema::hasColumn('projects', 'company_id') && $track->project->company_id !== null
            && (int) $track->project->company_id !== (int) $company->company_id) {
            abort(404);
        }
        if ($track->bidding && Schema::hasColumn('project_information', 'company_id') && $track->bidding->company_id !== null
            && (int) $track->bidding->company_id !== (int) $company->company_id) {
            abort(404);
        }
        $documents = $track->bidding?->documents ?? collect();
        $pplLink = $this->verifiedPplLink($track);
        $displayState = $lifecycle->displayState($track->project, $track->bidding);
        $operational = $track->project
            ? $deliveryProgress->lifecycleCounts([(int) $track->project->project_id])->get($track->project->project_id)
            : null;
        $displayState = $this->withOperationalStage($displayState, $operational);
        $lifecycleStages = array_keys(config('project_lifecycle.stages'));
        $awardStageIndex = array_search('Awarded', $lifecycleStages, true);
        $currentStageIndex = array_search($displayState['effective_stage'], $lifecycleStages, true);
        $documentChecklist = collect();
        if ($track->bidding && $awardStageIndex !== false && $currentStageIndex !== false && $currentStageIndex >= $awardStageIndex) {
            $documentChecklist = collect([
                ['label' => 'Notice of Award (NOA)', 'pattern' => '/\\bnoa\\b|notice[\\s_-]*of[\\s_-]*award/i'],
                ['label' => 'Notice to Proceed (NTP)', 'pattern' => '/\\bntp\\b|notice[\\s_-]*to[\\s_-]*proceed/i'],
            ])->map(function (array $requirement) use ($documents): array {
                $document = $documents->first(function (BiddingDocument $document) use ($requirement): bool {
                    $searchableDocumentText = implode(' ', array_filter([
                        $document->display_name,
                        $document->original_name,
                        $document->description,
                        $document->folder?->name,
                    ]));

                    return preg_match($requirement['pattern'], $searchableDocumentText) === 1;
                });

                return $requirement + ['document' => $document];
            });
        }
        $currentStatus = $displayState['project_status'];
        $currentValue = $track->project?->contract_amount ?? $track->bidding?->contract_amount;
        $currentAbc = $track->project?->ABC ?? $track->bidding?->approved_budget_contract_abc;

        return view('operation.lifecycle.show', [
            'track' => $track,
            'documents' => $documents,
            'documentChecklist' => $documentChecklist,
            'stages' => array_keys(config('project_lifecycle.stages')),
            'pplLink' => $pplLink,
            'operationalStatus' => $currentStatus,
            'operational' => $operational,
            'currentStageIndex' => $currentStageIndex,
            'displayState' => $displayState,
            'contractAmount' => $currentValue,
            'abc' => $currentAbc,
            'readOnly' => request()->routeIs('finance.operations.lifecycle.*'),
        ]);
    }

    public function update(Request $request, ProjectLifecycleTrack $track, ProjectLifecycleService $lifecycle): RedirectResponse
    {
        Gate::authorize('create', ProjectInformation::class);
        $company = $this->requireMmcCompany($request->user());
        abort_unless((int) $track->company_id === (int) $company->company_id, 404);
        $validated = $request->validate([
            'stage' => ['nullable', Rule::in(array_keys(config('project_lifecycle.stages')))],
            'outcome' => ['nullable', Rule::in(config('project_lifecycle.outcomes'))],
            'note' => ['nullable', 'string', 'max:2000'],
            'owner_user_id' => ['nullable', 'integer'],
            'next_action' => ['nullable', 'string', 'max:255'],
            'next_action_due_at' => ['nullable', 'date'],
        ]);
        $this->assertCompanyMember($validated['owner_user_id'] ?? null, $company);

        if (array_key_exists('stage', $validated) || array_key_exists('outcome', $validated)) {
            $lifecycle->transition($track, $validated['stage'] ?? null, $validated['outcome'] ?? null, $validated['note'] ?? null, $request->user()->user_id);
        }
        if (array_key_exists('owner_user_id', $validated) || array_key_exists('next_action', $validated) || array_key_exists('next_action_due_at', $validated)) {
            DB::transaction(function () use ($track, $validated, $request, $lifecycle): void {
                $track->fill([
                    'owner_user_id' => $validated['owner_user_id'] ?? null,
                    'next_action' => $validated['next_action'] ?? null,
                    'next_action_due_at' => $validated['next_action_due_at'] ?? null,
                ])->save();
                $lifecycle->recordEvent($track, 'assignment_or_action_updated', $request->user()->user_id, 'Owner or next action updated.');
            });
        }

        return back()->with('success', 'Lifecycle tracking updated. The underlying operational status was not changed.');
    }

    public function verifyNoa(Request $request, ProjectLifecycleTrack $track, ProjectLifecycleService $lifecycle): RedirectResponse
    {
        Gate::authorize('verifyLifecycleEvidence', ProjectInformation::class);
        $company = $this->requireMmcCompany($request->user());
        abort_unless((int) $track->company_id === (int) $company->company_id, 404);
        $validated = $request->validate([
            'reference' => ['required', 'string', 'max:120'],
            'document_id' => ['required', 'integer', 'exists:bidding_documents,id'],
        ]);
        $this->assertEvidenceDocumentBelongsToBidding($track, (int) $validated['document_id']);

        $lifecycle->verifyNoticeOfAward($track, $validated['reference'], (int) $validated['document_id'], $request->user()->user_id);

        return back()->with('success', 'NOA verification recorded. Project status advances only when its award scope is complete.');
    }

    public function verifyNtp(Request $request, ProjectLifecycleTrack $track, ProjectLifecycleService $lifecycle): RedirectResponse
    {
        Gate::authorize('verifyLifecycleEvidence', ProjectInformation::class);
        $company = $this->requireMmcCompany($request->user());
        abort_unless((int) $track->company_id === (int) $company->company_id, 404);
        $validated = $request->validate([
            'reference' => ['required', 'string', 'max:120'],
            'notice_date' => ['required', 'date'],
            'effectivity_date' => ['required', 'date', 'after_or_equal:notice_date'],
            'document_id' => ['required', 'integer', 'exists:bidding_documents,id'],
        ]);
        $this->assertEvidenceDocumentBelongsToBidding($track, (int) $validated['document_id']);

        $lifecycle->verifyNoticeToProceed(
            $track,
            $validated['reference'],
            $validated['notice_date'],
            $validated['effectivity_date'],
            (int) $validated['document_id'],
            $request->user()->user_id,
        );

        return back()->with('success', 'NTP verification recorded. Implementation status and delivery planning are enabled.');
    }

    public function storeTask(Request $request, ProjectLifecycleTrack $track, ProjectLifecycleService $lifecycle): RedirectResponse
    {
        Gate::authorize('create', ProjectInformation::class);
        $company = $this->requireMmcCompany($request->user());
        abort_unless((int) $track->company_id === (int) $company->company_id, 404);
        $validated = $request->validate([
            'kind' => ['required', Rule::in(['required_document', 'milestone'])],
            'title' => ['required', 'string', 'max:255'],
            'due_at' => ['nullable', 'date'],
            'owner_user_id' => ['nullable', 'integer'],
        ]);
        $this->assertCompanyMember($validated['owner_user_id'] ?? null, $company);

        DB::transaction(function () use ($request, $track, $validated, $lifecycle): void {
            $task = $track->tasks()->create([
                ...$validated,
                'status' => 'open',
                'created_by' => $request->user()->user_id,
            ]);
            $lifecycle->recordEvent($track, 'task_created', $request->user()->user_id, 'Lifecycle task created.', [
                'task_id' => $task->getKey(), 'kind' => $task->kind, 'title' => $task->title,
            ]);
        });

        return back()->with('success', 'Task added to the lifecycle record.');
    }

    public function updateTask(Request $request, ProjectLifecycleTrack $track, ProjectLifecycleTask $task, ProjectLifecycleService $lifecycle): RedirectResponse
    {
        Gate::authorize('create', ProjectInformation::class);
        $company = $this->requireMmcCompany($request->user());
        abort_unless((int) $track->company_id === (int) $company->company_id && (int) $task->project_lifecycle_track_id === (int) $track->getKey(), 404);
        $validated = $request->validate(['status' => ['required', Rule::in(['open', 'complete', 'skipped'])]]);

        DB::transaction(function () use ($request, $task, $validated, $track, $lifecycle): void {
            $previousStatus = $task->status;
            $task->update(['status' => $validated['status']]);
            $lifecycle->recordEvent($track, 'task_status_changed', $request->user()->user_id, 'Task status changed.', [
                'task_id' => $task->getKey(), 'from_status' => $previousStatus, 'to_status' => $task->status,
            ]);
        });

        return back()->with('success', 'Lifecycle task updated.');
    }

    private function requireMmcCompany(User $user): Company
    {
        $company = $user->currentCompany();
        abort_unless($company && $company->code === 'MMC' && $user->belongsToCompany($company->company_id), 403);

        return $company;
    }

    private function assertCompanyMember(mixed $userId, Company $company): void
    {
        if ($userId !== null && ! User::query()->whereKey($userId)->whereHas('companies', fn ($companies) => $companies->where('companies.company_id', $company->company_id))->exists()) {
            throw ValidationException::withMessages(['owner_user_id' => 'The assigned person must belong to the active MMC company.']);
        }
    }

    private function assertEvidenceDocumentBelongsToBidding(ProjectLifecycleTrack $track, int $documentId): void
    {
        abort_unless($track->project_information_id !== null, 422, 'Link the lifecycle record to its Bidding Docs record before verifying official documents.');
        $document = BiddingDocument::query()->findOrFail($documentId);
        abort_unless((int) $document->project_information_id === (int) $track->project_information_id, 422, 'The supporting document must belong to the linked Bidding record.');
    }

    private function assertVerifiedSources(?Project $project, ?ProjectInformation $bidding, ?Lot $legacyLot, ?ProjectLot $biddingLot, ProjectLifecycleService $lifecycle): void
    {
        if (($legacyLot || $biddingLot) && ! $project && ! $bidding) {
            throw ValidationException::withMessages(['legacy_lot_id' => 'Select the existing project or bidding record that owns this lot.']);
        }
        if ($legacyLot && ! $project) {
            throw ValidationException::withMessages(['legacy_lot_id' => 'A legacy lot can only be tracked after its existing Project List parent is verified.']);
        }
        if ($project && $legacyLot && (int) $legacyLot->project_id !== (int) $project->project_id) {
            throw ValidationException::withMessages(['legacy_lot_id' => 'The selected legacy lot does not belong to this Project List record.']);
        }
        if ($bidding && $biddingLot && (int) $biddingLot->project_id !== (int) $bidding->getKey()) {
            throw ValidationException::withMessages(['bidding_lot_id' => 'The selected bidding lot does not belong to this Bidding record.']);
        }
        if ($project && $bidding) {
            if (Schema::hasColumn('projects', 'project_information_id')) {
                $linked = (int) $project->project_information_id === (int) $bidding->getKey();
            } else {
                $linked = ctype_digit((string) $bidding->project_id)
                    && (int) $bidding->project_id === (int) $project->project_id
                    && ProjectInformation::query()->where('project_id', $bidding->project_id)->count() === 1;
            }
            if (! $linked) {
                throw ValidationException::withMessages(['bidding_id' => 'The Project List and Bidding records do not have a verified relationship.']);
            }
        }
        if ($project && Schema::hasColumn('projects', 'company_id') && $project->company_id !== null
            && (int) $project->company_id !== (int) auth()->user()->currentCompany()?->company_id) {
            throw ValidationException::withMessages(['project_id' => 'The selected Project List record is owned by a different company.']);
        }
        if ($bidding && Schema::hasColumn('project_information', 'company_id') && $bidding->company_id !== null
            && (int) $bidding->company_id !== (int) auth()->user()->currentCompany()?->company_id) {
            throw ValidationException::withMessages(['bidding_id' => 'The selected Bidding record is owned by a different company.']);
        }
        if ($project && $biddingLot && ! $bidding) {
            throw ValidationException::withMessages(['bidding_lot_id' => 'Select the Bidding record that owns this lot.']);
        }
        if ($legacyLot && $biddingLot) {
            $legacyNumber = $lifecycle->normalizeLotNumber($legacyLot->lot_name);
            $biddingNumber = $lifecycle->normalizeLotNumber($biddingLot->lot_no);
            if ($legacyNumber === '' || $legacyNumber !== $biddingNumber || ! $project || ! $bidding) {
                throw ValidationException::withMessages(['bidding_lot_id' => 'The selected legacy and bidding lots do not have a verified shared project and lot number.']);
            }
        }
    }

    private function verifiedPplLink(ProjectLifecycleTrack $track): ?MmcPplSourceLink
    {
        if (! Schema::hasTable('mmc_ppl_source_links')) {
            return null;
        }
        foreach (['company_id', 'match_status', 'ppl_form_id', 'project_information_id', 'project_id', 'legacy_lot_id', 'bidding_lot_id'] as $column) {
            if (! Schema::hasColumn('mmc_ppl_source_links', $column)) {
                return null;
            }
        }
        $query = MmcPplSourceLink::query()->where('company_id', $track->company_id)->where('match_status', 'verified');
        if ($track->legacy_lot_id) {
            $query->where('legacy_lot_id', $track->legacy_lot_id);
        }
        if ($track->bidding_lot_id) {
            $query->where('bidding_lot_id', $track->bidding_lot_id);
        }
        if ($track->project_id) {
            $query->where('project_id', $track->project_id);
        }
        if ($track->project_information_id) {
            $query->where('project_information_id', $track->project_information_id);
        }

        $link = $query->with('pplForm')->first();
        if ($link?->pplForm && Schema::hasColumn('ppl_forms', 'company_id') && $link->pplForm->company_id !== null
            && (int) $link->pplForm->company_id !== (int) $track->company_id) {
            return null;
        }

        return $link;
    }

    /** @return array<string, int|float> */
    private function dashboardMetrics(Company $company): array
    {
        $activeBidStatuses = ['Draft', 'For Review', 'Published'];
        $tracks = ProjectLifecycleTrack::query()->where('company_id', $company->company_id);
        $deliveryTotal = Schema::hasTable('deliveries') ? Delivery::query()->count() : 0;
        $delivered = Schema::hasTable('deliveries') ? Delivery::query()->whereIn('status', ['delivered', 'accepted'])->count() : 0;
        $billingBase = Schema::hasTable('delivery_billing_records')
            ? DeliveryBillingRecord::query()->whereHas('delivery.project', fn ($query) => $this->scopeCompanyOwned($query, 'projects', $company))
            : null;
        $openTasks = ProjectLifecycleTask::query()->whereHas('track', fn ($query) => $query->where('company_id', $company->company_id))->where('status', 'open');

        return [
            'opportunities' => $this->scopeCompanyOwned(ProjectInformation::query(), 'project_information', $company)->count(),
            'active_bids' => $this->scopeCompanyOwned(ProjectInformation::query(), 'project_information', $company)->whereIn('status', $activeBidStatuses)->count(),
            'submitted' => $this->scopeCompanyOwned(ProjectInformation::query(), 'project_information', $company)->where('status', 'Published')->count(),
            'evaluation' => $this->scopeCompanyOwned(ProjectInformation::query(), 'project_information', $company)->where('status', 'For Review')->count()
                + $this->scopeCompanyOwned(Project::query(), 'projects', $company)->whereIn('status', ['Bid Evaluation', 'Post Qualification'])->count(),
            'awarded_projects' => $this->scopeCompanyOwned(Project::query(), 'projects', $company)->whereIn('status', ['Awarded', 'For NOA'])->count(),
            'awarded_lots' => ProjectLot::query()->whereHas('project', fn ($query) => $this->scopeCompanyOwned($query->whereIn('status', ['Awarded', 'Completed']), 'project_information', $company))->count(),
            'implementation' => $this->scopeCompanyOwned(Project::query(), 'projects', $company)->whereIn('status', ['Implementation', 'Ongoing'])->count(),
            'deliveries' => Schema::hasTable('deliveries') && Schema::hasColumn('deliveries', 'project_id') ? Delivery::query()->whereHas('project', fn ($query) => $this->scopeCompanyOwned($query, 'projects', $company))->count() : $deliveryTotal,
            'delivered' => Schema::hasTable('deliveries') && Schema::hasColumn('deliveries', 'project_id') && Schema::hasColumn('deliveries', 'status') ? Delivery::query()->whereHas('project', fn ($query) => $this->scopeCompanyOwned($query, 'projects', $company))->whereIn('status', ['delivered', 'accepted'])->count() : $delivered,
            'for_billing' => (int) ($billingBase?->whereIn('status', ['for_billing', 'pending_billing'])->count() ?? 0),
            'billed' => (int) ($billingBase?->where('status', 'billed')->count() ?? 0),
            'overdue' => (clone $tracks)->whereNull('outcome')->whereNotNull('next_action_due_at')->where('next_action_due_at', '<', now())->count()
                + (clone $openTasks)->whereNotNull('due_at')->where('due_at', '<', now())->count(),
            'upcoming' => (clone $tracks)->whereNull('outcome')->whereBetween('next_action_due_at', [now(), now()->addDays(7)])->count()
                + (clone $openTasks)->whereBetween('due_at', [now(), now()->addDays(7)])->count(),
            'project_abc' => (float) $this->scopeCompanyOwned(Project::query(), 'projects', $company)->sum('ABC'),
            'awarded_amount' => (float) $this->scopeCompanyOwned(Project::query(), 'projects', $company)->whereIn('status', ['Awarded', 'For NOA', 'For RTA', 'For Contract Signing', 'For NTP', 'Implementation', 'Ongoing', 'PDI', 'For Billing', 'For Collection', 'Collected', 'Delivered', 'Completed'])->sum('contract_amount'),
            'tracked_records' => (clone $tracks)->count(),
        ];
    }

    private function scopeCompanyOwned(Builder|Relation $query, string $table, Company $company): Builder|Relation
    {
        if (Schema::hasColumn($table, 'company_id')) {
            $query->where(fn ($owned) => $owned->where('company_id', $company->company_id)->orWhereNull('company_id'));
        }

        return $query;
    }
}
