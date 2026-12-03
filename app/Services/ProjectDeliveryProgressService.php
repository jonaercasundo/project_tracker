<?php

namespace App\Services;

use App\Http\Middleware\ProfileProjectDashboard;
use App\Models\DeliveryBillingRecord;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ProjectDeliveryProgressService
{
    /** Completed is labelled Awarded in the project editor, so it remains active. */
    private const INACTIVE_PROJECT_STATUSES = ['Delivered', 'For Billing', 'For Collection', 'Collected', 'Cancelled', 'Dropped'];

    private const PACKAGE_STATUSES = ['pending', 'released', 'delivered', 'accepted', 'warehouse'];

    private const DELIVERY_STATUSES = ['pending', 'released', 'delivered', 'accepted', 'warehouse', 'mixed', 'cancelled', 'for approval'];

    /** @param array<string, mixed> $filters */
    private function projects(array $filters): Builder
    {
        $query = DB::table('projects as p');
        if ((bool) ($filters['active_only'] ?? true)) {
            $inactiveStatuses = array_map('strtolower', self::INACTIVE_PROJECT_STATUSES);
            $placeholders = implode(', ', array_fill(0, count($inactiveStatuses), '?'));
            $query->whereRaw("LOWER(TRIM(COALESCE(p.status, ''))) NOT IN ({$placeholders})", $inactiveStatuses);
        }
        if (isset($filters['project_id'])) {
            $query->where('p.project_id', $filters['project_id']);
        }
        if (isset($filters['project_ids'])) {
            $query->whereIn('p.project_id', $filters['project_ids']);
        }
        if (isset($filters['status'])) {
            $query->where('p.status', $filters['status']);
        }
        if (isset($filters['search'])) {
            $query->where(function (Builder $query) use ($filters): void {
                $query->where('p.project_name', 'like', '%'.$filters['search'].'%')
                    ->orWhere('p.ref_no', 'like', '%'.$filters['search'].'%');
            });
        }

        return $query;
    }

    /** @param array<string, mixed> $filters */
    private function deliveries(array $filters): Builder
    {
        $query = DB::table('deliveries as d')
            ->joinSub($this->projects($filters)->select('p.project_id'), 'selected_projects', 'selected_projects.project_id', '=', 'd.project_id');
        if (! (bool) ($filters['compact'] ?? false) || array_intersect(array_keys($filters), ['region', 'division', 'municipality'])) {
            $query->leftJoin('school as s', 's.school_id', '=', 'd.school_id');
        }
        if (isset($filters['year'])) {
            $query->where('d.delivery_date', '>=', $filters['year'].'-01-01')
                ->where('d.delivery_date', '<', ((int) $filters['year'] + 1).'-01-01');
        }
        if (isset($filters['date_from'])) {
            $query->whereDate('d.delivery_date', '>=', $filters['date_from']);
        }
        if (isset($filters['date_to'])) {
            $query->whereDate('d.delivery_date', '<=', $filters['date_to']);
        }
        foreach (['region', 'division', 'municipality'] as $column) {
            if (isset($filters[$column])) {
                $query->where('s.'.$column, $filters[$column]);
            }
        }
        if (isset($filters['lot_id'])) {
            $query->where('d.lot_id', $filters['lot_id']);
        }

        return $query;
    }

    /**
     * Select expected allocations, including absent/null status as pending. Each
     * delivery takes exactly one path: keystage when present, otherwise lot.
     *
     * @param  array<string, mixed>  $filters
     */
    private function allocations(array $filters, string $key, bool $includeStatus = true): Builder
    {
        $query = $this->deliveries($filters)
            ->join('package as pk', 'pk.'.$key, '=', 'd.'.$key)
            ->select(['d.project_id', 'd.delivery_id', 'd.package_qty', 'pk.package_id'])
            ->selectRaw($this->receiptExpression('d').' as dr_no');
        if ($includeStatus) {
            $latestStatuses = DB::table('package_status as history')
                ->joinSub($this->deliveries($filters)->select('d.delivery_id'), 'status_deliveries', 'status_deliveries.delivery_id', '=', 'history.delivery_id')
                ->select(['history.delivery_id', 'history.package_id'])
                ->selectRaw('MAX(history.package_status_id) as package_status_id')
                ->groupBy('history.delivery_id', 'history.package_id');
            $query->leftJoinSub($latestStatuses, 'latest_status', function (JoinClause $join): void {
                $join->on('latest_status.delivery_id', '=', 'd.delivery_id')->on('latest_status.package_id', '=', 'pk.package_id');
            })->leftJoin('package_status as ps', 'ps.package_status_id', '=', 'latest_status.package_status_id')
                ->selectRaw("COALESCE(ps.status, 'pending') as package_status");
        }
        if ($key === 'keystage_id') {
            $query->whereNotNull('d.keystage_id');
        } else {
            $query->whereNull('d.keystage_id');
        }

        return $query;
    }

    private function receiptExpression(string $alias): string
    {
        return $this->usesMysql() ? $alias.'.dr_no COLLATE utf8mb4_bin' : $alias.'.dr_no';
    }

    private function usesMysql(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }

    /** Group only materialized receipt columns, whose collation was set before aggregation. */
    private function groupReceipts(Builder $query, string $alias): Builder
    {
        $query->groupBy($alias.'.project_id', $alias.'.dr_no');
        if ($this->usesMysql()) {
            $query->groupByRaw('OCTET_LENGTH('.$alias.'.dr_no)');
        }

        return $query;
    }

    /** @param array<string, mixed> $filters */
    private function packageAllocations(array $filters, bool $includeStatus = true): Builder
    {
        return $this->allocations($filters, 'keystage_id', $includeStatus)->unionAll($this->allocations($filters, 'lot_id', $includeStatus));
    }

    private function countPackages(Builder $query, string $alias): Builder
    {
        $query->selectRaw('COUNT(*) as total_packages_count');
        foreach (self::PACKAGE_STATUSES as $status) {
            $query->selectRaw("COUNT(CASE WHEN {$alias}.package_status = ? THEN 1 END) as {$status}_packages_count", [$status]);
        }

        return $query;
    }

    /** @param array<string, mixed> $filters */
    private function receiptRows(array $filters): Builder
    {
        $deliveries = $this->deliveries($filters)
            ->leftJoin('logistics_location as ll', 'll.logistics_location_id', '=', 'd.logistics_location_id')
            ->select(['d.project_id', 'd.delivery_id', 'd.status', 'd.delivered_date', 'd.accepted_date', 'd.created_at'])
            ->addSelect('ll.logistics_id')
            ->selectRaw($this->receiptExpression('d').' as dr_no');
        if ((bool) ($filters['compact'] ?? false)) {
            foreach (['keystage_id', 'lot_id'] as $key) {
                $counts = DB::table('package')->select($key)->selectRaw('COUNT(*) as packages_count')->groupBy($key);
                $deliveries->leftJoinSub($counts, $key.'_counts', $key.'_counts.'.$key, '=', 'd.'.$key);
            }
            $deliveries->selectRaw('CASE WHEN d.keystage_id IS NOT NULL THEN COALESCE(keystage_id_counts.packages_count, 0) ELSE COALESCE(lot_id_counts.packages_count, 0) END as expected_packages_count');
        }
        $rows = DB::query()->fromSub($deliveries, 'dr')->select('dr.project_id', 'dr.dr_no')
            ->selectRaw('COUNT(*) as delivery_rows_count, MAX(dr.delivered_date) as last_delivery_date, MAX(dr.accepted_date) as last_accepted_date, MAX(dr.created_at) as last_dr_date')
            ->selectRaw('CASE WHEN COUNT(DISTINCT dr.logistics_id) = 1 AND COUNT(dr.logistics_id) = COUNT(*) THEN MIN(dr.logistics_id) ELSE NULL END as logistics_id')
            ->selectRaw('CASE WHEN COUNT(DISTINCT dr.logistics_id) > 1 THEN 1 ELSE 0 END as conflicting_logistics')
            ->selectRaw("SUM(CASE WHEN LOWER(TRIM(dr.status)) IN ('cancelled', 'canceled', 'void', 'voided', 'deleted', 'rejected') THEN 1 ELSE 0 END) as invalid_rows_count");
        if ((bool) ($filters['compact'] ?? false)) {
            $rows->selectRaw('SUM(CASE WHEN dr.dr_no IS NULL THEN 0 ELSE dr.expected_packages_count END) as expected_packages_count');
        }
        foreach (self::DELIVERY_STATUSES as $status) {
            $column = str_replace(' ', '_', $status);
            $rows->selectRaw("COUNT(CASE WHEN dr.status = ? THEN 1 END) as {$column}_rows_count", [$status]);
        }

        return $this->groupReceipts($rows, 'dr');
    }

    private function matchReceipt(JoinClause $join, string $leftAlias, string $rightAlias): void
    {
        $join->on($leftAlias.'.project_id', '=', $rightAlias.'.project_id')
            ->on($leftAlias.'.dr_no', '=', $rightAlias.'.dr_no');
        if ($this->usesMysql()) {
            $join->whereRaw('OCTET_LENGTH('.$leftAlias.'.dr_no) = OCTET_LENGTH('.$rightAlias.'.dr_no)');
        }
    }

    /** @param array<string, mixed> $filters */
    private function receipts(array $filters): Builder
    {
        $compact = (bool) ($filters['compact'] ?? false);
        if ($compact) {
            $packages = $this->compactPackageStatuses($filters);
        } else {
            $packages = DB::query()->fromSub($this->packageAllocations($filters), 'a')->select('a.project_id', 'a.dr_no');
            $this->countPackages($packages, 'a');
            $this->groupReceipts($packages, 'a');
        }
        $totals = DB::query()->fromSub($this->receiptRows($filters), 'dr')
            ->leftJoinSub($packages, 'pk', function (JoinClause $join): void {
                $this->matchReceipt($join, 'pk', 'dr');
            })->select('dr.*')->selectRaw(($compact ? 'dr.expected_packages_count' : 'COALESCE(pk.total_packages_count, 0)').' as total_packages_count');
        foreach (self::PACKAGE_STATUSES as $status) {
            $expression = $compact && $status === 'pending'
                ? 'dr.expected_packages_count - COALESCE(pk.total_packages_count, 0)'
                : "COALESCE(pk.{$status}_packages_count, 0)";
            $totals->selectRaw($expression." as {$status}_packages_count");
        }

        $statusExpression = 'CASE WHEN r.total_packages_count > 0 THEN CASE';
        foreach (self::PACKAGE_STATUSES as $status) {
            $statusExpression .= " WHEN r.{$status}_packages_count = r.total_packages_count THEN '{$status}'";
        }
        $statusExpression .= " ELSE 'mixed' END ELSE CASE";
        foreach (self::DELIVERY_STATUSES as $status) {
            $column = str_replace(' ', '_', $status);
            $statusExpression .= " WHEN r.{$column}_rows_count = r.delivery_rows_count THEN '{$status}'";
        }
        $statusExpression .= " ELSE 'mixed' END END";
        $receipts = DB::query()->fromSub($totals, 'r')->select('r.*')->selectRaw($statusExpression.' as delivery_status');
        $query = DB::query()->fromSub($receipts, 'receipt')->select('receipt.*')
            ->whereNotNull('receipt.dr_no')->whereRaw("TRIM(receipt.dr_no) <> ''")
            ->where('receipt.invalid_rows_count', 0)
            ->selectRaw('CASE WHEN receipt.delivery_rows_count > 0 AND receipt.delivered_rows_count + receipt.accepted_rows_count = receipt.delivery_rows_count THEN 1 WHEN receipt.total_packages_count > 0 AND receipt.delivered_packages_count + receipt.accepted_packages_count = receipt.total_packages_count THEN 1 ELSE 0 END as is_completed');
        if (isset($filters['delivery_status'])) {
            $query->where('receipt.delivery_status', $filters['delivery_status']);
        }

        return $query;
    }

    /**
     * Count only current non-pending status candidates. Missing, null and current
     * pending statuses are supplied by the expected package definition counts.
     *
     * @param  array<string, mixed>  $filters
     */
    private function compactPackageStatuses(array $filters): Builder
    {
        $counts = DB::query()->fromSub($this->currentPackageStatuses($filters)->where('ps.status', '!=', 'pending'), 'a')
            ->select('a.project_id', 'a.dr_no');
        $this->countPackages($counts, 'a');

        return $this->groupReceipts($counts, 'a');
    }

    /** @param array<string, mixed> $filters */
    private function currentPackageStatuses(array $filters): Builder
    {
        $latest = DB::table('package_status as history')->selectRaw('MAX(history.package_status_id)')
            ->whereColumn('history.delivery_id', 'ps.delivery_id')->whereColumn('history.package_id', 'ps.package_id');

        return $this->deliveries($filters)
            ->join('package_status as ps', 'ps.delivery_id', '=', 'd.delivery_id')
            ->join('package as pk', 'pk.package_id', '=', 'ps.package_id')
            ->where('ps.package_status_id', '=', $latest)
            ->where(function (Builder $query): void {
                $query->where(function (Builder $keystage): void {
                    $keystage->whereNotNull('d.keystage_id')->whereColumn('pk.keystage_id', 'd.keystage_id');
                })->orWhere(function (Builder $lot): void {
                    $lot->whereNull('d.keystage_id')->whereColumn('pk.lot_id', 'd.lot_id');
                });
            })->select(['d.project_id', 'ps.package_id', 'ps.status as package_status'])
            ->selectRaw($this->receiptExpression('d').' as dr_no');
    }

    /** @param array<string, mixed> $filters */
    private function deliveryStats(array $filters): Builder
    {
        $receipts = $this->receipts($filters);
        $deliveryCounts = DB::query()->fromSub($receipts, 'receipt')->select('receipt.project_id')
            ->selectRaw('COUNT(*) as total_deliveries_count, SUM(receipt.delivery_rows_count) as delivery_rows_count, MAX(receipt.last_delivery_date) as last_delivery_date, MAX(receipt.last_accepted_date) as last_accepted_date, MAX(receipt.last_dr_date) as last_dr_date')
            ->selectRaw('SUM(receipt.is_completed) as completed_deliveries_count')
            ->groupBy('receipt.project_id');
        foreach (self::DELIVERY_STATUSES as $status) {
            $column = str_replace(' ', '_', $status);
            $deliveryCounts->selectRaw("COUNT(CASE WHEN receipt.delivery_status = ? THEN 1 END) as {$column}_deliveries_count", [$status]);
        }
        $deliveryCounts->selectRaw('SUM(receipt.total_packages_count) as total_packages_count');
        foreach (self::PACKAGE_STATUSES as $status) {
            $deliveryCounts->selectRaw("SUM(receipt.{$status}_packages_count) as {$status}_packages_count");
        }

        return $deliveryCounts;
    }

    /** @param array<string, mixed> $filters */
    private function logisticsStats(array $filters): Builder
    {
        $query = DB::query()->fromSub($this->receipts($filters), 'receipt')
            ->select('receipt.project_id', 'receipt.logistics_id')
            ->selectRaw('COUNT(*) as total_drs, SUM(receipt.is_completed) as delivered_drs, SUM(receipt.conflicting_logistics) as conflicting_drs')
            ->selectRaw('MAX(CASE WHEN receipt.is_completed = 1 THEN receipt.last_delivery_date END) as last_delivery_at')
            ->groupBy('receipt.project_id', 'receipt.logistics_id');
        foreach (self::DELIVERY_STATUSES as $status) {
            $column = str_replace(' ', '_', $status);
            $query->selectRaw("COUNT(CASE WHEN receipt.delivery_status = ? THEN 1 END) as {$column}_status_drs", [$status]);
        }

        return $query;
    }

    /** @param Collection<int, object> $rows @return array<string, mixed> */
    private function logisticsPerformance(Collection $rows): array
    {
        $partners = $rows->whereNotNull('logistics_id')->map(function (object $row): array {
            return [
                'logistics_id' => (int) $row->logistics_id,
                'name' => 'Logistics #'.$row->logistics_id,
                'total_assigned_drs' => (int) $row->total_drs,
                'delivered_drs' => (int) $row->delivered_drs,
                'pending_drs' => (int) $row->pending_status_drs,
                'released_drs' => (int) $row->released_status_drs,
                'delivery_percentage' => $this->percentage((int) $row->delivered_drs, (int) $row->total_drs),
                'last_delivery_at' => $row->last_delivery_at,
            ];
        })->sort(function (array $left, array $right): int {
            return ($right['delivery_percentage'] <=> $left['delivery_percentage'])
                ?: ($right['delivered_drs'] <=> $left['delivered_drs'])
                ?: ($left['logistics_id'] <=> $right['logistics_id']);
        })->values();

        return [
            'partners' => $partners->all(),
            'completion_leader' => $partners->first(),
            'assigned_drs' => (int) $partners->sum('total_assigned_drs'),
            'delivered_assigned_drs' => (int) $partners->sum('delivered_drs'),
            'unassigned_drs' => (int) $rows->whereNull('logistics_id')->sum('total_drs'),
            'delivered_unassigned_drs' => (int) $rows->whereNull('logistics_id')->sum('delivered_drs'),
            'conflicting_drs' => (int) $rows->sum('conflicting_drs'),
        ];
    }

    /** @param array<string, mixed> $filters */
    private function billingStats(array $filters): Builder
    {
        $receiptRows = $this->receiptRows($filters);
        if ((bool) ($filters['compact'] ?? false) && ! isset($filters['delivery_status'])) {
            $rows = $this->deliveries($filters)->select('d.project_id')->selectRaw($this->receiptExpression('d').' as dr_no');
            $receiptRows = $this->groupReceipts(DB::query()->fromSub($rows, 'dr')->select('dr.project_id', 'dr.dr_no'), 'dr');
        }
        $receipts = isset($filters['delivery_status'])
            ? $this->receipts($filters)->select('receipt.project_id', 'receipt.dr_no')
            : DB::query()->fromSub($receiptRows, 'dr')->select('dr.project_id', 'dr.dr_no');

        $billingReceipts = DB::query()->fromSub(clone $receipts, 'receipt')
            ->join('billing_grouped as bg', function (JoinClause $join): void {
                $join->on('bg.dr_no', '=', 'receipt.dr_no');
                if ($this->usesMysql()) {
                    $join->whereRaw('OCTET_LENGTH(bg.dr_no) = OCTET_LENGTH(receipt.dr_no)');
                }
            })
            ->join('grouping as g', 'g.group_id', '=', 'bg.group_id')
            ->select('receipt.project_id', 'receipt.dr_no')
            ->selectRaw('MAX(bg.created_at) as last_billing_date')
            ->selectRaw("MAX(CASE WHEN g.status = 'for billing' THEN 1 ELSE 0 END) as has_for_billing_group")
            ->selectRaw("MAX(CASE WHEN g.status = 'billed' THEN 1 ELSE 0 END) as has_billed_group")
            ->selectRaw("MAX(CASE WHEN g.status = 'paid' THEN 1 ELSE 0 END) as has_paid_group");
        $this->groupReceipts($billingReceipts, 'receipt');

        return DB::query()->fromSub($billingReceipts, 'billing_receipt')
            ->select('billing_receipt.project_id')
            ->selectRaw('COUNT(*) as billing_groups_count')
            ->selectRaw('SUM(billing_receipt.has_for_billing_group) as for_billing_groups_count')
            ->selectRaw('SUM(billing_receipt.has_billed_group) as billed_groups_count')
            ->selectRaw('SUM(billing_receipt.has_paid_group) as paid_groups_count')
            ->selectRaw('SUM(billing_receipt.has_billed_group) as billed_drs_count')
            ->selectRaw('MAX(billing_receipt.last_billing_date) as last_billing_date')
            ->groupBy('billing_receipt.project_id');
    }

    /** @param array<string, mixed> $filters */
    private function deliveryBillingStats(array $filters): Builder
    {
        $billingDrRows = $this->deliveries($filters)
            ->leftJoin('delivery_billing_records as billing', 'billing.delivery_id', '=', 'd.delivery_id')
            ->select('d.project_id')
            ->selectRaw($this->receiptExpression('d').' as dr_no')
            ->selectRaw("CASE WHEN billing.delivery_id IS NOT NULL AND billing.status <> 'revoked' THEN 1 ELSE 0 END as has_billing_record")
            ->selectRaw("CASE WHEN billing.delivery_id IS NULL OR billing.status = 'pending_billing' THEN 1 ELSE 0 END as has_pending_status")
            ->selectRaw("CASE WHEN billing.status = 'for_billing' THEN 1 ELSE 0 END as has_for_billing_status")
            ->selectRaw("CASE WHEN billing.status IN ('for_billing', 'billed') THEN 1 ELSE 0 END as has_billing_stage")
            ->selectRaw("CASE WHEN billing.status = 'billed' THEN 1 ELSE 0 END as has_billed_status")
            ->selectRaw("CASE WHEN billing.status = 'on_hold' THEN 1 ELSE 0 END as has_on_hold_status")
            ->whereNotNull('d.dr_no')
            ->whereRaw("TRIM(d.dr_no) <> ''");
        if (isset($filters['delivery_status'])) {
            $billingDrRows->where('d.status', $filters['delivery_status']);
        }
        $billingDrs = DB::query()->fromSub($billingDrRows, 'billing_dr')
            ->select('billing_dr.project_id', 'billing_dr.dr_no')
            ->selectRaw('MAX(billing_dr.has_billing_record) as has_billing_record')
            ->selectRaw('MAX(billing_dr.has_pending_status) as has_pending_status')
            ->selectRaw('MAX(billing_dr.has_for_billing_status) as has_for_billing_status')
            ->selectRaw('MAX(billing_dr.has_billing_stage) as has_billing_stage')
            ->selectRaw('MAX(billing_dr.has_billed_status) as has_billed_status')
            ->selectRaw('MAX(billing_dr.has_on_hold_status) as has_on_hold_status');
        $this->groupReceipts($billingDrs, 'billing_dr');
        $billingDrStats = DB::query()->fromSub($billingDrs, 'billing_dr')
            ->select('billing_dr.project_id')
            ->selectRaw('SUM(CASE WHEN billing_dr.has_for_billing_status = 1 AND billing_dr.has_billed_status = 0 THEN 1 ELSE 0 END) as for_billing_drs_count')
            ->selectRaw('SUM(billing_dr.has_billing_stage) as billing_drs_count')
            ->selectRaw('SUM(billing_dr.has_billed_status) as billed_delivery_drs_count')
            ->selectRaw('SUM(billing_dr.has_billing_record) as delivery_billing_records_count')
            ->selectRaw('SUM(CASE WHEN billing_dr.has_billed_status = 0 AND billing_dr.has_for_billing_status = 0 AND billing_dr.has_on_hold_status = 0 AND billing_dr.has_pending_status = 1 THEN 1 ELSE 0 END) as pending_billing_deliveries_count')
            ->selectRaw('SUM(CASE WHEN billing_dr.has_billed_status = 0 AND billing_dr.has_for_billing_status = 0 AND billing_dr.has_on_hold_status = 1 THEN 1 ELSE 0 END) as on_hold_deliveries_count')
            ->groupBy('billing_dr.project_id');

        $deliveries = $this->deliveries($filters)
            ->leftJoinSub($billingDrStats, 'billing_dr_stats', 'billing_dr_stats.project_id', '=', 'd.project_id')
            ->select('d.project_id')
            ->selectRaw('COALESCE(MAX(billing_dr_stats.delivery_billing_records_count), 0) as delivery_billing_records_count')
            ->selectRaw('COALESCE(MAX(billing_dr_stats.pending_billing_deliveries_count), 0) as pending_billing_deliveries_count')
            ->selectRaw('COALESCE(MAX(billing_dr_stats.for_billing_drs_count), 0) as for_billing_deliveries_count')
            ->selectRaw('COALESCE(MAX(billing_dr_stats.billed_delivery_drs_count), 0) as billed_deliveries_count')
            ->selectRaw('COALESCE(MAX(billing_dr_stats.on_hold_deliveries_count), 0) as on_hold_deliveries_count')
            ->selectRaw('COALESCE(MAX(billing_dr_stats.for_billing_drs_count), 0) as for_billing_drs_count')
            ->selectRaw('COALESCE(MAX(billing_dr_stats.billing_drs_count), 0) as billing_drs_count')
            ->selectRaw('COALESCE(MAX(billing_dr_stats.billed_delivery_drs_count), 0) as billed_delivery_drs_count')
            ->groupBy('d.project_id');

        if (isset($filters['delivery_status'])) {
            $deliveries->where('d.status', $filters['delivery_status']);
        }

        return $deliveries;
    }

    /**
     * Count distinct valid DRs with a released package and stock-out history, plus
     * billing-synced DRs and all completed delivered/accepted receipts.
     *
     * @param  array<string, mixed>  $filters
     */
    private function stockOutDrStats(array $filters): Builder
    {
        $stockOutRows = $this->stockOutDrRows($filters);

        $stockOutStats = DB::query()->fromSub($stockOutRows, 'stock_out_rows')
            ->select('stock_out_rows.project_id');
        if ($this->usesMysql()) {
            $stockOutStats->selectRaw("COUNT(DISTINCT CONCAT(OCTET_LENGTH(stock_out_rows.dr_no), ':', BINARY stock_out_rows.dr_no)) as stock_out_drs_count");
        } else {
            $stockOutStats->selectRaw('COUNT(DISTINCT stock_out_rows.dr_no) as stock_out_drs_count');
        }

        return $stockOutStats->groupBy('stock_out_rows.project_id');
    }

    /** @param array<string, mixed> $filters */
    private function stockOutDrRows(array $filters, bool $includeCompleted = true): Builder
    {
        $projectIds = $this->projects($filters)->select('p.project_id');
        $historyItems = DB::table('inventory_history as history')
            ->join('item as history_item', 'history_item.item_id', '=', 'history.item_id')
            ->whereIn('history_item.project_id', $projectIds)
            ->where('history.change_type', 'stock_out')
            ->whereColumn('history.old_qty', '>', 'history.new_qty')
            ->select(['history_item.project_id', 'history.item_id'])
            ->distinct();

        $releasedPackages = $this->currentPackageStatuses($filters)->where('ps.status', 'released');
        $releasedDrs = DB::query()->fromSub($releasedPackages, 'allocation')
            ->join('package_content as content', 'content.package_id', '=', 'allocation.package_id')
            ->joinSub($historyItems, 'stock_out_history', function (JoinClause $join): void {
                $join->on('stock_out_history.project_id', '=', 'allocation.project_id')
                    ->on('stock_out_history.item_id', '=', 'content.item_id');
            })
            ->select(['allocation.project_id', 'allocation.dr_no']);
        $this->groupReceipts($releasedDrs, 'allocation');

        $matchedReceipts = DB::query()->fromSub($this->validReceiptKeys($filters), 'receipt')
            ->joinSub($releasedDrs, 'stock_out_dr', function (JoinClause $join): void {
                $this->matchReceipt($join, 'stock_out_dr', 'receipt');
            })
            ->select(['receipt.project_id', 'receipt.dr_no']);
        $this->groupReceipts($matchedReceipts, 'receipt');

        $syncedDrs = DB::table('inventory_history as history')
            ->whereIn('history.change_type', ['stock_out', 'stock_out_verified'])
            ->whereIn('history.project_id', $projectIds)
            ->whereNotNull('history.dr_no')
            ->select('history.project_id')
            ->selectRaw($this->receiptExpression('history').' as dr_no')
            ->distinct();
        $matchedSyncedReceipts = DB::query()->fromSub($this->validReceiptKeys($filters), 'receipt')
            ->joinSub($syncedDrs, 'synced_stock_out', function (JoinClause $join): void {
                $this->matchReceipt($join, 'synced_stock_out', 'receipt');
            })
            ->select(['receipt.project_id', 'receipt.dr_no']);
        $this->groupReceipts($matchedSyncedReceipts, 'receipt');

        $matchedReceipts->unionAll($matchedSyncedReceipts);
        if ($includeCompleted) {
            $completedReceipts = DB::query()->fromSub($this->receipts($filters), 'completed_receipt')
                ->where('completed_receipt.is_completed', 1)
                ->select(['completed_receipt.project_id', 'completed_receipt.dr_no']);
            $matchedReceipts->unionAll($completedReceipts);
        }

        return DB::query()->fromSub($matchedReceipts, 'stock_out_rows')
            ->select('stock_out_rows.project_id', 'stock_out_rows.dr_no')
            ->distinct();
    }

    /** @param array<string, mixed> $filters */
    private function validReceiptKeys(array $filters): Builder
    {
        if (isset($filters['delivery_status'])) {
            return $this->receipts($filters)->select(['receipt.project_id', 'receipt.dr_no']);
        }

        return DB::query()->fromSub($this->receiptRows($filters), 'receipt')
            ->select(['receipt.project_id', 'receipt.dr_no'])
            ->whereNotNull('receipt.dr_no')
            ->whereRaw("TRIM(receipt.dr_no) <> ''")
            ->where('receipt.invalid_rows_count', 0);
    }

    /** @param array<string, mixed> $filters */
    private function schoolPipelineStats(array $filters): Builder
    {
        $schoolDrs = $this->deliveries($filters)
            ->joinSub($this->validReceiptKeys($filters), 'valid_receipt', function (JoinClause $join): void {
                $this->matchReceipt($join, 'valid_receipt', 'd');
            })
            ->whereNotNull('d.school_id')
            ->whereRaw("TRIM(COALESCE(d.school_id, '')) <> ''")
            ->select(['d.project_id', 'd.school_id', 'valid_receipt.dr_no'])
            ->distinct();

        $stockOutDrs = $this->stockOutDrRows($filters, includeCompleted: false);
        $deliveredDrs = DB::query()->fromSub($this->receipts($filters), 'completed_receipt')
            ->where('completed_receipt.is_completed', 1)
            ->select(['completed_receipt.project_id', 'completed_receipt.dr_no'])->distinct();
        $billingDrs = $this->deliveryStatusDrRows($filters, ['for_billing', 'billed']);
        $billedDrs = $this->deliveryStatusDrRows($filters, ['billed']);

        $schoolStages = DB::query()->fromSub($schoolDrs, 'school_dr')
            ->leftJoinSub($stockOutDrs, 'stock_out_dr', function (JoinClause $join): void {
                $this->matchReceipt($join, 'stock_out_dr', 'school_dr');
            })
            ->leftJoinSub($deliveredDrs, 'delivered_dr', function (JoinClause $join): void {
                $this->matchReceipt($join, 'delivered_dr', 'school_dr');
            })
            ->leftJoinSub($billingDrs, 'billing_dr', function (JoinClause $join): void {
                $this->matchReceipt($join, 'billing_dr', 'school_dr');
            })
            ->leftJoinSub($billedDrs, 'billed_dr', function (JoinClause $join): void {
                $this->matchReceipt($join, 'billed_dr', 'school_dr');
            })
            ->select(['school_dr.project_id', 'school_dr.school_id'])
            ->selectRaw('MAX(CASE WHEN stock_out_dr.dr_no IS NOT NULL OR delivered_dr.dr_no IS NOT NULL THEN 1 ELSE 0 END) as has_stock_out')
            ->selectRaw('MAX(CASE WHEN delivered_dr.dr_no IS NOT NULL THEN 1 ELSE 0 END) as has_delivered')
            ->selectRaw('MAX(CASE WHEN billing_dr.dr_no IS NOT NULL THEN 1 ELSE 0 END) as has_billing')
            ->selectRaw('MAX(CASE WHEN billed_dr.dr_no IS NOT NULL THEN 1 ELSE 0 END) as has_billed')
            ->groupBy('school_dr.project_id', 'school_dr.school_id');

        return DB::query()->fromSub($schoolStages, 'school_stages')
            ->select('school_stages.project_id')
            ->selectRaw('COUNT(*) as total_operational_schools_count')
            ->selectRaw('SUM(school_stages.has_stock_out) as stock_out_schools_count')
            ->selectRaw('SUM(school_stages.has_delivered) as delivered_schools_count')
            ->selectRaw('SUM(school_stages.has_billing) as billing_schools_count')
            ->selectRaw('SUM(school_stages.has_billed) as billed_schools_count')
            ->groupBy('school_stages.project_id');
    }

    /** @param array<string, mixed> $filters @return array{total: int, stock_out: int, delivered: int, billing: int, billed: int} */
    public function schoolStageCounts(array $filters): array
    {
        $counts = $this->schoolPipelineStats($filters)->first();

        return [
            'total' => (int) ($counts->total_operational_schools_count ?? 0),
            'stock_out' => (int) ($counts->stock_out_schools_count ?? 0),
            'delivered' => (int) ($counts->delivered_schools_count ?? 0),
            'billing' => (int) ($counts->billing_schools_count ?? 0),
            'billed' => (int) ($counts->billed_schools_count ?? 0),
        ];
    }

    /** @param array<string, mixed> $filters @return list<string> */
    public function deliveredSchoolIds(array $filters): array
    {
        $filters['active_only'] = false;
        $completedReceipts = DB::query()->fromSub($this->receipts($filters), 'completed_receipt')
            ->where('completed_receipt.is_completed', 1)
            ->select(['completed_receipt.project_id', 'completed_receipt.dr_no']);

        return $this->deliveries($filters)
            ->joinSub($completedReceipts, 'completed_receipt', function (JoinClause $join): void {
                $this->matchReceipt($join, 'completed_receipt', 'd');
            })
            ->whereNotNull('d.school_id')
            ->whereRaw("TRIM(COALESCE(d.school_id, '')) <> ''")
            ->distinct()
            ->pluck('d.school_id')
            ->map(fn (mixed $schoolId): string => trim((string) $schoolId))
            ->filter()
            ->values()
            ->all();
    }

    /** @param array<string, mixed> $filters @return array{total: int, stock_out: int, delivered: int, billing: int, billed: int} */
    public function drStageCounts(array $filters): array
    {
        $drs = $this->deliveries($filters)
            ->joinSub($this->validReceiptKeys($filters), 'valid_receipt', function (JoinClause $join): void {
                $this->matchReceipt($join, 'valid_receipt', 'd');
            })
            ->select(['d.project_id', 'valid_receipt.dr_no'])
            ->distinct();

        $stockOutDrs = $this->stockOutDrRows($filters, includeCompleted: false);
        $deliveredDrs = DB::query()->fromSub($this->receipts($filters), 'completed_receipt')
            ->where('completed_receipt.is_completed', 1)
            ->select(['completed_receipt.project_id', 'completed_receipt.dr_no'])->distinct();
        $billingDrs = $this->deliveryStatusDrRows($filters, ['for_billing', 'billed']);
        $billedDrs = $this->deliveryStatusDrRows($filters, ['billed']);

        $drStages = DB::query()->fromSub($drs, 'dr_scope')
            ->leftJoinSub($stockOutDrs, 'stock_out_dr', function (JoinClause $join): void {
                $this->matchReceipt($join, 'stock_out_dr', 'dr_scope');
            })
            ->leftJoinSub($deliveredDrs, 'delivered_dr', function (JoinClause $join): void {
                $this->matchReceipt($join, 'delivered_dr', 'dr_scope');
            })
            ->leftJoinSub($billingDrs, 'billing_dr', function (JoinClause $join): void {
                $this->matchReceipt($join, 'billing_dr', 'dr_scope');
            })
            ->leftJoinSub($billedDrs, 'billed_dr', function (JoinClause $join): void {
                $this->matchReceipt($join, 'billed_dr', 'dr_scope');
            })
            ->select(['dr_scope.project_id', 'dr_scope.dr_no'])
            ->selectRaw('MAX(CASE WHEN stock_out_dr.dr_no IS NOT NULL OR delivered_dr.dr_no IS NOT NULL THEN 1 ELSE 0 END) as has_stock_out')
            ->selectRaw('MAX(CASE WHEN delivered_dr.dr_no IS NOT NULL THEN 1 ELSE 0 END) as has_delivered')
            ->selectRaw('MAX(CASE WHEN billing_dr.dr_no IS NOT NULL THEN 1 ELSE 0 END) as has_billing')
            ->selectRaw('MAX(CASE WHEN billed_dr.dr_no IS NOT NULL THEN 1 ELSE 0 END) as has_billed')
            ->groupBy('dr_scope.project_id', 'dr_scope.dr_no');

        $counts = DB::query()->fromSub($drStages, 'dr_stages')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(dr_stages.has_stock_out) as stock_out')
            ->selectRaw('SUM(dr_stages.has_delivered) as delivered')
            ->selectRaw('SUM(dr_stages.has_billing) as billing')
            ->selectRaw('SUM(dr_stages.has_billed) as billed')
            ->first();

        return [
            'total' => (int) ($counts->total ?? 0),
            'stock_out' => (int) ($counts->stock_out ?? 0),
            'delivered' => (int) ($counts->delivered ?? 0),
            'billing' => (int) ($counts->billing ?? 0),
            'billed' => (int) ($counts->billed ?? 0),
        ];
    }

    /** @param array<string, mixed> $filters @param list<string> $statuses */
    private function deliveryStatusDrRows(array $filters, array $statuses): Builder
    {
        return $this->deliveries($filters)
            ->join('delivery_billing_records as billing', 'billing.delivery_id', '=', 'd.delivery_id')
            ->whereIn('billing.status', $statuses)
            ->select('d.project_id')
            ->selectRaw($this->receiptExpression('d').' as dr_no')
            ->distinct();
    }

    /** Each join is already reduced to at most one row per project. @param array<string, mixed> $filters */
    public function recordsQuery(array $filters): Builder
    {
        $query = $this->projects($filters)
            ->leftJoinSub($this->deliveryStats($filters), 'delivery_stats', 'delivery_stats.project_id', '=', 'p.project_id')
            ->leftJoinSub($this->billingStats($filters), 'billing_stats', 'billing_stats.project_id', '=', 'p.project_id')
            ->leftJoinSub($this->deliveryBillingStats($filters), 'delivery_billing_stats', 'delivery_billing_stats.project_id', '=', 'p.project_id')
            ->select(['p.project_id', 'p.project_name', 'p.ref_no', 'p.status as project_status', 'p.start_date', 'p.end_date', 'delivery_stats.last_delivery_date', 'delivery_stats.last_accepted_date', 'delivery_stats.last_dr_date', 'billing_stats.last_billing_date']);
        $query->leftJoinSub($this->stockOutDrStats($filters), 'stock_out_stats', 'stock_out_stats.project_id', '=', 'p.project_id')
            ->selectRaw('COALESCE(stock_out_stats.stock_out_drs_count, 0) as stock_out_drs_count');
        if (! (bool) ($filters['compact'] ?? false)) {
            $query->leftJoinSub($this->schoolPipelineStats($filters), 'school_pipeline_stats', 'school_pipeline_stats.project_id', '=', 'p.project_id');
            foreach (['total_operational_schools_count', 'stock_out_schools_count', 'delivered_schools_count', 'billing_schools_count', 'billed_schools_count'] as $column) {
                $query->selectRaw("COALESCE(school_pipeline_stats.{$column}, 0) as {$column}");
            }

            $lotNames = $this->deliveries($filters)
                ->join('lot as l', 'l.lot_id', '=', 'd.lot_id')
                ->select('d.project_id')->selectRaw('GROUP_CONCAT(DISTINCT l.lot_name) as lot_names')
                ->groupBy('d.project_id');
            $query->leftJoinSub($lotNames, 'project_lots', 'project_lots.project_id', '=', 'p.project_id')->addSelect('project_lots.lot_names');
        }
        if (! isset($filters['project_id']) && array_intersect(array_keys($filters), ['year', 'region', 'division', 'municipality', 'delivery_status', 'lot_id'])) {
            $query->whereNotNull('delivery_stats.project_id');
        }
        foreach (array_merge(['total_deliveries_count', 'completed_deliveries_count', 'delivery_rows_count'], array_map(fn (string $status): string => str_replace(' ', '_', $status).'_deliveries_count', self::DELIVERY_STATUSES)) as $column) {
            $query->selectRaw("COALESCE(delivery_stats.{$column}, 0) as {$column}");
        }
        foreach (array_merge(['total_packages_count'], array_map(fn (string $status): string => $status.'_packages_count', self::PACKAGE_STATUSES)) as $column) {
            $query->selectRaw("COALESCE(delivery_stats.{$column}, 0) as {$column}");
        }
        foreach (['billing_groups_count', 'for_billing_groups_count', 'billed_groups_count', 'paid_groups_count', 'billed_drs_count'] as $column) {
            $query->selectRaw("COALESCE(billing_stats.{$column}, 0) as {$column}");
        }
        foreach (['delivery_billing_records_count', 'pending_billing_deliveries_count', 'for_billing_deliveries_count', 'billed_deliveries_count', 'on_hold_deliveries_count', 'for_billing_drs_count', 'billing_drs_count', 'billed_delivery_drs_count'] as $column) {
            $query->selectRaw("COALESCE(delivery_billing_stats.{$column}, 0) as {$column}");
        }

        $sortColumns = [
            'project' => 'p.project_name',
            'total_drs' => 'total_deliveries_count',
            'total_dr_packages' => 'total_packages_count',
            'last_delivery' => 'delivery_stats.last_delivery_date',
            'end_date' => 'p.end_date',
        ];
        $sort = $filters['sort'] ?? null;
        $direction = ($filters['direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
        if ($sort === 'progress') {
            $query->orderByRaw('COALESCE(delivery_stats.completed_deliveries_count, 0) * 1.0 / NULLIF(delivery_stats.total_deliveries_count, 0) '.$direction);
        } elseif (isset($sortColumns[$sort])) {
            $query->orderBy($sortColumns[$sort], $direction);
        }

        return $query->orderBy('p.project_id');
    }

    /**
     * @param  list<int>  $projectIds
     * @return Collection<int, object>
     */
    public function lifecycleCounts(array $projectIds): Collection
    {
        $filters = ['project_ids' => $projectIds, 'active_only' => false];
        $receipts = DB::query()->fromSub($this->receipts($filters), 'receipt');
        foreach (['billing' => ['for_billing', 'billed'], 'billed' => ['billed']] as $stage => $statuses) {
            $receipts->leftJoinSub($this->deliveryStatusDrRows($filters, $statuses), $stage, function (JoinClause $join) use ($stage): void {
                $this->matchReceipt($join, 'receipt', $stage);
            });
        }

        return $receipts->select('receipt.project_id')
            ->selectRaw('COUNT(*) as total_deliveries_count, SUM(receipt.is_completed) as completed_deliveries_count')
            ->selectRaw('COUNT(billing.dr_no) as billing_drs_count, COUNT(billed.dr_no) as billed_drs_count')
            ->groupBy('receipt.project_id')
            ->get()
            ->keyBy('project_id');
    }

    /** @param array<string, mixed> $filters */
    public function deliveryMetrics(array $filters): ?object
    {
        return $this->deliveryStats([...$filters, 'active_only' => false])->first();
    }

    /** @param array<string, mixed> $filters */
    public function warehouseItemsQuery(array $filters): Builder
    {
        $projectFilters = array_intersect_key($filters, array_flip(['project_id', 'project_ids', 'active_only', 'search', 'status']));
        $requirements = DB::query()->fromSub($this->packageAllocations($projectFilters, false), 'allocation')
            ->join('package_content as content', 'content.package_id', '=', 'allocation.package_id')
            ->select(['allocation.project_id', 'content.item_id'])
            ->selectRaw('SUM(CASE WHEN allocation.package_qty > 0 THEN allocation.package_qty * CASE WHEN content.qty > 0 THEN content.qty ELSE 1 END ELSE 0 END) as required_quantity')
            ->selectRaw('SUM(CASE WHEN allocation.package_qty > 0 THEN 0 ELSE 1 END) as missing_quantity_count')
            ->groupBy('allocation.project_id', 'content.item_id');
        $history = DB::table('inventory_history as h')->select('h.item_id')
            ->join('item as history_item', 'history_item.item_id', '=', 'h.item_id')
            ->joinSub($this->projects($projectFilters)->select('p.project_id'), 'history_projects', 'history_projects.project_id', '=', 'history_item.project_id')
            ->selectRaw("SUM(CASE WHEN h.change_type = 'stock_in' THEN 1.0 * h.new_qty - h.old_qty ELSE 0 END) as stock_in_quantity")
            ->selectRaw("SUM(CASE WHEN h.change_type = 'stock_out' THEN 1.0 * h.old_qty - h.new_qty ELSE 0 END) as stock_out_quantity")
            ->selectRaw("SUM(CASE WHEN h.change_type = 'insert' THEN 1.0 * h.new_qty - h.old_qty ELSE 0 END) as opening_quantity")
            ->selectRaw('SUM(1.0 * h.new_qty - h.old_qty) as history_balance')
            ->selectRaw('MAX(h.changed_at) as last_inventory_date')
            ->groupBy('h.item_id');
        $balances = DB::table('inventory as inv')->select('inv.item_id')
            ->join('item as balance_item', 'balance_item.item_id', '=', 'inv.item_id')
            ->joinSub($this->projects($projectFilters)->select('p.project_id'), 'balance_projects', 'balance_projects.project_id', '=', 'balance_item.project_id')
            ->selectRaw('SUM(inv.qty) as current_stock')->groupBy('inv.item_id');

        return DB::table('item as i')
            ->joinSub($this->projects($projectFilters)->select('p.project_id'), 'inventory_projects', 'inventory_projects.project_id', '=', 'i.project_id')
            ->leftJoinSub($requirements, 'requirements', function (JoinClause $join): void {
                $join->on('requirements.project_id', '=', 'i.project_id')->on('requirements.item_id', '=', 'i.item_id');
            })
            ->leftJoinSub($history, 'history', 'history.item_id', '=', 'i.item_id')
            ->leftJoinSub($balances, 'balance', 'balance.item_id', '=', 'i.item_id')
            ->select(['i.project_id', 'i.item_id', 'i.item_name', 'i.unit', 'history.last_inventory_date'])
            ->selectRaw('COALESCE(requirements.required_quantity, 0) as required, COALESCE(requirements.missing_quantity_count, 0) as missing_quantity_count')
            ->selectRaw('COALESCE(history.stock_in_quantity, 0) as stock_in, COALESCE(history.stock_out_quantity, 0) as stock_out, COALESCE(history.opening_quantity, 0) as opening')
            ->selectRaw('COALESCE(history.history_balance, 0) as history_balance, COALESCE(balance.current_stock, 0) as available')
            ->orderBy('i.item_id');
    }

    /** @param array<string, mixed> $filters */
    private function warehouseItemTotals(array $filters): Builder
    {
        $unitExpression = "CASE WHEN unit IS NULL OR LENGTH(unit) = 0 OR (LENGTH(unit) = 1 AND unit = '0') THEN 'Unit unspecified' ELSE unit END";
        if ($this->usesMysql()) {
            $unitExpression .= ' COLLATE utf8mb4_bin';
        }

        return DB::query()->fromSub($this->warehouseItemsQuery($filters)->reorder(), 'item_totals')
            ->select('item_totals.*')
            ->selectRaw($unitExpression.' as quantity_unit')
            ->selectRaw('CASE WHEN available < 0 THEN 0 WHEN available > required THEN required ELSE available END as covered')
            ->selectRaw('CASE WHEN missing_quantity_count = 0 AND required > 0 THEN ROUND(100.0 * CASE WHEN available < 0 THEN 0 WHEN available > required THEN required ELSE available END / required, 2) ELSE NULL END as percent')
            ->selectRaw('available - history_balance as balance_difference');
    }

    /** Return only one summary row per project/unit, never inventory item records. @param array<string, mixed> $filters */
    public function warehouseSummaryQuery(array $filters): Builder
    {
        $query = DB::query()->fromSub($this->warehouseItemTotals($filters), 'w')
            ->select('w.project_id', 'w.quantity_unit as unit')
            ->selectRaw('SUM(w.missing_quantity_count) as missing_quantity_count, MAX(w.last_inventory_date) as last_inventory_date')
            ->selectRaw('SUM(CASE WHEN ABS(w.balance_difference) > 0.00001 THEN 1 ELSE 0 END) as balance_mismatch_count')
            ->selectRaw('SUM(CASE WHEN w.available < 0 OR w.stock_in < 0 OR w.stock_out < 0 THEN 1 ELSE 0 END) as negative_quantity_count')
            ->groupBy('w.project_id', 'w.quantity_unit')->orderByRaw('MIN(w.item_id)');
        if ($this->usesMysql()) {
            $query->groupByRaw('OCTET_LENGTH(w.quantity_unit)');
        }
        foreach (['required', 'stock_in', 'stock_out', 'opening', 'history_balance', 'available', 'covered', 'balance_difference'] as $column) {
            $query->selectRaw('SUM(w.'.$column.') as '.$column);
        }

        return $query;
    }

    /** @param array<string, mixed> $filters */
    public function detailRecords(array $filters, string $section, int $perPage, int $page): LengthAwarePaginator
    {
        abort_unless($this->projects($filters)->exists(), 404);
        if ($section === 'warehouse') {
            $query = $this->warehouseItemTotals($filters)->orderBy('item_totals.item_id');
        } elseif ($section === 'stock-out') {
            $query = DB::table('inventory_history as h')->join('item as i', 'i.item_id', '=', 'h.item_id')
                ->where('i.project_id', $filters['project_id'])->where('h.change_type', 'stock_out')
                ->select(['h.history_id', 'i.item_name', 'i.unit', 'h.warehouse_id', 'h.old_qty', 'h.new_qty', 'h.changed_at'])
                ->selectRaw('1.0 * h.old_qty - h.new_qty as stock_out')->orderByDesc('h.history_id');
        } elseif ($section === 'delivered') {
            $query = DB::query()->fromSub($this->receipts($filters), 'completed_receipt')
                ->where('completed_receipt.is_completed', 1)->orderBy('completed_receipt.dr_no');
        } elseif ($section === 'billing') {
            $receipts = isset($filters['delivery_status'])
                ? $this->receipts($filters)->select('receipt.project_id', 'receipt.dr_no')
                : DB::query()->fromSub($this->receiptRows($filters), 'dr')->select('dr.project_id', 'dr.dr_no');
            $query = DB::query()->fromSub($receipts, 'receipt')->join('billing_grouped as bg', function (JoinClause $join): void {
                $join->on('bg.dr_no', '=', 'receipt.dr_no');
                if ($this->usesMysql()) {
                    $join->whereRaw('OCTET_LENGTH(bg.dr_no) = OCTET_LENGTH(receipt.dr_no)');
                }
            })->join('grouping as g', 'g.group_id', '=', 'bg.group_id')
                ->select(['receipt.dr_no', 'bg.group_id', 'g.status', 'bg.created_at'])->orderBy('receipt.dr_no')->orderBy('bg.group_id');
        } else {
            $query = $this->receipts($filters)->orderBy('receipt.dr_no');
        }

        return $query->paginate($perPage, ['*'], 'page', $page);
    }

    /** @param Collection<int, object> $rows @return array<string, mixed> */
    private function warehouseReadiness(Collection $rows): array
    {
        $items = $rows->map(function (object $row): array {
            $item = (array) $row;
            foreach (['project_id', 'missing_quantity_count', 'balance_mismatch_count', 'negative_quantity_count'] as $key) {
                $item[$key] = (int) $item[$key];
            }
            foreach (['required', 'stock_in', 'stock_out', 'opening', 'history_balance', 'available', 'covered', 'balance_difference'] as $key) {
                $item[$key] = (float) $item[$key];
            }

            return $item;
        });
        $units = $items->groupBy(fn (array $item): string => $item['unit'] ?: 'Unit unspecified')->map(function (Collection $items, string $unit): array {
            $totals = ['unit' => $unit];
            foreach (['required', 'stock_in', 'stock_out', 'opening', 'history_balance', 'available', 'covered', 'balance_difference'] as $key) {
                $totals[$key] = $items->sum($key);
            }
            $totals['requirements_complete'] = (int) $items->sum('missing_quantity_count') === 0;
            $totals['percent'] = $totals['requirements_complete'] && $totals['required'] > 0 ? round($totals['covered'] / $totals['required'] * 100, 2) : null;
            $totals['stock_out_percent'] = $totals['requirements_complete'] && $totals['required'] > 0 ? round($totals['stock_out'] / $totals['required'] * 100, 2) : null;

            return $totals;
        })->values();
        $totals = $units->count() === 1 ? $units->first() : [
            'unit' => $units->isEmpty() ? 'item units' : 'mixed item units',
            'required' => $units->isEmpty() ? 0 : null, 'stock_in' => $units->isEmpty() ? 0 : null,
            'stock_out' => $units->isEmpty() ? 0 : null, 'opening' => $units->isEmpty() ? 0 : null,
            'available' => $units->isEmpty() ? 0 : null, 'covered' => $units->isEmpty() ? 0 : null,
            'history_balance' => $units->isEmpty() ? 0 : null, 'balance_difference' => $units->isEmpty() ? 0 : null,
            'percent' => null, 'stock_out_percent' => null, 'requirements_complete' => $units->isEmpty(),
        ];
        $flags = [];
        if ($items->sum('balance_mismatch_count') > 0) {
            $flags[] = 'Inventory balances differ from recorded history; inspect opening stock or unlogged adjustments.';
        }
        if ($items->contains(fn (array $item): bool => $item['missing_quantity_count'] > 0)) {
            $flags[] = 'Some DR item requirements lack a positive package quantity.';
        }
        if ($items->sum('negative_quantity_count') > 0) {
            $flags[] = 'Inventory contains negative balances or reversed stock transaction quantities.';
        }
        if ($totals['stock_out_percent'] !== null && $totals['stock_out_percent'] > 100) {
            $flags[] = 'Recorded Stock Out exceeds planned DR item requirements; inspect repeated releases or requirement changes.';
        }

        return $totals + ['current_stock' => $totals['available'], 'scope' => 'Whole-project item inventory and lifetime history; requirements use all project DR allocations.', 'by_unit' => $units->all(), 'items' => [], 'integrity_flags' => $flags];
    }

    /**
     * Page project identifiers before calculating their allocations or stock totals.
     * The monitoring UI retains report(); the API uses this bounded variant.
     *
     * @param  array<string, mixed>  $filters
     * @return array{data: array<string, mixed>, pagination: array<string, int|bool>}
     */
    public function apiReport(array $filters): array
    {
        if (isset($filters['project_id'])) {
            abort_unless(DB::table('projects')->where('project_id', $filters['project_id'])->exists(), 404, 'Project not found.');
            $report = $this->report($filters);
            $count = $report['projects']->count();
            $pagination = ['current_page' => 1, 'per_page' => 1, 'total' => $count, 'last_page' => 1, 'has_more' => false];
        } else {
            $query = $this->projects($filters)->select('p.project_id');
            if (isset($filters['delivery_status'])) {
                $query->whereIn('p.project_id', $this->receipts($filters)->select('receipt.project_id'));
            } elseif (array_intersect(array_keys($filters), ['year', 'lot_id', 'region', 'division', 'municipality'])) {
                $query->whereIn('p.project_id', $this->deliveries($filters)->select('d.project_id'));
            }
            $sort = $filters['sort'] ?? null;
            $direction = ($filters['direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
            if (in_array($sort, ['progress', 'total_drs', 'total_dr_packages', 'last_delivery'], true)) {
                $query = $this->recordsQuery($filters);
            } elseif (in_array($sort, ['project', 'end_date'], true)) {
                $query->orderBy($sort === 'project' ? 'p.project_name' : 'p.end_date', $direction);
            }
            $page = $query->orderBy('p.project_id')->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));
            $report = $this->report([...$filters, 'project_ids' => $page->pluck('project_id')->all()]);
            $pagination = ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage(), 'has_more' => $page->hasMorePages()];
        }

        return ['data' => $report, 'pagination' => $pagination];
    }

    /** @param array<string, mixed> $project @return array<string, mixed> */
    private function compactApiProject(array $project): array
    {
        return Arr::only($project, [
            'project_id', 'project_name', 'ref_no', 'project_status', 'start_date', 'end_date',
            'total_deliveries_count', 'completed_deliveries_count', 'pending_deliveries_count',
            'total_packages_count', 'delivered_packages_count', 'accepted_packages_count', 'remaining_packages_count',
            'delivery_progress_percent', 'billing_progress_percent', 'last_activity',
        ]);
    }

    /** @param array<string, mixed> $filters */
    public function operationalWorkflow(array $filters): array
    {
        $profiler = ProfileProjectDashboard::current();
        $profiler?->start('school_pipeline_with_receipt_and_inventory_history_aggregation');
        $schoolCounts = $this->schoolPipelineStats($filters)->get();
        $profiler?->loaded($schoolCounts->count());
        $profiler?->finish('school_pipeline_with_receipt_and_inventory_history_aggregation');
        $profiler?->start('delivery_billing_aggregation');
        $billingQuery = $this->deliveryBillingStats($filters);
        if (array_intersect(array_keys($filters), ['lot_id', 'region', 'division', 'municipality'])) {
            $eligibleProjects = DB::query()->fromSub($this->validReceiptKeys($filters), 'eligible_receipt')
                ->select('eligible_receipt.project_id');
            $billingQuery->whereIn('d.project_id', $eligibleProjects);
        }
        $billingCounts = $billingQuery->get();
        $profiler?->loaded($billingCounts->count());
        $profiler?->finish('delivery_billing_aggregation');
        $counts = [];
        foreach (['total_operational_schools_count', 'stock_out_schools_count', 'delivered_schools_count', 'billing_schools_count', 'billed_schools_count'] as $column) {
            $counts[$column] = (int) $schoolCounts->sum($column);
        }
        foreach (['delivery_billing_records_count', 'pending_billing_deliveries_count', 'for_billing_deliveries_count', 'billed_deliveries_count', 'on_hold_deliveries_count'] as $column) {
            $counts[$column] = (int) $billingCounts->sum($column);
        }
        $pipeline = $this->pipeline($counts);

        return [
            'operational_pipeline' => $pipeline,
            'overall_progress' => $this->operationalProgress($pipeline),
            'delivered_schools_count' => $counts['delivered_schools_count'],
            'billing_schools_count' => $counts['billing_schools_count'],
            'billed_schools_count' => $counts['billed_schools_count'],
        ];
    }

    /**
     * One project set and a fixed number of grouped queries; never query per project.
     * Billing receipts are deduplicated before joining, so multiple delivery rows
     * sharing a DR do not multiply billing counts.
     *
     * @param  array<string, mixed>  $filters
     * @return array{projects: Collection<int, array<string, mixed>>, summary: array<string, mixed>, definitions?: array<string, string>}
     */
    public function report(array $filters): array
    {
        $compact = (bool) ($filters['compact'] ?? false);
        $deferLotBilling = (bool) ($filters['defer_lot_billing'] ?? false);
        $records = $this->recordsQuery($filters)->get();
        $lotBillingProgress = $compact || $deferLotBilling
            ? collect()
            : $this->lotBillingProgress($records->pluck('project_id')->map(fn ($projectId): int => (int) $projectId)->unique()->all());
        $warehouseRows = $compact ? collect() : $this->warehouseSummaryQuery($filters)->get()->groupBy('project_id');
        $logisticsRows = $compact ? collect() : $this->logisticsStats($filters)->get()->groupBy('project_id');
        $projects = $records->map(function (object $record) use ($lotBillingProgress, $warehouseRows, $logisticsRows, $compact): array {
            $project = (array) $record;
            foreach ($project as $column => $value) {
                if (str_ends_with($column, '_count') || $column === 'project_id') {
                    $project[$column] = (int) $value;
                }
            }
            $project['is_active'] = $this->isActiveProjectStatus($project['project_status'] ?? null);
            $project['completed_packages_count'] = $project['delivered_packages_count'] + $project['accepted_packages_count'];
            $project['remaining_packages_count'] = $project['total_packages_count'] - $project['completed_packages_count'];
            $project['remaining_deliveries_count'] = $project['total_deliveries_count'] - $project['completed_deliveries_count'] - $project['cancelled_deliveries_count'];
            $project['total_package_allocations_count'] = $project['total_packages_count'];
            $project['progress_basis'] = $project['total_deliveries_count'] > 0 ? 'delivery_receipts' : 'no_delivery_receipts';
            $project['delivery_progress_percent'] = $this->deliveryProgress($project);
            $project['billing_progress_percent'] = $this->percentage($project['billed_groups_count'] + $project['paid_groups_count'], $project['billing_groups_count']);
            $project['lot_billing_progress'] = $lotBillingProgress->get($project['project_id'], []);
            if ($compact) {
                $project['last_activity'] = $this->lastActivity($project);

                return $project;
            }
            $project['warehouse_readiness'] = $this->warehouseReadiness($warehouseRows->get($project['project_id'], collect()));
            $project['logistics_delivery_performance'] = $this->logisticsPerformance($logisticsRows->get($project['project_id'], collect()));
            $project['unassigned_logistics_drs'] = $project['logistics_delivery_performance']['unassigned_drs'];
            $project['last_inventory_date'] = $warehouseRows->get($project['project_id'], collect())->max('last_inventory_date');
            $project['operational_pipeline'] = $this->pipeline($project);
            $project['pipeline'] = $project['operational_pipeline'];
            $project['overall_progress'] = $this->operationalProgress($project['pipeline']);
            $project['last_activity'] = $this->lastActivity($project);
            $project['data_integrity_flags'] = array_merge($this->integrityFlags($project['pipeline']), $project['warehouse_readiness']['integrity_flags']);

            return $project;
        });
        $summary = ['projects_count' => $projects->count(), 'active_projects_count' => $projects->where('is_active', true)->count()];
        foreach (array_keys($projects->first() ?? []) as $column) {
            if (str_ends_with($column, '_count')) {
                $summary[$column] = (int) $projects->sum($column);
            }
        }
        foreach (['total_deliveries_count', 'delivery_rows_count', 'stock_out_drs_count', 'total_operational_schools_count', 'stock_out_schools_count', 'delivered_schools_count', 'billing_schools_count', 'billed_schools_count', 'total_packages_count', 'total_package_allocations_count', 'completed_packages_count', 'remaining_packages_count', 'pending_packages_count', 'released_packages_count', 'delivered_packages_count', 'accepted_packages_count', 'completed_deliveries_count', 'pending_deliveries_count', 'released_deliveries_count', 'delivered_deliveries_count', 'accepted_deliveries_count', 'cancelled_deliveries_count', 'billing_groups_count', 'for_billing_groups_count', 'billed_groups_count', 'paid_groups_count', 'billed_drs_count', 'delivery_billing_records_count', 'pending_billing_deliveries_count', 'for_billing_deliveries_count', 'billed_deliveries_count', 'on_hold_deliveries_count', 'for_billing_drs_count', 'billing_drs_count', 'billed_delivery_drs_count'] as $column) {
            $summary[$column] ??= 0;
        }
        $summary['progress_basis'] = $summary['total_deliveries_count'] > 0 ? 'delivery_receipts' : 'no_delivery_receipts';
        $summary['delivery_progress_percent'] = $this->deliveryProgress($summary);
        if ($compact) {
            $summary['billing_progress_percent'] = $this->percentage($summary['billed_groups_count'] + $summary['paid_groups_count'], $summary['billing_groups_count']);

            return ['projects' => $projects->map(fn (array $project): array => $this->compactApiProject($project)), 'summary' => $summary];
        }
        $selectedWarehouseRows = $warehouseRows->only($projects->pluck('project_id')->all())->flatten(1);
        $summary['warehouse_readiness'] = $this->warehouseReadiness($selectedWarehouseRows);
        $summary['pipeline'] = $this->pipeline($summary);
        $summary['operational_pipeline'] = $summary['pipeline'];
        $summary['overall_progress'] = $this->operationalProgress($summary['pipeline']);

        $emptyReason = null;
        if ($projects->isEmpty()) {
            $emptyReason = 'no_match';
            if (isset($filters['project_id']) && (bool) ($filters['active_only'] ?? true)) {
                $selectedProjectStatus = DB::table('projects')->where('project_id', $filters['project_id'])->value('status');
                if (! $this->isActiveProjectStatus($selectedProjectStatus)) {
                    $emptyReason = 'inactive_project';
                }
            }
        }

        return ['projects' => $projects, 'summary' => $summary, 'definitions' => $this->definitions(), 'empty_reason' => $emptyReason];
    }

    /**
     * Summarize each lot's in-progress billing cycle and retain completed cycles
     * from the existing batch and invoice ledger.
     *
     * @param  array<int, int>  $projectIds
     * @return Collection<int, array<int, array<string, mixed>>>
     */
    private function lotBillingProgress(array $projectIds): Collection
    {
        if ($projectIds === []) {
            return collect();
        }

        $billingStatusByDelivery = DB::table('delivery_billing_records as billing')
            ->select('billing.delivery_id')
            ->selectRaw("MAX(CASE WHEN billing.status = 'revoked' THEN 1 ELSE 0 END) as is_revoked")
            ->selectRaw("MAX(CASE WHEN billing.status = 'billed' THEN 1 ELSE 0 END) as has_billed")
            ->selectRaw("MAX(CASE WHEN billing.status = 'for_billing' THEN 1 ELSE 0 END) as has_for_billing")
            ->selectRaw("MAX(CASE WHEN billing.status = 'on_hold' THEN 1 ELSE 0 END) as has_on_hold")
            ->groupBy('billing.delivery_id');

        $lotPackageAllocations = DB::table('deliveries as d')
            ->leftJoin('package as pk', 'pk.lot_id', '=', 'd.lot_id')
            ->whereIn('d.project_id', $projectIds)
            ->whereNull('d.keystage_id')
            ->select(['d.delivery_id', 'd.package_qty', 'pk.package_id']);
        $packageAllocations = DB::table('deliveries as d')
            ->leftJoin('package as pk', 'pk.keystage_id', '=', 'd.keystage_id')
            ->whereIn('d.project_id', $projectIds)
            ->whereNotNull('d.keystage_id')
            ->select(['d.delivery_id', 'd.package_qty', 'pk.package_id'])
            ->unionAll($lotPackageAllocations);

        $drItemTotals = DB::query()->fromSub($packageAllocations, 'allocation')
            ->join('deliveries as d', 'd.delivery_id', '=', 'allocation.delivery_id')
            ->leftJoin('package_content as content', 'content.package_id', '=', 'allocation.package_id')
            ->leftJoin('item as item', 'item.item_id', '=', 'content.item_id')
            ->leftJoinSub($billingStatusByDelivery, 'billing_status', 'billing_status.delivery_id', '=', 'd.delivery_id')
            ->whereIn('d.project_id', $projectIds)
            ->whereNotNull('d.lot_id')
            ->whereNotNull('d.dr_no')->whereRaw("TRIM(d.dr_no) <> ''")
            ->whereRaw('COALESCE(billing_status.is_revoked, 0) = 0')
            ->whereRaw("LOWER(TRIM(COALESCE(d.status, ''))) NOT IN ('cancelled', 'canceled', 'void', 'voided', 'deleted', 'rejected')")
            ->select(['d.project_id', 'd.lot_id'])
            ->selectRaw('SUM(COALESCE(item.price, 0) * CASE WHEN content.qty > 0 THEN content.qty ELSE 1 END * CASE WHEN d.package_qty > 0 THEN d.package_qty ELSE 1 END) as amount')
            ->selectRaw('MAX(COALESCE(billing_status.has_billed, 0)) as has_billed')
            ->selectRaw('MAX(COALESCE(billing_status.has_for_billing, 0)) as has_for_billing')
            ->selectRaw('MAX(COALESCE(billing_status.has_on_hold, 0)) as has_on_hold')
            ->groupBy('d.project_id', 'd.lot_id');
        if ($this->usesMysql()) {
            $drItemTotals->groupByRaw('OCTET_LENGTH(d.dr_no), BINARY d.dr_no');
        } else {
            $drItemTotals->groupBy('d.dr_no');
        }

        $statusTotals = DB::query()->fromSub($drItemTotals, 'dr_items')
            ->select(['dr_items.project_id', 'dr_items.lot_id'])
            ->selectRaw('SUM(CASE WHEN dr_items.has_billed = 1 THEN dr_items.amount ELSE 0 END) as billed_amount')
            ->selectRaw('SUM(CASE WHEN dr_items.has_billed = 1 THEN 1 ELSE 0 END) as billed_dr_count')
            ->selectRaw('SUM(CASE WHEN dr_items.has_billed = 0 AND dr_items.has_for_billing = 1 THEN dr_items.amount ELSE 0 END) as for_billing_amount')
            ->selectRaw('SUM(CASE WHEN dr_items.has_billed = 0 AND dr_items.has_for_billing = 1 THEN 1 ELSE 0 END) as for_billing_dr_count')
            ->selectRaw('SUM(CASE WHEN dr_items.has_billed = 0 AND dr_items.has_for_billing = 0 AND dr_items.has_on_hold = 1 THEN dr_items.amount ELSE 0 END) as on_hold_amount')
            ->selectRaw('SUM(CASE WHEN dr_items.has_billed = 0 AND dr_items.has_for_billing = 0 AND dr_items.has_on_hold = 1 THEN 1 ELSE 0 END) as on_hold_dr_count')
            ->selectRaw('SUM(CASE WHEN dr_items.has_billed = 0 AND dr_items.has_for_billing = 0 AND dr_items.has_on_hold = 0 THEN dr_items.amount ELSE 0 END) as pending_billing_amount')
            ->selectRaw('SUM(CASE WHEN dr_items.has_billed = 0 AND dr_items.has_for_billing = 0 AND dr_items.has_on_hold = 0 THEN 1 ELSE 0 END) as pending_billing_dr_count')
            ->groupBy('dr_items.project_id', 'dr_items.lot_id');

        $lotRows = DB::table('lot as l')
            ->leftJoinSub($statusTotals, 'status_totals', function (JoinClause $join): void {
                $join->on('status_totals.project_id', '=', 'l.project_id')->on('status_totals.lot_id', '=', 'l.lot_id');
            })
            ->leftJoin('deliveries as d', function (JoinClause $join): void {
                $join->on('d.lot_id', '=', 'l.lot_id')->on('d.project_id', '=', 'l.project_id');
            })
            ->leftJoin('delivery_billing_records as billing', 'billing.delivery_id', '=', 'd.delivery_id')
            ->leftJoin('billing_batches as batch', 'batch.id', '=', 'billing.billing_batch_id')
            ->leftJoin('invoices as invoice', 'invoice.invoice_id', '=', 'billing.invoice_id')
            ->whereIn('l.project_id', $projectIds)
            ->where(function (Builder $query): void {
                $query->whereNull('billing.id')->orWhere('billing.status', '!=', DeliveryBillingRecord::REVOKED);
            })
            ->select(['l.project_id', 'l.lot_id', 'l.lot_name', 'l.contract_price', 'billing.billing_batch_id', 'batch.batch_ref', 'batch.status as batch_status', 'batch.confirmed_at as batch_confirmed_at', 'batch.created_at as batch_created_at', 'billing.invoice_id', 'invoice.invoice_no'])
            ->selectRaw('MAX(billing.id) as billing_record_id')
            ->selectRaw("CASE WHEN billing.billing_batch_id IS NOT NULL THEN 'batch' WHEN billing.invoice_id IS NOT NULL THEN 'invoice' ELSE 'record' END as cycle_type")
            ->selectRaw('COALESCE(billing.billing_batch_id, billing.invoice_id, -billing.id) as cycle_identifier')
            ->selectRaw("SUM(CASE WHEN billing.status = 'billed' THEN COALESCE(billing.billing_amount, 0) ELSE 0 END) as amount_billed")
            ->selectRaw("SUM(CASE WHEN billing.id IS NULL OR billing.status = 'billed' THEN 0 ELSE 1 END) as not_billed_count")
            ->selectRaw('MAX(billing.confirmed_billed_at) as last_billed_at')
            ->selectRaw('COALESCE(MAX(status_totals.billed_amount), 0) as status_billed_amount, COALESCE(MAX(status_totals.billed_dr_count), 0) as status_billed_dr_count')
            ->selectRaw('COALESCE(MAX(status_totals.for_billing_amount), 0) as status_for_billing_amount, COALESCE(MAX(status_totals.for_billing_dr_count), 0) as status_for_billing_dr_count')
            ->selectRaw('COALESCE(MAX(status_totals.on_hold_amount), 0) as status_on_hold_amount, COALESCE(MAX(status_totals.on_hold_dr_count), 0) as status_on_hold_dr_count')
            ->selectRaw('COALESCE(MAX(status_totals.pending_billing_amount), 0) as status_pending_billing_amount, COALESCE(MAX(status_totals.pending_billing_dr_count), 0) as status_pending_billing_dr_count')
            ->groupBy('l.project_id', 'l.lot_id', 'l.lot_name', 'l.contract_price', 'billing.billing_batch_id', 'batch.batch_ref', 'batch.status', 'batch.confirmed_at', 'batch.created_at', 'billing.invoice_id', 'invoice.invoice_no')
            ->groupByRaw("CASE WHEN billing.billing_batch_id IS NOT NULL THEN 'batch' WHEN billing.invoice_id IS NOT NULL THEN 'invoice' ELSE 'record' END")
            ->groupByRaw('COALESCE(billing.billing_batch_id, billing.invoice_id, -billing.id)')
            ->orderBy('l.project_id')
            ->orderBy('l.lot_name')
            ->get();

        return $lotRows->groupBy('project_id')->map(function (Collection $projectRows): array {
            return $projectRows->groupBy('lot_id')->map(function (Collection $lotRows): array {
                $lot = $lotRows->first();
                $contractPrice = $lot->contract_price === null ? null : (float) $lot->contract_price;
                $cycles = $lotRows->filter(fn (object $cycle): bool => $cycle->billing_record_id !== null)->map(function (object $cycle) use ($contractPrice): array {
                    $amountBilled = (float) $cycle->amount_billed;
                    $isComplete = $cycle->cycle_type === 'batch'
                        ? $cycle->batch_status === 'billed'
                        : (int) $cycle->not_billed_count === 0;
                    $identifier = abs((int) $cycle->cycle_identifier);
                    $label = match ($cycle->cycle_type) {
                        'batch' => $cycle->batch_ref ?: 'Billing batch #'.$identifier,
                        'invoice' => $cycle->invoice_no ? 'Invoice '.$cycle->invoice_no : 'Invoice #'.$identifier,
                        default => 'Billing record #'.$identifier,
                    };

                    return [
                        'cycle_type' => $cycle->cycle_type,
                        'cycle_identifier' => $identifier,
                        'label' => $label,
                        'completed' => $isComplete,
                        'completed_at' => $cycle->last_billed_at ?: ($cycle->batch_confirmed_at ?: $cycle->batch_created_at),
                        'amount_billed' => number_format($amountBilled, 2, '.', ''),
                        'percent_billed' => $this->billingPercentage($amountBilled, $contractPrice),
                    ];
                });
                $currentCycles = $cycles->where('completed', false);
                $currentAmount = (float) $currentCycles->sum(fn (array $cycle): float => (float) $cycle['amount_billed']);
                $currentPercent = $this->billingPercentage($currentAmount, $contractPrice);
                $hasCurrentCycle = $currentCycles->isNotEmpty();
                $currentNotBilledAmount = $hasCurrentCycle && $contractPrice !== null
                    ? max($contractPrice - $currentAmount, 0)
                    : 0;
                $currentNotBilledPercent = $hasCurrentCycle && $currentPercent !== null
                    ? max(100 - $currentPercent, 0)
                    : 0;

                return [
                    'lot_id' => (int) $lot->lot_id,
                    'lot_name' => (string) ($lot->lot_name ?: 'Lot '.$lot->lot_id),
                    'contract_price' => $contractPrice === null ? null : number_format($contractPrice, 2, '.', ''),
                    'current_cycle' => [
                        'amount_billed' => number_format($currentAmount, 2, '.', ''),
                        'percent_billed' => $currentPercent,
                        'not_billed_amount' => number_format($currentNotBilledAmount, 2, '.', ''),
                        'not_billed_percent' => $currentNotBilledPercent,
                        'labels' => $currentCycles->pluck('label')->values()->all(),
                    ],
                    'billing_status_breakdown' => collect([
                        ['status' => 'billed', 'label' => 'Billed', 'amount' => $lot->status_billed_amount, 'dr_count' => $lot->status_billed_dr_count],
                        ['status' => 'for_billing', 'label' => 'For Billing', 'amount' => $lot->status_for_billing_amount, 'dr_count' => $lot->status_for_billing_dr_count],
                        ['status' => 'pending_billing', 'label' => 'Pending Billing', 'amount' => $lot->status_pending_billing_amount, 'dr_count' => $lot->status_pending_billing_dr_count],
                    ])->map(function (array $status) use ($contractPrice): array {
                        $status['amount'] = number_format((float) $status['amount'], 2, '.', '');
                        $status['dr_count'] = (int) $status['dr_count'];
                        if ($status['status'] === 'for_billing') {
                            $status['percent_of_contract'] = $this->billingPercentage((float) $status['amount'], $contractPrice);
                        }

                        return $status;
                    })->all(),
                    'history' => $cycles->where('completed', true)->sortByDesc('completed_at')->values()->map(fn (array $cycle): array => $cycle + [
                        'not_billed_amount' => '0.00',
                        'not_billed_percent' => 0,
                    ])->all(),
                ];
            })->values()->all();
        });
    }

    /** @return array<int, array<string, mixed>> */
    public function lotBillingProgressForProject(int $projectId): array
    {
        return $this->lotBillingProgress([$projectId])->get($projectId, []);
    }

    private function billingPercentage(float $amountBilled, ?float $contractPrice): ?float
    {
        if ($contractPrice === null || $contractPrice <= 0) {
            return null;
        }

        return min(round(max($amountBilled, 0) / $contractPrice * 100, 2), 100);
    }

    private function isActiveProjectStatus(?string $status): bool
    {
        return ! in_array(strtolower(trim($status ?? '')), array_map('strtolower', self::INACTIVE_PROJECT_STATUSES), true);
    }

    /** @param array<string, mixed> $counts */
    private function deliveryProgress(array $counts): ?float
    {
        return $this->percentage($counts['completed_deliveries_count'], $counts['total_deliveries_count']);
    }

    private function percentage(int $completed, int $total): ?float
    {
        return $total > 0 ? round($completed / $total * 100, 2) : null;
    }

    /** @param array<string, mixed> $counts @return array<string, array<string, mixed>> */
    private function pipeline(array $counts): array
    {
        $totalSchools = (int) $counts['total_operational_schools_count'];
        $stockOutSchools = (int) $counts['stock_out_schools_count'];
        $deliveredSchools = (int) $counts['delivered_schools_count'];
        $billingSchools = (int) $counts['billing_schools_count'];
        $billedSchools = (int) $counts['billed_schools_count'];

        return [
            'dr' => $this->stage($totalSchools, $totalSchools, 'Schools') + [
                'label' => 'Schools', 'context' => 'Distinct schools with at least one valid DR; the workflow baseline',
                'source' => 'Distinct non-empty school_id values associated with valid project DRs',
                'remaining_count' => max(0, $totalSchools - $stockOutSchools),
                'remaining_total' => $totalSchools,
            ],
            'stock_out' => $this->stage($stockOutSchools, $totalSchools, 'Schools') + [
                'label' => 'Stock Out', 'context' => 'Distinct schools with at least one valid DR that has matching stock-out progress',
                'source' => 'Distinct school_id values linked to a qualifying stock-out DR',
                'pending_count' => max(0, $stockOutSchools - $deliveredSchools), 'pending_total' => $stockOutSchools,
            ],
            'delivered' => $this->stage($deliveredSchools, $totalSchools, 'Schools') + [
                'label' => 'Delivered', 'context' => 'Distinct schools with at least one completed valid DR',
                'source' => 'Distinct school_id values linked to a completed valid DR',
                'pending_count' => max(0, $deliveredSchools - $billingSchools), 'pending_total' => $deliveredSchools,
            ],
            'billing' => $this->stage($billingSchools, $totalSchools, 'Schools') + [
                'label' => 'Billing', 'context' => 'Distinct schools with at least one DR in billing / total project schools',
                'source' => 'Distinct school_id values linked to a DR with for_billing or billed status',
                'pending_count' => max(0, $billingSchools - $billedSchools), 'pending_total' => $billingSchools,
            ],
            'billed' => $this->stage($billedSchools, $billingSchools, 'Schools') + [
                'label' => 'Billed', 'context' => 'Current billed status; paid is shown separately in details',
                'source' => 'Distinct school_id values linked to a DR with billed status',
                'milestone_percent' => $this->percentage($billedSchools, $billingSchools),
            ],
            'delivery_billing' => $this->stage($counts['billed_deliveries_count'], $counts['delivery_billing_records_count'], 'DRs') + [
                'label' => 'Delivery billing', 'context' => 'Per-DR scanner workflow; independent from shared legacy billing groups',
                'source' => 'delivery_billing_records joined by delivery_id then grouped by exact project and DR; missing records are pending billing',
                'pending_billing' => $counts['pending_billing_deliveries_count'],
                'for_billing' => $counts['for_billing_deliveries_count'],
                'on_hold' => $counts['on_hold_deliveries_count'],
            ],
        ];
    }

    /** @return array{completed: int, total: int, percent: ?float, unit: string, available: bool} */
    private function stage(int $completed, int $total, string $unit): array
    {
        return ['completed' => $completed, 'total' => $total, 'percent' => $this->percentage($completed, $total), 'unit' => $unit, 'available' => true];
    }

    /** @param array<string, array<string, mixed>> $pipeline */
    private function operationalProgress(array $pipeline): ?float
    {
        $percentages = [$pipeline['stock_out']['percent'], $pipeline['delivered']['percent'], $pipeline['billing']['percent'], $pipeline['billed']['milestone_percent']];
        if (in_array(null, $percentages, true)) {
            return null;
        }

        return round(array_sum($percentages) / count($percentages), 2);
    }

    /** @param array<string, mixed> $project @return ?array{type: string, at: string, source: string} */
    private function lastActivity(array $project): ?array
    {
        $latest = null;
        foreach ([
            'last_dr_date' => ['DR recorded', 'deliveries.created_at'],
            'last_delivery_date' => ['Delivered', 'deliveries.delivered_date'],
            'last_accepted_date' => ['Accepted', 'deliveries.accepted_date'],
            'last_billing_date' => ['Billing recorded', 'billing_grouped.created_at'],
            'last_inventory_date' => ['Inventory activity', 'inventory_history.changed_at'],
        ] as $column => [$type, $source]) {
            if (($project[$column] ?? null) !== null && ($latest === null || strtotime($project[$column]) > strtotime($latest['at']))) {
                $latest = ['type' => $type, 'at' => $project[$column], 'source' => $source];
            }
        }

        return $latest;
    }

    /** @param array<string, array<string, mixed>> $pipeline @return list<string> */
    private function integrityFlags(array $pipeline): array
    {
        $flags = [];
        if ($pipeline['billed']['completed'] > $pipeline['billing']['completed']) {
            $flags[] = 'Billed records exceed records that entered billing.';
        }

        return $flags;
    }

    /** @return array<string, string> */
    public function definitions(): array
    {
        return [
            'pipeline' => 'Warehouse readiness is separate from Schools -> Stock Out -> Delivered -> Billing -> Billed. Operational stage counts are distinct schools with at least one valid DR that qualifies for each stage; each school is counted once per project. Stock Out uses qualifying DR package and inventory history, delivery uses completed DR receipts, and billing uses delivery billing records.',
            'stock_in' => 'SUM(new_qty - old_qty) for inventory_history.change_type = stock_in, grouped by item then project through item.project_id. Manual inventory insert deltas are reported separately as opening stock. Stock In does not require a DR link.',
            'stock_out' => 'Distinct valid project DRs with a current released package allocation and project-item stock-out history, plus billing-synced DRs recorded in inventory_history by exact project_id + DR number. Billing sync records item-level quantities and retains Stock Out progress after package statuses advance to delivered.',
            'warehouse_readiness' => 'Current stock is SUM(inventory.qty), exactly the balance used by Inventory and the scanner. History net is SUM(new_qty - old_qty), including insert/update adjustments; disagreements are flagged. Required item quantity is SUM(package_content.qty x deliveries.package_qty) over expected project DR allocations; non-positive content.qty uses 1, matching the scanner. Availability covers at most the required quantity of each item. Readiness = sum covered item quantities / sum required quantities x 100 within a single item unit; mixed units remain separate. Missing delivery package quantities make readiness unavailable. Warehouse inventory/history always use the whole project, while DR filters restrict delivery/billing.',
            'operational_progress' => 'Normalized school ratios, each weighted 25%: schools with a qualifying stock-out DR / schools with valid DRs; schools with a completed valid DR / schools with valid DRs; schools with a DR in for_billing or billed status / schools with valid DRs; schools with a billed DR / schools with a DR that entered billing. A school qualifies at a stage when any of its valid DRs qualifies. Warehouse readiness is not a completion stage. Zero denominators make overall progress unavailable. Delivery filters scope the delivery-backed stages and project-item history matches.',
            'pipeline_billed' => 'Billing stage counts distinct schools with a delivery_billing_records status of for_billing or billed, regardless of delivery completion. Billed counts the distinct schools with a billed DR among schools that entered billing.',
            'last_activity' => 'Latest recorded deliveries.created_at, delivered_date, accepted_date, billing_grouped.created_at or project inventory_history.changed_at. Billing recorded is the DR/group link date, not an invented billed-status update timestamp. Inventory activity is attributed via the existing item project relationship.',
            'deliveries' => 'Distinct exact DR receipts per project, rather than delivery rows. Receipt status is uniform expected package status, otherwise mixed; delivery row status is the fallback when no packages are defined.',
            'package_allocations' => 'Each delivery_id + package_id is one DR package allocation. Use delivery keystage when present, otherwise lot. Repeated package definitions across delivery records count as separate allocations. The newest package_status_id supplies the status if duplicate status rows exist; missing/null status is pending.',
            'delivery_progress' => 'Completed valid DR receipts / total valid DR receipts x 100. Zero receipts means unavailable. Excludes blank DR identifiers and receipts with cancelled, void, deleted or rejected delivery rows. Logistics performance uses the same receipt completion flag; unresolved or conflicting partners remain in project totals.',
            'completed_deliveries' => 'Receipts whose expected allocations are all delivered or accepted, including mixed delivered/accepted receipts. Without package definitions, all receipt delivery rows must be delivered or accepted.',
            'billing_progress' => '(Billed + paid recorded billing groups) / all recorded billing groups matching exact DR receipts x 100. Paid is a later stage than billed; no groups means unavailable.',
            'lot_billing_progress' => 'Per-lot cycles use the existing delivery billing ledger. Only delivery_billing_records with status billed contribute billing_amount; encoding or marking a record for_billing does not. A billing batch closes when billing_batches.status is billed, and completed batch/invoice cycles remain in history. Current-cycle percentage is billed allocation / lot contract_price, capped at 100%; zero or unset contract price is N/A. The status breakdown sums item.price x package_content.qty x delivery package_qty from each lot-assigned delivery allocation and groups each exact project + lot + DR once; billed, for_billing, on_hold, and pending_billing are mutually exclusive. Shared invoice totals are excluded.',
            'year' => 'Scheduled delivery_date year, consistent with delivery tracking. Location and delivery-status filters restrict the receipts and their allocations counted.',
            'active_projects' => 'Excludes Delivered, For Billing, For Collection, Collected, Cancelled and Dropped projects. Completed is labelled Awarded in the existing project editor and remains active. Set active_only=0 to include all projects.',
            'last_delivery_date' => 'Latest recorded delivered_date in the filtered delivery rows; absent dates remain null.',
        ];
    }
}
