<?php

namespace App\Http\Controllers;

use App\Models\PplFactoryCostLine;
use App\Models\ProjectInformation;
use App\Services\DashboardService;
use App\Services\PplFactoryCostService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PplFactoryCostController extends Controller
{
    public function index(Request $request, DashboardService $dashboards, PplFactoryCostService $factoryCosts): View
    {
        Gate::authorize('viewAny', ProjectInformation::class);
        $company = $dashboards->currentCompany($request->user(), $request->session());
        abort_unless($company?->code === 'MMC', 403);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'cost_type' => ['nullable', Rule::in(['quote', 'actual'])],
            'per_page' => ['nullable', Rule::in(['10', '25', '50'])],
        ]);
        $companyId = (int) $company->company_id;
        $lines = PplFactoryCostLine::query()
            ->where('company_id', $companyId)
            ->whereHas('pplForm', fn ($forms) => $forms->where('company_id', $companyId))
            ->with('pplForm:id,project_code,project_title,lot_number,region')
            ->when(isset($filters['cost_type']), fn ($query) => $query->where('cost_type', $filters['cost_type']))
            ->when(isset($filters['search']) && trim($filters['search']) !== '', function ($query) use ($filters, $companyId): void {
                $search = trim($filters['search']);
                $query->where(function ($matches) use ($search, $companyId): void {
                    $matches->where('item_code', 'like', '%'.$search.'%')
                        ->orWhere('description', 'like', '%'.$search.'%')
                        ->orWhere('supplier_name', 'like', '%'.$search.'%')
                        ->orWhere('source_reference', 'like', '%'.$search.'%')
                        ->orWhereHas('pplForm', fn ($forms) => $forms
                            ->where('company_id', $companyId)
                            ->where(function ($projectMatches) use ($search): void {
                                $projectMatches->where('project_code', 'like', '%'.$search.'%')
                                    ->orWhere('project_title', 'like', '%'.$search.'%')
                                    ->orWhere('lot_number', 'like', '%'.$search.'%');
                            }));
                });
            });

        $totals = $factoryCosts->totals((clone $lines)->reorder()->lazyById(500));
        $perPage = (int) ($filters['per_page'] ?? 25);
        $factoryCostLines = $lines->latest('id')->paginate($perPage)->withQueryString();

        return view('finance.ppl_management.factory_costs', [
            'factoryCostLines' => $factoryCostLines,
            'totals' => $totals,
            'filters' => $filters,
        ]);
    }
}
