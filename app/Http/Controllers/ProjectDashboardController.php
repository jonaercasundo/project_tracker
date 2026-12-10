<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ProfileProjectDashboard;
use App\Models\Project;
use App\Models\UserDashboard;
use App\Services\BillingDocumentStatusService;
use App\Services\ProjectDeliveryProgressService;
use App\Services\ProjectDrProgressReportService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class ProjectDashboardController extends Controller
{
    private const WIDGETS = [
        'operational_workflow' => ['label' => 'Operational workflow status', 'kind' => 'pipeline', 'route' => 'deliveries.monitoring'],
        'billing_document_status' => ['label' => 'Billing document status', 'kind' => 'billing_status', 'route' => 'projects.reports.analytics'],
        'inventory_monitoring' => ['label' => 'Inventory monitoring', 'kind' => 'summary', 'route' => 'inventory.balances'],
    ];

    public function reportsAnalytics(Request $request, BillingDocumentStatusService $billingDocumentStatus, ProjectDrProgressReportService $drProgressReport, ProjectDeliveryProgressService $deliveryProgress): View
    {
        $projects = Project::query()->orderBy('project_name')->get([
            'project_id', 'project_name', 'report_delivery_start_date', 'report_cutoff_date',
        ]);
        $validated = $request->validate([
            'project_id' => ['nullable', 'integer', 'exists:projects,project_id'],
            'cutoff_date' => ['nullable', 'date_format:Y-m-d'],
            'delivery_start_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $selectedProjectId = $validated['project_id'] ?? $projects->firstWhere('project_name', 'Billing Documentation')?->project_id ?? $projects->first()?->project_id;
        $selectedProject = $projects->firstWhere('project_id', $selectedProjectId);
        $cutoffDate = CarbonImmutable::parse(
            $validated['cutoff_date'] ?? $selectedProject?->report_cutoff_date ?? now()->toDateString(),
            config('app.timezone'),
        );
        $summary = $selectedProjectId !== null
            ? $billingDocumentStatus->summarize((int) $selectedProjectId)
            : ['total' => 0, 'processed' => 0, 'remaining' => 0, 'processed_today' => 0, 'source_error' => null];
        $billingLotSummaries = $selectedProjectId !== null
            ? $billingDocumentStatus->summarizeByLot((int) $selectedProjectId)
            : [];
        $deliveryStartDate = isset($validated['delivery_start_date'])
            ? CarbonImmutable::parse($validated['delivery_start_date'], config('app.timezone'))
            : ($selectedProject?->report_delivery_start_date
                ? CarbonImmutable::parse($selectedProject->report_delivery_start_date, config('app.timezone'))
                : null);

        return view('projects.reports-analytics', [
            'projects' => $projects,
            'selectedProject' => $selectedProject,
            'selectedProjectId' => $selectedProjectId,
            'summary' => $summary,
            'billingLotSummaries' => $billingLotSummaries,
            'logisticsDeliverySummaries' => $selectedProjectId !== null
                ? $this->logisticsDeliverySummaries(
                    (int) $selectedProjectId,
                    $deliveryProgress->deliveredSchoolIds(['project_id' => (int) $selectedProjectId]),
                )
                : [],
            'snapshotAt' => now(),
            'cutoffDate' => $cutoffDate,
            'mmcPlatformSync' => $this->mmcPlatformReportSync($request, (int) $selectedProjectId),
            'drProgressReport' => $selectedProjectId !== null
                ? $drProgressReport->summarize(
                    (int) $selectedProjectId,
                    $cutoffDate,
                    $deliveryStartDate,
                )
                : null,
        ]);
    }

    /** @param list<string> $deliveredSchoolIds @return list<array{name: string, scope: string, total: int, delivered: int, remaining: int, compliant: int, non_compliant: int, checking: int, percentage: float}> */
    private function logisticsDeliverySummaries(int $projectId, array $deliveredSchoolIds): array
    {
        if (! Schema::hasTable('logistics_integration_projects')
            || ! Schema::hasTable('logistics_integrations')
            || ! Schema::hasTable('logistics_integration_credentials')
            || ! Schema::hasTable('mmc_platform_masterlist_records')) {
            return [];
        }

        $partners = DB::table('logistics_integrations as partner')
            ->join('logistics_integration_projects as assignment', 'assignment.integration_id', '=', 'partner.id')
            ->where('assignment.project_id', $projectId)
            ->where('partner.status', 'active')
            ->where(function (Builder $query): void {
                $query->where('partner.authentication_method', 'manual')
                    ->orWhereExists(function (Builder $credentials): void {
                        $credentials->selectRaw('1')
                            ->from('logistics_integration_credentials as credential')
                            ->whereColumn('credential.integration_id', 'partner.id')
                            ->where('credential.status', 'active')
                            ->where(fn (Builder $expiry): Builder => $expiry->whereNull('credential.expires_at')->orWhere('credential.expires_at', '>', now()));
                    });
            })
            ->orderBy('partner.name')
            ->get(['partner.id', 'partner.integration_id', 'partner.name']);
        if ($partners->isEmpty()) {
            return [];
        }

        $schoolAssignments = Schema::hasTable('logistics_integration_schools')
            ? DB::table('logistics_integration_schools')
                ->where('project_id', $projectId)
                ->whereIn('integration_id', $partners->pluck('id'))
                ->get(['integration_id', 'school_id'])
                ->groupBy('integration_id')
            : collect();
        $regionAssignments = Schema::hasTable('logistics_integration_regions')
            ? DB::table('logistics_integration_regions')
                ->where('project_id', $projectId)
                ->whereIn('integration_id', $partners->pluck('id'))
                ->get(['integration_id', 'region'])
                ->groupBy('integration_id')
            : collect();
        $records = DB::table('mmc_platform_masterlist_records')
            ->where('tracker_project_id', $projectId)
            ->whereNotNull('school_id')
            ->where('school_id', '<>', '')
            ->whereRaw("TRIM(school_id) <> ''")
            ->get(['school_id', 'region', 'status']);
        $deliveredSchoolKeys = collect($deliveredSchoolIds)
            ->map(fn (string $schoolId): string => mb_strtolower(trim($schoolId)))
            ->filter()
            ->flip();
        $logisticsDeliveredSchools = Schema::hasTable('logistics_dr_tracking')
            ? DB::table('logistics_dr_tracking')
                ->where('project_id', $projectId)
                ->whereIn('integration_id', $partners->pluck('integration_id'))
                ->where('logistics_status', 'delivered')
                ->distinct()
                ->get(['integration_id', 'school_id'])
                ->groupBy('integration_id')
                ->map(fn (Collection $rows): Collection => $rows->pluck('school_id')
                    ->map(fn (string $schoolId): string => mb_strtolower(trim($schoolId)))
                    ->filter()
                    ->flip())
            : collect();

        return $partners->map(function (object $partner) use ($schoolAssignments, $regionAssignments, $records, $deliveredSchoolKeys, $logisticsDeliveredSchools): array {
            $assignedSchools = collect($schoolAssignments->get($partner->id, []))
                ->map(fn (object $assignment): string => mb_strtolower(trim((string) $assignment->school_id)))
                ->filter()
                ->flip();
            $assignedRegions = collect($regionAssignments->get($partner->id, []))
                ->map(fn (object $assignment): string => mb_strtolower(trim((string) $assignment->region)))
                ->filter()
                ->flip();
            $partnerRecords = $records->filter(function (object $record) use ($assignedSchools, $assignedRegions): bool {
                if ($assignedSchools->isNotEmpty()) {
                    return $assignedSchools->has(mb_strtolower(trim((string) $record->school_id)));
                }

                return $assignedRegions->isEmpty()
                    || $assignedRegions->has(mb_strtolower(trim((string) $record->region)));
            });
            $schools = $partnerRecords->groupBy(fn (object $record): string => mb_strtolower(trim((string) $record->school_id)));
            $total = $schools->count();
            $partnerDeliveredSchoolKeys = $logisticsDeliveredSchools->get($partner->integration_id, collect());
            $deliveredSchools = $schools->filter(fn (Collection $schoolRecords, string $schoolId): bool => $deliveredSchoolKeys->has($schoolId)
                || $partnerDeliveredSchoolKeys->has($schoolId));
            $complianceCounts = ['compliant' => 0, 'non_compliant' => 0, 'checking' => 0];
            foreach ($deliveredSchools as $schoolRecords) {
                $complianceCounts[$this->masterlistComplianceCategory($schoolRecords)]++;
            }
            $delivered = $deliveredSchools->count();
            $scope = $assignedSchools->isNotEmpty()
                ? 'Assigned schools'
                : ($assignedRegions->isNotEmpty()
                    ? $regionAssignments->get($partner->id)->pluck('region')->implode(', ')
                    : 'All project schools');

            return [
                'name' => (string) $partner->name,
                'scope' => $scope,
                'total' => $total,
                'delivered' => $delivered,
                'remaining' => max(0, $total - $delivered),
                'percentage' => $total > 0 ? round(($delivered / $total) * 100, 1) : 0.0,
                ...$complianceCounts,
            ];
        })->values()->all();
    }

    private function masterlistComplianceCategory(Collection $schoolRecords): string
    {
        $statuses = $schoolRecords
            ->map(fn (object $record): string => preg_replace('/[\s_-]+/u', '', mb_strtolower(trim((string) $record->status))) ?? '')
            ->filter();

        if ($statuses->contains(fn (string $status): bool => str_contains($status, 'noncompliant'))) {
            return 'non_compliant';
        }
        if ($statuses->contains(fn (string $status): bool => str_contains($status, 'compliant'))) {
            return 'compliant';
        }

        return 'checking';
    }

    public function updateReportDate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'project_id' => ['required', 'integer', 'exists:projects,project_id'],
            'date_field' => ['required', 'in:delivery_start_date,cutoff_date'],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $column = $validated['date_field'] === 'delivery_start_date'
            ? 'report_delivery_start_date'
            : 'report_cutoff_date';

        Project::query()
            ->where('project_id', $validated['project_id'])
            ->update([$column => $validated['date']]);

        return response()->json(['success' => true]);
    }

    public function reportsAnalyticsData(Request $request, BillingDocumentStatusService $billingDocumentStatus, ProjectDrProgressReportService $drProgressReport): JsonResponse
    {
        $validated = $request->validate([
            'project_id' => ['required', 'integer', 'exists:projects,project_id'],
            'cutoff_date' => ['nullable', 'date_format:Y-m-d'],
            'delivery_start_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $project = Project::query()->findOrFail($validated['project_id']);
        $cutoffDate = CarbonImmutable::parse(
            $validated['cutoff_date'] ?? $project->report_cutoff_date ?? now()->toDateString(),
            config('app.timezone'),
        );
        $deliveryStartDate = isset($validated['delivery_start_date'])
            ? CarbonImmutable::parse($validated['delivery_start_date'], config('app.timezone'))
            : ($project->report_delivery_start_date
                ? CarbonImmutable::parse($project->report_delivery_start_date, config('app.timezone'))
                : null);

        return response()->json([
            'summary' => $billingDocumentStatus->summarize((int) $validated['project_id']),
            'dr_progress' => $drProgressReport->summarize(
                (int) $validated['project_id'],
                $cutoffDate,
                $deliveryStartDate,
            ),
            'updated_at' => now()->format('M d, Y · g:i A'),
            'mmc_platform_sync' => $this->mmcPlatformReportSync($request, (int) $validated['project_id']),
        ])->header('Cache-Control', 'no-store, private');
    }

    /** @return array{program_name: ?string, record_count: int, entity_counts: array<string, int>, synced_at: ?string}|null */
    private function mmcPlatformReportSync(Request $request, int $projectId): ?array
    {
        if (! Schema::hasTable('mmc_platform_project_syncs')
            || ! Schema::hasColumn('mmc_platform_project_syncs', 'tracker_project_id')) {
            return null;
        }

        $snapshot = DB::table('mmc_platform_project_syncs')
            ->where('company_id', $request->user()->currentCompany()->getKey())
            ->where('tracker_project_id', $projectId)
            ->orderByDesc('synced_at')
            ->first(['program_name', 'record_count', 'entity_counts', 'synced_at']);

        return $snapshot === null ? null : [
            'program_name' => $snapshot->program_name,
            'record_count' => (int) $snapshot->record_count,
            'entity_counts' => json_decode($snapshot->entity_counts ?? '{}', true) ?? [],
            'synced_at' => $snapshot->synced_at,
        ];
    }

    public function index(
        Request $request,
        ProjectDeliveryProgressService $deliveryProgress,
        BillingDocumentStatusService $billingDocumentStatus,
        ProjectDrProgressReportService $drProgressReport,
    ): View {
        $profiler = ProfileProjectDashboard::current();
        $profiler?->start('dashboard_setup_and_totals');
        $filters = $request->validate([
            'dashboard_id' => ['nullable', 'integer'],
            'filters_applied' => ['nullable', 'in:1'],
            'search' => ['nullable', 'string', 'max:255'],
            'project' => ['nullable', 'integer', 'exists:projects,project_id'],
            'lot' => ['nullable', 'integer', 'exists:lot,lot_id'],
            'region' => ['nullable', 'string', 'max:120'],
            'division' => ['nullable', 'string', 'max:120'],
            'municipality' => ['nullable', 'string', 'max:120'],
            'assigned_logistics' => ['nullable', 'regex:/^(unassigned|[1-9][0-9]*)$/D'],
            'logistics_status' => ['nullable', Rule::in(['pending', 'logistics_received', 'delivered'])],
        ]);
        $userId = (int) $request->user()->getAuthIdentifier();
        $dashboards = UserDashboard::query()
            ->where('user_id', $userId)
            ->orderBy('sort_order')
            ->orderBy('dashboard_id')
            ->get();

        if ($dashboards->isEmpty()) {
            $dashboards = collect([UserDashboard::query()->create([
                'user_id' => $userId,
                'name' => 'Overview',
                'widgets' => [
                    'operational_workflow' => ['chart' => 'number'],
                ],
                'is_default' => true,
            ])]);
        }

        $dashboard = $dashboards->firstWhere('dashboard_id', $request->integer('dashboard_id')) ?? $dashboards->first();
        $selectedWidgets = array_intersect_key($dashboard->widgets ?? [], self::WIDGETS);
        $widgetValues = [];
        $filterCriteria = array_filter(
            array_intersect_key($filters, array_flip(['search', 'project', 'lot', 'region', 'division', 'municipality', 'assigned_logistics', 'logistics_status'])),
            fn ($value): bool => $value !== null && $value !== '',
        );
        $filtersApplied = isset($filters['filters_applied']) && $filterCriteria !== [];
        $deliveryScopedFilters = array_filter(
            array_intersect_key($filters, array_flip(['search', 'lot', 'region', 'division', 'municipality', 'assigned_logistics', 'logistics_status'])),
            fn ($value): bool => $value !== null && $value !== '',
        );
        $deliveryQuery = $this->dashboardDeliveriesQuery($filters);
        $projectQuery = Project::query();

        if (! empty($filters['project'])) {
            $projectQuery->where('project_id', $filters['project']);
        }
        if ($deliveryScopedFilters !== []) {
            $projectQuery->whereIn('project_id', (clone $deliveryQuery)->select('d.project_id')->distinct());
        }

        $totalProjects = $filtersApplied ? (clone $projectQuery)->count() : 0;
        $pendingProjects = $filtersApplied ? (clone $projectQuery)->where('status', 'Pending')->count() : 0;
        $deliveryCounts = $filtersApplied
            ? (clone $deliveryQuery)->selectRaw('COUNT(*) as total, COUNT(CASE WHEN d.status = ? THEN 1 END) as delivered', ['delivered'])->first()
            : null;

        $profiler?->loaded($dashboards->count() + (int) ($deliveryCounts !== null) + ($filtersApplied ? 2 : 0));
        $profiler?->finish('dashboard_setup_and_totals');

        if ($filtersApplied && isset($selectedWidgets['operational_workflow'])) {
            $profiler?->start('operational_workflow');
            $progressFilters = ['active_only' => false];
            foreach (['lot' => 'lot_id', 'region' => 'region', 'division' => 'division', 'municipality' => 'municipality'] as $filter => $progressFilter) {
                if (! empty($filters[$filter])) {
                    $progressFilters[$progressFilter] = $filters[$filter];
                }
            }
            if (! empty($filters['project']) || $deliveryScopedFilters !== []) {
                $progressFilters['project_ids'] = (clone $projectQuery)->select('project_id')->pluck('project_id')->map(fn ($projectId): int => (int) $projectId)->all();
                $profiler?->loaded(count($progressFilters['project_ids']));
            }
            $widgetValues['operational_workflow'] = [
                'project_name' => 'Filtered dashboard scope',
                ...$deliveryProgress->operationalWorkflow($progressFilters),
                'data_integrity_flags' => [],
            ];
            $profiler?->finish('operational_workflow');
        }
        if ($filtersApplied && isset($selectedWidgets['billing_document_status'])) {
            $profiler?->start('billing_document_widget');
            $billingProjectId = $filters['project']
                ?? DB::table('projects')->where('project_name', 'Billing Documentation')->value('project_id')
                ?? DB::table('projects')->orderBy('project_id')->value('project_id');
            $billingProject = $billingProjectId === null
                ? null
                : DB::table('projects')->where('project_id', $billingProjectId)->first([
                    'project_id', 'project_name', 'report_delivery_start_date', 'report_cutoff_date',
                ]);
            $billingSummary = $billingProjectId === null
                ? ['total' => 0, 'processed' => 0, 'remaining' => 0, 'processed_today' => 0, 'source_error' => null]
                : $billingDocumentStatus->summarize((int) $billingProjectId);
            $cutoffDate = CarbonImmutable::parse(
                $billingProject?->report_cutoff_date ?? now()->toDateString(),
                config('app.timezone'),
            );
            $deliveryStartDate = $billingProject?->report_delivery_start_date
                ? CarbonImmutable::parse($billingProject->report_delivery_start_date, config('app.timezone'))
                : null;
            $profiler?->start('dr_progress_report');
            $progress = $billingProjectId === null
                ? null
                : $drProgressReport->summarize((int) $billingProjectId, $cutoffDate, $deliveryStartDate);
            $profiler?->finish('dr_progress_report');
            $widgetValues['billing_document_status'] = [
                'summary' => $billingSummary,
                'progress' => $progress,
                'project_name' => $billingProject?->project_name,
            ];
            $widgetValues['billing_document_status_notice'] = $billingSummary['source_error'];
            $profiler?->finish('billing_document_widget');
        }
        if ($filtersApplied && isset($selectedWidgets['inventory_monitoring'])) {
            $profiler?->start('inventory_widget');
            $inventoryQuery = DB::table('inventory as inventory')
                ->join('item as items', 'items.item_id', '=', 'inventory.item_id');
            $historyQuery = DB::table('inventory_history as history')
                ->join('item as items', 'items.item_id', '=', 'history.item_id');
            if (! empty($filters['project'])) {
                $inventoryQuery->where('items.project_id', $filters['project']);
                $historyQuery->where('items.project_id', $filters['project']);
            }
            if (! empty($filters['search'])) {
                $inventoryQuery->where('items.item_name', 'like', '%'.$filters['search'].'%');
                $historyQuery->where('items.item_name', 'like', '%'.$filters['search'].'%');
            }
            $widgetValues['inventory_monitoring'] = [
                ['label' => 'Inventory records', 'value' => (clone $inventoryQuery)->count('inventory.inventory_id')],
                ['label' => 'Stock-in movements', 'value' => (clone $historyQuery)->where('history.change_type', 'stock_in')->count()],
                ['label' => 'Stock-out movements', 'value' => (clone $historyQuery)->where('history.change_type', 'stock_out')->count()],
            ];
            $profiler?->loaded(3);
            $profiler?->finish('inventory_widget');
        }

        $profiler?->start('filter_options');
        $projects = DB::table('projects')->orderBy('project_name')->get([
            'project_id', 'project_name', 'report_delivery_start_date', 'report_cutoff_date',
        ]);
        $lots = DB::table('lot')->when(! empty($filters['project']), fn (Builder $query) => $query->where('project_id', $filters['project']))
            ->orderBy('lot_name')->get(['lot_id', 'lot_name']);
        $regions = $this->dashboardLocationOptions($filters, ['project', 'lot'], 'region');
        $divisions = $this->dashboardLocationOptions($filters, ['project', 'lot', 'region'], 'division');
        $municipalities = $this->dashboardLocationOptions($filters, ['project', 'lot', 'region', 'division'], 'municipality');
        $assignedProviders = DB::table('logistics as provider')
            ->whereExists(fn (Builder $query) => $query->selectRaw('1')->from('logistics_location')
                ->whereColumn('logistics_location.logistics_id', 'provider.logistic_id'))
            ->orderBy('provider.logistic_name')
            ->get(['provider.logistic_id', 'provider.logistic_name']);

        $profiler?->loaded($projects->count() + $lots->count() + $regions->count() + $divisions->count() + $municipalities->count() + $assignedProviders->count());
        $profiler?->finish('filter_options');
        $profiler?->start('blade_rendering');

        return view('projects.dashboard', [
            'totalProjects' => $totalProjects,
            'pendingProjects' => $pendingProjects,
            'deliveredProjects' => (int) ($deliveryCounts->delivered ?? 0),
            'dashboards' => $dashboards,
            'dashboard' => $dashboard,
            'dashboardWidgets' => $selectedWidgets,
            'dashboardFiltersApplied' => $filtersApplied,
            'widgetCatalog' => self::WIDGETS,
            'widgetValues' => $widgetValues,
            'filters' => $filters,
            'projects' => $projects,
            'lots' => $lots,
            'regions' => $regions,
            'divisions' => $divisions,
            'municipalities' => $municipalities,
            'assignedProviders' => $assignedProviders,
            'filteredDeliveryCount' => $deliveryCounts === null ? null : (int) $deliveryCounts->total,
        ]);
    }

    /** @param array<string, mixed> $filters */
    private function dashboardDeliveriesQuery(array $filters): Builder
    {
        $query = DB::table('deliveries as d')
            ->join('lot as l', 'l.lot_id', '=', 'd.lot_id')
            ->join('projects as p', 'p.project_id', '=', 'd.project_id')
            ->join('school as s', 's.school_id', '=', 'd.school_id')
            ->leftJoin('logistics_location as ll', 'll.logistics_location_id', '=', 'd.logistics_location_id')
            ->leftJoin('logistics as provider', 'provider.logistic_id', '=', 'll.logistics_id');

        if (! empty($filters['search'])) {
            $term = '%'.$filters['search'].'%';
            $query->where(fn (Builder $searchQuery) => $searchQuery
                ->where('d.dr_no', 'like', $term)
                ->orWhere('p.project_name', 'like', $term)
                ->orWhere('s.school_name', 'like', $term)
                ->orWhere('l.lot_name', 'like', $term));
        }
        if (! empty($filters['project'])) {
            $query->where('d.project_id', $filters['project']);
        }
        if (! empty($filters['lot'])) {
            $query->where('d.lot_id', $filters['lot']);
        }
        if (! empty($filters['region'])) {
            $query->where('s.region', $filters['region']);
        }
        if (! empty($filters['division'])) {
            $query->where('s.division', $filters['division']);
        }
        if (! empty($filters['municipality'])) {
            $query->where('s.municipality', $filters['municipality']);
        }
        if (($filters['assigned_logistics'] ?? null) === 'unassigned') {
            $query->whereNull('provider.logistic_id');
        } elseif (! empty($filters['assigned_logistics'])) {
            $query->where('provider.logistic_id', (int) $filters['assigned_logistics']);
        }

        $logisticsStatus = $filters['logistics_status'] ?? null;
        if ($logisticsStatus !== null) {
            if (! Schema::hasTable('logistics_dr_tracking')) {
                if ($logisticsStatus !== 'pending') {
                    $query->whereRaw('1 = 0');
                }
            } else {
                $trackingMatch = function (Builder $trackingQuery): void {
                    $trackingQuery->selectRaw('1')
                        ->from('logistics_dr_tracking as tracking')
                        ->whereColumn('tracking.project_id', 'd.project_id');

                    if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                        $trackingQuery->whereRaw('tracking.school_scope_hash = SHA2(CAST(d.school_id AS BINARY), 256)')
                            ->whereRaw('tracking.dr_reference_hash = SHA2(CAST(d.dr_no AS BINARY), 256)')
                            ->whereRaw('BINARY tracking.school_id = BINARY d.school_id')
                            ->whereRaw('BINARY tracking.dr_reference = BINARY d.dr_no');
                    } else {
                        $trackingQuery->whereRaw('tracking.school_id = d.school_id COLLATE BINARY')
                            ->whereRaw('tracking.dr_reference = d.dr_no COLLATE BINARY');
                    }
                };

                if ($logisticsStatus === 'pending') {
                    $query->whereNotExists($trackingMatch);
                } else {
                    $query->whereExists(function (Builder $trackingQuery) use ($trackingMatch, $logisticsStatus): void {
                        $trackingMatch($trackingQuery);
                        $trackingQuery->where('tracking.logistics_status', $logisticsStatus);
                    });
                }
            }
        }

        return $query;
    }

    /** @param array<string, mixed> $filters
     * @param  list<string>  $parentFilters
     */
    private function dashboardLocationOptions(array $filters, array $parentFilters, string $column): Collection
    {
        $query = DB::table('deliveries as d')
            ->join('school as s', 's.school_id', '=', 'd.school_id')
            ->whereNotNull('s.'.$column);

        foreach ($parentFilters as $filter) {
            if (! empty($filters[$filter])) {
                $query->where($filter === 'project' ? 'd.project_id' : ($filter === 'lot' ? 'd.lot_id' : 's.'.$filter), $filters[$filter]);
            }
        }

        return $query->select('s.'.$column.' as value')->distinct()->orderBy('s.'.$column)->pluck('value');
    }

    public function storeDashboard(Request $request): RedirectResponse
    {
        $userId = (int) $request->user()->getAuthIdentifier();
        $validated = $this->validateDashboardLayout($request, $userId);
        $dashboard = UserDashboard::query()->create([
            'user_id' => $userId,
            'name' => $validated['name'],
            'widgets' => $this->formatDashboardWidgets($validated),
            'sort_order' => (int) UserDashboard::query()->where('user_id', $userId)->max('sort_order') + 1,
        ]);

        return redirect()->route('projects.dashboard', array_merge($request->query(), ['dashboard_id' => $dashboard->dashboard_id]));
    }

    public function updateDashboard(Request $request, int $dashboard): RedirectResponse
    {
        $userId = (int) $request->user()->getAuthIdentifier();
        $dashboardLayout = UserDashboard::query()
            ->where('user_id', $userId)
            ->where('dashboard_id', $dashboard)
            ->firstOrFail();
        $validated = $this->validateDashboardLayout($request, $userId, $dashboardLayout->dashboard_id);
        $dashboardLayout->update([
            'name' => $validated['name'],
            'widgets' => $this->formatDashboardWidgets($validated),
        ]);

        return redirect()->route('projects.dashboard', array_merge($request->query(), ['dashboard_id' => $dashboardLayout->dashboard_id]));
    }

    /** @return array{name: string, widgets: list<string>, charts?: array<string, string>} */
    private function validateDashboardLayout(Request $request, int $userId, ?int $dashboardId = null): array
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);

        return $request->validate([
            'name' => [
                'required',
                'string',
                'max:80',
                Rule::unique('user_dashboards', 'name')->where('user_id', $userId)->ignore($dashboardId, 'dashboard_id'),
            ],
            'widgets' => ['required', 'array', 'min:1', 'max:3'],
            'widgets.*' => ['required', 'string', Rule::in(array_keys(self::WIDGETS))],
            'charts' => ['nullable', 'array'],
            'charts.*' => ['nullable', Rule::in(['doughnut', 'bar', 'column'])],
        ]);
    }

    /** @param array{name: string, widgets: list<string>, charts?: array<string, string>} $validated
     * @return array<string, array{chart: string}>
     */
    private function formatDashboardWidgets(array $validated): array
    {
        $widgets = [];

        foreach (array_unique($validated['widgets']) as $widgetKey) {
            $kind = self::WIDGETS[$widgetKey]['kind'];
            $widgets[$widgetKey] = [
                'chart' => $kind === 'chart' ? ($validated['charts'][$widgetKey] ?? 'bar') : 'number',
            ];
        }

        return $widgets;
    }

    public function destroyDashboard(Request $request, int $dashboard): RedirectResponse
    {
        $dashboardLayout = UserDashboard::query()
            ->where('user_id', $request->user()->getAuthIdentifier())
            ->where('dashboard_id', $dashboard)
            ->where('is_default', false)
            ->firstOrFail();
        $dashboardLayout->delete();

        $nextDashboard = UserDashboard::query()
            ->where('user_id', $request->user()->getAuthIdentifier())
            ->orderBy('sort_order')
            ->orderBy('dashboard_id')
            ->first();

        return redirect()->route('projects.dashboard', array_merge($request->query(), $nextDashboard ? ['dashboard_id' => $nextDashboard->dashboard_id] : []));
    }
}
