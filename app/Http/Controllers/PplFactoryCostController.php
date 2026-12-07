<?php

namespace App\Http\Controllers;

use App\Models\PplForm;
use App\Models\ProjectInformation;
use App\Services\DashboardService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PplFactoryCostController extends Controller
{
    public function index(Request $request, DashboardService $dashboards): View
    {
        Gate::authorize('viewAny', ProjectInformation::class);
        $company = $dashboards->currentCompany($request->user(), $request->session());
        abort_unless($company?->code === 'MMC', 403);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', Rule::in(['10', '25', '50'])],
        ]);
        $companyId = (int) $company->company_id;
        $forms = PplForm::query()
            ->where('company_id', $companyId)
            ->withCount(['factoryCostLines as factory_cost_lines_count' => fn ($lines) => $lines->where('company_id', $companyId)])
            ->when(isset($filters['search']) && trim($filters['search']) !== '', function ($query) use ($filters): void {
                $search = trim($filters['search']);
                $query->where(function ($matches) use ($search): void {
                    $matches->where('project_code', 'like', '%'.$search.'%')
                        ->orWhere('project_title', 'like', '%'.$search.'%')
                        ->orWhere('lot_number', 'like', '%'.$search.'%')
                        ->orWhere('region', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('project_title')
            ->orderBy('lot_number');
        $perPage = (int) ($filters['per_page'] ?? 25);
        $projectLots = $forms->paginate($perPage)->withQueryString();

        return view('finance.ppl_management.factory_costs', [
            'projectLots' => $projectLots,
            'filters' => $filters,
        ]);
    }
}
