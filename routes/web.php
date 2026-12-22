<?php

use App\Http\Controllers\Accounting_DashboardController;
use App\Http\Controllers\Accounting_LiquidationController;
use App\Http\Controllers\AccountingWorkspaceController;
use App\Http\Controllers\ActionCrawlerController;
use App\Http\Controllers\Admin\AdminControlCenterController;
use App\Http\Controllers\Admin\AiConfigurationController;
use App\Http\Controllers\Admin\GoogleSheetsSettingsController;
use App\Http\Controllers\AiLiquidationAttachmentController;
use App\Http\Controllers\AiQuotationController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\BiddingController;
use App\Http\Controllers\BiddingDocumentController;
use App\Http\Controllers\BiddingFolderController;
use App\Http\Controllers\BiddingSchoolController;
use App\Http\Controllers\BillingBatchController;
use App\Http\Controllers\BillingDashboardController;
use App\Http\Controllers\BillingPreparationController;
use App\Http\Controllers\BillingRecordController;
use App\Http\Controllers\BillingScannerController;
use App\Http\Controllers\BudgetRequestController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\DashboardLaunchController;
use App\Http\Controllers\DeliveryAuditTrailController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\DeliveryMonitoringController;
use App\Http\Controllers\DeliveryReceiveController;
use App\Http\Controllers\DeliveryReturnController;
use App\Http\Controllers\DuplicateDrCleanupController;
use App\Http\Controllers\EntryController;
use App\Http\Controllers\Finance_Item;
use App\Http\Controllers\HrAttendanceAnalyticsController;
use App\Http\Controllers\HrAttendanceCaseController;
use App\Http\Controllers\HrComplianceReportController;
use App\Http\Controllers\HrEmployeeController;
use App\Http\Controllers\HrHolidayController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\ItemManagementImportController;
use App\Http\Controllers\ITinventoryController;
use App\Http\Controllers\LiquidationController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\LogisticsChannelController;
use App\Http\Controllers\MIAppController;
use App\Http\Controllers\MIApprovalController;
use App\Http\Controllers\MIForexRateController;
use App\Http\Controllers\MIProductImageDraftController;
use App\Http\Controllers\MIProductPriceComparisonController;
use App\Http\Controllers\MIProductVariantInventoryController;
use App\Http\Controllers\MmcAttendanceController;
use App\Http\Controllers\MmcBiometricConnectionController;
use App\Http\Controllers\MmcHrController;
use App\Http\Controllers\MmcPlatformIntegrationController;
use App\Http\Controllers\MmcPlatformMasterlistController;
use App\Http\Controllers\MmcPplManagementController;
use App\Http\Controllers\MmcPplWorkbookImportController;
use App\Http\Controllers\OperationsLifecycleController;
use App\Http\Controllers\PplFormController;
use App\Http\Controllers\ProductScanController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectDashboardController;
use App\Http\Controllers\ProjectFinancialPlanController;
use App\Http\Controllers\ProjectItemController;
use App\Http\Controllers\ProjectItemsImportController;
use App\Http\Controllers\ProjectKeystageController;
use App\Http\Controllers\ProjectLotController;
use App\Http\Controllers\ProjectPackageController;
use App\Http\Controllers\ProjectPackagesImportController;
use App\Http\Controllers\ProjectSchoolImportController;
use App\Http\Controllers\PublicProductController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\RoleAccessPermissionController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SchoolController;
use App\Http\Controllers\SchoolImportController;
use App\Http\Controllers\SchoolManagementImportController;
use App\Http\Controllers\TikTokController;
use App\Http\Controllers\TravelLiquidationController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\Warehouse\WarehouseInventoryController;
use App\Http\Middleware\ProfileProjectDashboard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;

/*
|--------------------------------------------------------------------------
| PUBLIC ROUTE
|--------------------------------------------------------------------------
*/
Route::get('/', function () {
    return view('welcome');
})->name('welcome');

/*
|--------------------------------------------------------------------------
| AUTH ROUTES
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'active.user'])->group(function () {
    Route::get('/assistant', [AssistantController::class, 'workspace'])->name('assistant.workspace');
    Route::get('/assistant/capabilities', [AssistantController::class, 'capabilities'])->middleware('throttle:ai-assistant')->name('assistant.capabilities');
    Route::get('/assistant/conversations', [AssistantController::class, 'conversations'])->middleware('throttle:ai-assistant')->name('assistant.conversations.index');
    Route::post('/assistant/conversations', [AssistantController::class, 'createConversation'])->middleware('throttle:ai-assistant')->name('assistant.conversations.store');
    Route::get('/assistant/conversations/{conversation}', [AssistantController::class, 'showConversation'])->middleware('throttle:ai-assistant')->name('assistant.conversations.show');
    Route::delete('/assistant/conversations/{conversation}', [AssistantController::class, 'deleteConversation'])->middleware('throttle:ai-assistant')->name('assistant.conversations.destroy');
    Route::post('/assistant/conversations/{conversation}/messages', [AssistantController::class, 'stream'])->middleware('throttle:ai-assistant')->name('assistant.messages.stream');
    Route::post('/assistant/conversations/{conversation}/liquidation-workbook', [AiLiquidationAttachmentController::class, 'upload'])->middleware('throttle:ai-assistant')->name('assistant.liquidation.attach');
    Route::post('/assistant/liquidation-workbooks/{attachment}/fill', [AiLiquidationAttachmentController::class, 'fill'])->whereNumber('attachment')->middleware('throttle:ai-assistant')->name('assistant.liquidation.fill');
    Route::delete('/assistant/liquidation-workbooks/{attachment}', [AiLiquidationAttachmentController::class, 'destroy'])->whereNumber('attachment')->middleware('throttle:ai-assistant')->name('assistant.liquidation.destroy');
    Route::get('/assistant/mi-products/search', [AiQuotationController::class, 'products'])->middleware('throttle:ai-assistant')->name('assistant.quotations.products');
    Route::prefix('/assistant/conversations/{conversation}/quotation')->name('assistant.quotations.')->middleware('throttle:ai-assistant')->group(function (): void {
        Route::get('/', [AiQuotationController::class, 'show'])->name('show');
        Route::post('/', [AiQuotationController::class, 'start'])->name('start');
        Route::post('/preview', [AiQuotationController::class, 'preview'])->name('preview');
        Route::post('/confirm', [AiQuotationController::class, 'confirm'])->name('confirm');
        Route::delete('/', [AiQuotationController::class, 'cancel'])->name('cancel');
    });
    Route::get('/assistant/quotations/{quotation}/print', [AiQuotationController::class, 'print'])->middleware('throttle:ai-assistant')->name('assistant.quotations.print');

    Route::get('/dashboard/launch', DashboardLaunchController::class)->name('dashboard.launch');

    Route::get('/deliveries/monitoring', [DeliveryMonitoringController::class, 'index'])
        ->middleware(['company.context:MMC', 'role:user,Administrator'])
        ->name('deliveries.monitoring');
    Route::get('/deliveries/returns', [DeliveryReturnController::class, 'page'])
        ->middleware(['company.context:MMC', 'role:user,Administrator'])
        ->name('deliveries.return-monitoring');
    Route::get('/integrations/mmc-platform/masterlist', [MmcPlatformMasterlistController::class, 'index'])
        ->middleware(['company.context:MMC', 'role:user,Administrator'])
        ->name('integrations.mmc-platform.masterlist');
    Route::get('/integrations/mmc-platform/masterlist/received-docs', [MmcPlatformMasterlistController::class, 'exportReceivedDocs'])
        ->middleware(['company.context:MMC', 'role:user,Administrator'])
        ->name('integrations.mmc-platform.masterlist.received-docs');
    Route::post('/integrations/mmc-platform/masterlist/returned-to-office-at', [MmcPlatformMasterlistController::class, 'updateReturnedToOfficeAt'])
        ->middleware(['company.context:MMC', 'role:user,Administrator'])
        ->name('integrations.mmc-platform.masterlist.returned-to-office-at');
    Route::post('/integrations/mmc-platform/masterlist/receipt-details', [MmcPlatformMasterlistController::class, 'updateReceiptDetails'])
        ->middleware(['company.context:MMC', 'role:user,Administrator'])
        ->name('integrations.mmc-platform.masterlist.receipt-details');
    Route::post('/integrations/mmc-platform/masterlist/sync-delivered', [MmcPlatformMasterlistController::class, 'syncDeliveredToDeliveryDatabase'])
        ->middleware(['company.context:MMC', 'role:user,Administrator', 'throttle:3,1,mmc-platform-delivery-sync:'])
        ->name('integrations.mmc-platform.masterlist.sync-delivered');
    Route::post('/integrations/mmc-platform/masterlist/sync', [MmcPlatformMasterlistController::class, 'sync'])
        ->middleware(['company.context:MMC', 'role:user,Administrator', 'throttle:3,1,mmc-platform-sync:'])
        ->name('integrations.mmc-platform.masterlist.sync');
    Route::get('/deliveries/audit-trail', [DeliveryAuditTrailController::class, 'index'])
        ->middleware(['company.context:MMC', 'permission:delivery.audit.view'])
        ->name('delivery-audit-trail.index');
    Route::get('/deliveries/audit-trail/{event}', [DeliveryAuditTrailController::class, 'show'])
        ->whereNumber('event')
        ->middleware(['company.context:MMC', 'permission:delivery.audit.view'])
        ->name('delivery-audit-trail.show');
    Route::post('/deliveries/audit-trail/corrections', [DeliveryAuditTrailController::class, 'correction'])
        ->middleware(['company.context:MMC', 'permission:delivery.audit.correct'])
        ->name('delivery-audit-trail.corrections.store');
    Route::get('/deliveries/duplicate-cleanup', [DuplicateDrCleanupController::class, 'index'])
        ->middleware(['company.context:MMC', 'role:user,Administrator'])
        ->name('deliveries.duplicate-cleanup');
    Route::get('/deliveries/duplicate-cleanup/export', [DuplicateDrCleanupController::class, 'export'])
        ->middleware(['company.context:MMC', 'role:user,Administrator'])
        ->name('deliveries.duplicate-cleanup.export');
    Route::post('/deliveries/duplicate-cleanup/resolve', [DuplicateDrCleanupController::class, 'resolve'])
        ->middleware(['company.context:MMC', 'role:user,Administrator'])
        ->name('deliveries.duplicate-cleanup.resolve');
    Route::get('/deliveries/monitoring/logistics', [DeliveryMonitoringController::class, 'logistics'])
        ->middleware(['company.context:MMC', 'role:user,Administrator'])
        ->name('deliveries.monitoring.logistics');
    Route::get('/deliveries/monitoring/locations', [DeliveryMonitoringController::class, 'locations'])
        ->middleware(['company.context:MMC', 'role:user,Administrator'])
        ->name('deliveries.monitoring.locations');
    Route::get('/deliveries/monitoring/options', [DeliveryMonitoringController::class, 'options'])
        ->middleware(['company.context:MMC', 'role:user,Administrator'])
        ->name('deliveries.monitoring.options');
    Route::get('/deliveries/monitoring/{project}/details', [DeliveryMonitoringController::class, 'details'])
        ->whereNumber('project')
        ->middleware(['company.context:MMC', 'role:user,Administrator'])
        ->name('deliveries.monitoring.details');
    Route::get('/deliveries/monitoring/{project}/returns', [DeliveryReturnController::class, 'index'])
        ->whereNumber('project')
        ->middleware(['company.context:MMC', 'role:user,Administrator'])
        ->name('deliveries.monitoring.returns');
    Route::post('/deliveries/monitoring/{project}/returns', [DeliveryReturnController::class, 'store'])
        ->whereNumber('project')
        ->middleware(['company.context:MMC', 'role:user,Administrator'])
        ->name('deliveries.monitoring.returns.store');
    Route::patch('/deliveries/monitoring/{project}/returns/{return}', [DeliveryReturnController::class, 'update'])
        ->whereNumber('project')
        ->whereNumber('return')
        ->middleware(['company.context:MMC', 'role:user,Administrator'])
        ->name('deliveries.monitoring.returns.update');
    Route::get('/deliveries/monitoring/{project}/billing', [DeliveryMonitoringController::class, 'lotBilling'])
        ->whereNumber('project')
        ->middleware(['company.context:MMC', 'role:user,Administrator'])
        ->name('deliveries.monitoring.billing');
    Route::post('/deliveries/monitoring/{project}/sync-billing', [DeliveryMonitoringController::class, 'syncBilling'])
        ->whereNumber('project')
        ->middleware(['company.context:MMC', 'role:user,Administrator'])
        ->name('deliveries.monitoring.sync-billing');
    Route::post('/deliveries/monitoring/{project}/sync-spreadsheet', [DeliveryMonitoringController::class, 'syncSpreadsheet'])
        ->whereNumber('project')
        ->middleware(['company.context:MMC', 'role:user,Administrator'])
        ->name('deliveries.monitoring.sync-spreadsheet');
    Route::get('/deliveries/monitoring/{project}/sync-spreadsheet/schools', [DeliveryMonitoringController::class, 'spreadsheetSyncSchools'])
        ->whereNumber('project')
        ->middleware(['company.context:MMC', 'role:user,Administrator'])
        ->name('deliveries.monitoring.sync-spreadsheet.schools');
    Route::get('/deliveries/monitoring/{project}/sync-billing/{run}', [DeliveryMonitoringController::class, 'syncBillingStatus'])
        ->whereNumber('project')
        ->whereNumber('run')
        ->middleware(['company.context:MMC', 'role:user,Administrator'])
        ->name('deliveries.monitoring.sync-billing.status');
    Route::get('/site-maintenance', function () {
        return view('site.maintenance');
    })->name('site.maintenance');
    // Company selection after login
    Route::get('/company/select', [CompanyController::class, 'select'])
        ->name('company.select');

    Route::post('/company/select', [CompanyController::class, 'selectStore'])
        ->name('company.select.store');

    // Switch company from dashboard
    Route::post('/company/switch', [CompanyController::class, 'switch'])
        ->name('company.switch');
    /*
    |--------------------------------------------------------------------------
    | ADMIN ROUTES
    |--------------------------------------------------------------------------
    */
    Route::middleware(['role:user'])->group(function () {

        Route::middleware(['company.context:MMC'])->prefix('logistics-channel')->name('logistics-channel.')->group(function () {
            Route::get('/', [LogisticsChannelController::class, 'index'])->name('index');
            Route::post('/integrations', [LogisticsChannelController::class, 'store'])->middleware('throttle:20,1')->name('integrations.store');
            Route::patch('/integrations/{integration}', [LogisticsChannelController::class, 'update'])->middleware('throttle:20,1')->name('integrations.update');
            Route::post('/integrations/{integration}/rotate', [LogisticsChannelController::class, 'rotate'])->middleware('throttle:10,1')->name('integrations.rotate');
            Route::post('/integrations/{integration}/credentials/{credential}/revoke', [LogisticsChannelController::class, 'revoke'])->middleware('throttle:10,1')->name('integrations.credentials.revoke');
            Route::post('/integrations/adopt-environment', [LogisticsChannelController::class, 'adopt'])->middleware('throttle:5,1')->name('integrations.adopt');
            Route::get('/schools', [LogisticsChannelController::class, 'schools'])->name('schools');
            Route::get('/regions', [LogisticsChannelController::class, 'regions'])->name('regions');
            Route::post('/events/{event}/retry', [LogisticsChannelController::class, 'retryEvent'])->whereNumber('event')->middleware('throttle:10,1')->name('events.retry');
        });

    });
    Route::middleware(['company.context:MMC', 'role:user'])->group(function (): void {
        Route::get('/integrations/mmc-platform', [MmcPlatformIntegrationController::class, 'index'])
            ->name('integrations.mmc-platform.index');
        Route::post('/integrations/mmc-platform', [MmcPlatformIntegrationController::class, 'store'])
            ->name('integrations.mmc-platform.store');
        Route::post('/integrations/mmc-platform/test-connection', [MmcPlatformIntegrationController::class, 'testConnection'])
            ->middleware('throttle:5,1,mmc-platform-test-connection:')
            ->name('integrations.mmc-platform.test-connection');
        Route::get('/integrations/mmc-platform/programs', [MmcPlatformIntegrationController::class, 'programs'])
            ->middleware('throttle:10,1,mmc-platform-programs:')
            ->name('integrations.mmc-platform.programs');
        Route::get('/integrations/mmc-platform/connection-check', [MmcPlatformIntegrationController::class, 'checkConfiguredConnection'])
            ->middleware('throttle:5,1,mmc-platform-connection-check:')
            ->name('integrations.mmc-platform.connection-check');
        Route::post('/integrations/mmc-platform/preview-data', [MmcPlatformIntegrationController::class, 'previewData'])
            ->middleware('throttle:10,1,mmc-platform-preview:')
            ->name('integrations.mmc-platform.preview-data');
        Route::post('/integrations/mmc-platform/sync', [MmcPlatformIntegrationController::class, 'syncProject'])
            ->middleware('throttle:3,1,mmc-platform-sync:')
            ->name('integrations.mmc-platform.sync');
        Route::get('/integrations/mmc-platform/sync/{syncId}', [MmcPlatformIntegrationController::class, 'syncStatus'])
            ->whereUuid('syncId')
            ->name('integrations.mmc-platform.sync-status');
    });

    Route::middleware(['role:Administrator'])->group(function () {
        Route::middleware(['can:ai.settings.manage'])->prefix('admin/settings/ai')->name('admin.ai-configuration.')->group(function () {
            Route::get('/', [AiConfigurationController::class, 'index'])->name('index');
            Route::post('/', [AiConfigurationController::class, 'store'])->name('store');
            Route::delete('/key', [AiConfigurationController::class, 'removeKey'])->name('key.destroy');
            Route::post('/test-connection', [AiConfigurationController::class, 'testConnection'])
                ->middleware('throttle:ai-configuration-test')->name('test-connection');
        });

        Route::post('/users', [UserController::class, 'store'])
            ->name('users.store');

        Route::delete('/users/{user}', [UserController::class, 'destroy'])
            ->name('users.destroy');
        /*
            |--------------------------------------------------------------------------
            | ADMIN DASHBOARD
            |--------------------------------------------------------------------------
            */

        Route::get('/admin/dashboard', [AdminControlCenterController::class, 'dashboard'])->name('admin.dashboard');
        Route::get('/admin/ai-management', [AdminControlCenterController::class, 'aiOverview'])->name('admin.ai-management.index');
        Route::get('/admin/access/permissions', [AdminControlCenterController::class, 'permissionMatrix'])->name('admin.access.permissions.index');
        Route::get('/admin/access/ai-permissions', [AdminControlCenterController::class, 'aiPermissionMatrix'])->name('admin.access.permissions.ai');
        Route::patch('/admin/access/ai-permissions/configure', [AdminControlCenterController::class, 'configureAiPermission'])->name('admin.access.permissions.ai.configure');
        Route::post('/admin/access/ai-permissions/register', [AdminControlCenterController::class, 'registerAiPermission'])->name('admin.access.permissions.ai.register');
        Route::patch('/admin/access/permissions', [AdminControlCenterController::class, 'updatePermissionMatrix'])->name('admin.access.permissions.update');
        Route::get('/admin/access/review', [AdminControlCenterController::class, 'accessReview'])->name('admin.access.review');
        Route::get('/admin/audit', [AdminControlCenterController::class, 'auditLog'])->name('admin.audit.index');

        /*
        |--------------------------------------------------------------------------
        | ROLE ACCESS MANAGEMENT
        |--------------------------------------------------------------------------
        */

        Route::get('/roleaccess', [
            RoleAccessPermissionController::class,
            'edit',
        ])->name('roleaccess.index');

        Route::patch('/roleaccess/update', [
            RoleAccessPermissionController::class,
            'update',
        ])->name('roleaccess.update');

        Route::delete('/roleaccess', [RoleAccessPermissionController::class, 'destroy'])->name('roleaccess.destroy');

        Route::get('/companies', [CompanyController::class, 'index'])->name('companies.index');
        Route::get('/companies/create', [CompanyController::class, 'create'])->name('companies.create');
        Route::post('/companies', [CompanyController::class, 'store'])->name('companies.store');
        Route::get('/companies/{company}/edit', [CompanyController::class, 'edit'])->name('companies.edit');
        Route::put('/companies/{company}', [CompanyController::class, 'update'])->name('companies.update');
        Route::delete('/companies/{company}', [CompanyController::class, 'destroy'])->name('companies.destroy');
        // Role Management
        Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
        Route::get('/roles/create', [RoleController::class, 'create'])->name('roles.create');
        Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
        Route::get('/roles/{role}/edit', [RoleController::class, 'edit'])->name('roles.edit');
        Route::put('/roles/{role}', [RoleController::class, 'update'])->name('roles.update');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');

        Route::post('/users/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
    });
    /*
        |--------------------------------------------------------------------------
        | PROJECTS
        |--------------------------------------------------------------------------
    */
    Route::middleware([
        'auth',
        'company.context:MMC',
        'role:user',
    ])->group(function () {

        Route::get('/projects/dashboard', [ProjectDashboardController::class, 'index'])
            ->middleware(ProfileProjectDashboard::class)
            ->name('projects.dashboard');
        Route::post('/projects/dashboards', [ProjectDashboardController::class, 'storeDashboard'])
            ->name('projects.dashboards.store');
        Route::patch('/projects/dashboards/{dashboard}', [ProjectDashboardController::class, 'updateDashboard'])
            ->whereNumber('dashboard')->name('projects.dashboards.update');
        Route::delete('/projects/dashboards/{dashboard}', [ProjectDashboardController::class, 'destroyDashboard'])
            ->whereNumber('dashboard')->name('projects.dashboards.destroy');

        Route::get('/projects/reports-analytics', [ProjectDashboardController::class, 'reportsAnalytics'])
            ->name('projects.reports.analytics');
        Route::get('/projects/reports-analytics/data', [ProjectDashboardController::class, 'reportsAnalyticsData'])
            ->name('projects.reports.analytics.data');
        Route::patch('/projects/reports-analytics/dates', [ProjectDashboardController::class, 'updateReportDate'])
            ->name('projects.reports.analytics.dates.update');

        Route::get('/operations/lifecycle', [OperationsLifecycleController::class, 'index'])
            ->name('operations.lifecycle.index');
        Route::get('/operations/lifecycle/reconcile', [OperationsLifecycleController::class, 'reconcile'])
            ->name('operations.lifecycle.reconcile');
        Route::post('/operations/lifecycle/reconcile', [OperationsLifecycleController::class, 'confirmSourceLink'])
            ->name('operations.lifecycle.reconcile.confirm');
        Route::post('/operations/lifecycle', [OperationsLifecycleController::class, 'store'])
            ->name('operations.lifecycle.store');
        Route::get('/operations/lifecycle/{track}', [OperationsLifecycleController::class, 'show'])
            ->whereNumber('track')->name('operations.lifecycle.show');
        Route::patch('/operations/lifecycle/{track}', [OperationsLifecycleController::class, 'update'])
            ->whereNumber('track')->name('operations.lifecycle.update');
        Route::post('/operations/lifecycle/{track}/verify-noa', [OperationsLifecycleController::class, 'verifyNoa'])
            ->whereNumber('track')->name('operations.lifecycle.verify-noa');
        Route::post('/operations/lifecycle/{track}/verify-ntp', [OperationsLifecycleController::class, 'verifyNtp'])
            ->whereNumber('track')->name('operations.lifecycle.verify-ntp');
        Route::post('/operations/lifecycle/{track}/tasks', [OperationsLifecycleController::class, 'storeTask'])
            ->whereNumber('track')->name('operations.lifecycle.tasks.store');
        Route::patch('/operations/lifecycle/{track}/tasks/{task}', [OperationsLifecycleController::class, 'updateTask'])
            ->whereNumber('track')->whereNumber('task')->name('operations.lifecycle.tasks.update');

        Route::get('/projects/{project}/deliveries', [DeliveryController::class, 'index'])
            ->name('deliveries.index');

        Route::get('/projects', [ProjectController::class, 'index'])
            ->name('projects.index');
        Route::get('/projects/billing-project-options', [ProjectController::class, 'billingProjectOptions'])
            ->middleware('throttle:60,1')->name('projects.billing-project-options');

        Route::post('/projects', [ProjectController::class, 'store'])
            ->name('projects.store');

        Route::get('/projects/{project:project_id}/edit', [ProjectController::class, 'edit'])
            ->name('projects.edit');

        Route::put('/projects/{project:project_id}', [ProjectController::class, 'update'])
            ->name('projects.update');

        Route::delete('/projects/{project:project_id}', [ProjectController::class, 'destroy'])
            ->name('projects.destroy');
        Route::post('/deliveries/qr-generate', [DeliveryController::class, 'generate']);

        Route::post('/projects/filter', [ProjectController::class, 'filter'])
            ->name('projects.filter');
        Route::get('/projects/{project:project_id}/schools-data', [ProjectController::class, 'schoolsData'])->name('projects.schools-data');
        Route::post('/projects/{project:project_id}/schools/import/preview', [ProjectSchoolImportController::class, 'preview'])->middleware('throttle:10,1')->name('projects.schools-import.preview');
        Route::post('/projects/{project:project_id}/schools/import/attach', [ProjectSchoolImportController::class, 'attach'])->middleware('throttle:20,1')->name('projects.schools-import.attach');
        Route::get('/projects/{project:project_id}/items-data', [ProjectController::class, 'itemsData'])->name('projects.items-data');
        Route::get('/projects/{project:project_id}/packages-data', [ProjectController::class, 'packagesData'])->name('projects.packages-data');
        Route::get('/projects/{project:project_id}/lots-data', [ProjectController::class, 'lotsData'])->name('projects.lots-data');
        Route::put('/projects/{project:project_id}/lots/{lotId}/contract-price', [ProjectController::class, 'updateLotContractPrice'])
            ->whereNumber('lotId')->name('projects.lots.contract-price');
        Route::get('/projects/{project:project_id}/keystages-data', [ProjectController::class, 'keystagesData'])->name('projects.keystages-data');
        Route::post('/projects/{project:project_id}/keystages', [ProjectKeystageController::class, 'store'])
            ->middleware(['company.context:MMC', 'role:user,finance'])->name('projects.keystages.store');
        Route::post('/projects/{project:project_id}/keystages/scan', [ProjectKeystageController::class, 'scan'])
            ->middleware(['company.context:MMC', 'role:user,finance', 'throttle:10,1'])->name('projects.keystages.scan');
        Route::put('/projects/{project:project_id}/keystages/{keystage}', [ProjectController::class, 'updateKeystage'])
            ->whereNumber('keystage')->name('projects.keystages.update');
        Route::delete('/projects/{project:project_id}/keystages/{keystage}', [ProjectController::class, 'destroyKeystage'])
            ->whereNumber('keystage')->name('projects.keystages.destroy');
        Route::get('/projects/{project:project_id}/detail-options', [ProjectController::class, 'detailOptions'])->name('projects.detail-options');
        /*
            |--------------------------------------------------------------------------
            | Allocation List Import
            |--------------------------------------------------------------------------
        */

        Route::get('/schools/import', [SchoolManagementImportController::class, 'index'])->name('schools.import');
        Route::post('/schools/import/preview', [SchoolManagementImportController::class, 'preview'])->middleware('throttle:10,1')->name('schools.import.preview');
        Route::post('/schools/import/confirm', [SchoolManagementImportController::class, 'confirm'])->middleware('throttle:10,1')->name('schools.import.confirm');
        Route::get('/schools/template', [SchoolManagementImportController::class, 'template'])->name('schools.template');
        Route::get('/schools/view/{school}', [SchoolController::class, 'show'])->where('school', '.+')->name('schools.show');
        Route::get('/schools/edit/{school}', [SchoolController::class, 'edit'])->where('school', '.+')->name('schools.edit');
        Route::match(['put', 'patch'], '/schools/record/{school}', [SchoolController::class, 'update'])->where('school', '.+')->name('schools.update');
        Route::resource('schools', SchoolController::class)->only(['index', 'create', 'store']);

        Route::get('/school/import', [SchoolImportController::class, 'index'])->name('school.index');
        Route::post('/school/preview', [SchoolImportController::class, 'preview'])->name('school.preview');
        Route::post('/school/save', [SchoolImportController::class, 'import'])->name('school.import');
        Route::get('/test-python', [SchoolImportController::class, 'testPython']);
        Route::get('/extract-schools', [SchoolImportController::class, 'extractSchools']);
        /*
            |--------------------------------------------------------------------------
            | ITEMS
            |--------------------------------------------------------------------------
        */
        Route::get('/items/import', [ItemManagementImportController::class, 'index'])->name('catalog-items.import');
        Route::post('/items/import/preview', [ItemManagementImportController::class, 'preview'])
            ->middleware('throttle:10,1')->name('catalog-items.import.preview');
        Route::post('/items/import/confirm', [ItemManagementImportController::class, 'confirm'])
            ->middleware('throttle:10,1')->name('catalog-items.import.confirm');
        Route::get('/items/template', [ItemManagementImportController::class, 'template'])->name('catalog-items.template');
        Route::get('/items', [ItemController::class, 'index'])->name('catalog-items.index');
        Route::get('/items/create', [ItemController::class, 'create'])->name('catalog-items.create');
        Route::post('/items', [ItemController::class, 'store'])->name('catalog-items.store');
        Route::get('/items/{item}/edit', [ItemController::class, 'edit'])->whereNumber('item')->name('catalog-items.edit');
        Route::match(['put', 'patch'], '/items/{item}', [ItemController::class, 'update'])->whereNumber('item')->name('catalog-items.update');
        Route::get('/items/{item}', [ItemController::class, 'show'])->whereNumber('item')->name('catalog-items.show');
        /*
            |--------------------------------------------------------------------------
            | DELIVERIES
            |--------------------------------------------------------------------------
        */
        Route::get('/scan/{id}', [DeliveryController::class, 'scan'])->name('scan.page');
        Route::get('/entry/{id}/{delivery_id}', [EntryController::class, 'show'])
            ->name('entry.show');

        Route::get('/deliveries/tracking', [DeliveryController::class, 'index'])
            ->name('deliveries.tracking');

        Route::post('/deliveries/tracking/export', [DeliveryController::class, 'exportTracking'])
            ->name('deliveries.tracking.export');

        Route::get('/deliveries/pdf', [DeliveryController::class, 'generate'])
            ->name('deliveries.pdf');

        Route::get('/api/lots', function (Request $request) {
            return DB::table('lot')
                ->where('project_id', $request->project)
                ->select('lot_id', 'lot_name')
                ->orderBy('lot_name')
                ->get();
        });

        Route::get('/deliveries/batch-qr', [DeliveryController::class, 'batchQr'])
            ->name('deliveries.batch-qr');
        Route::post('/deliveries/labels', [DeliveryController::class, 'generateLabels'])
            ->name('deliveries.labels');

        Route::get('/filter/lots', [DeliveryController::class, 'getLots']);
        Route::get('/filter/regions', [DeliveryController::class, 'getRegions']);
        Route::get('/filter/divisions', [DeliveryController::class, 'getDivisions']);
        Route::get('/filter/municipalities', [DeliveryController::class, 'getMunicipalities']);
        /*
            |--------------------------------------------------------------------------
            | INVENTORIES
            |--------------------------------------------------------------------------
        */
        Route::get('/inventories/create', [InventoryController::class, 'create'])
            ->name('inventory.create');
        Route::get('/operation_inventories', [InventoryController::class, 'operation_index'])
            ->name('operation_inventory.index');
        Route::get('/inventories', [InventoryController::class, 'index'])
            ->name('inventory.index');
        Route::get('/inventories/{inventory}/edit', [InventoryController::class, 'edit'])
            ->name('inventory.edit');
        Route::put('/inventories/{inventory}', [InventoryController::class, 'update'])
            ->name('inventory.update');
        Route::get('/inventories/{inventory}/show', [InventoryController::class, 'show'])
            ->name('inventory.show');
        Route::get('/inventory-summary', [InventoryController::class, 'summary'])
            ->name('inventory.summary');

        Route::get('/inventory-history', [InventoryController::class, 'history'])
            ->name('inventory.history');
        Route::get('/inventory-balances', [InventoryController::class, 'balances'])
            ->middleware(['company.context:MMC', 'role:user'])
            ->name('inventory.balances');
        Route::post('/inventory', [InventoryController::class, 'store'])
            ->name('inventory.store');

        /*
            |--------------------------------------------------------------------------
            | BIDDING
            |--------------------------------------------------------------------------
        */

        Route::get('project/bidding', [BiddingController::class, 'project_index'])
            ->name('project.bidding.index');

        Route::get('project/bidding/catalog', [BiddingController::class, 'catalog'])->name('project.bidding.catalog');

        Route::get('project/bidding/schools/search', [BiddingSchoolController::class, 'search'])->name('project.bidding.schools.search');
        Route::post('project/bidding/schools/workspace', [BiddingSchoolController::class, 'workspace'])->middleware('throttle:60,1')->name('project.bidding.schools.workspace');

        Route::get('project/bidding/create', [BiddingController::class, 'project_create'])
            ->name('project.bidding.create');

        Route::post('project/bidding', [BiddingController::class, 'project_store'])
            ->name('project.bidding.store');

        Route::get('project/bidding/{bidding}', [BiddingController::class, 'project_show'])
            ->name('project.bidding.show');

        Route::get('project/bidding/{bidding}/edit', [BiddingController::class, 'project_edit'])
            ->name('project.bidding.edit');

        Route::put('project/bidding/{bidding}', [BiddingController::class, 'project_update'])
            ->name('project.bidding.update');

        Route::post('project/bidding/{bidding}/award-reversal', [BiddingController::class, 'reverseAward'])
            ->name('project.bidding.award-reversal');

        Route::delete('project/bidding/{bidding}', [BiddingController::class, 'project_destroy'])
            ->name('project.bidding.destroy');

        Route::prefix('project/bidding/{bidding}')->name('project.bidding.')->group(function (): void {
            Route::put('folders/unfiled', [BiddingFolderController::class, 'renameUnfiled'])->name('folders.unfiled.update');
            Route::post('folders', [BiddingFolderController::class, 'store'])->name('folders.store');
            Route::put('folders/{folder}', [BiddingFolderController::class, 'update'])->name('folders.update');
            Route::delete('folders/{folder}', [BiddingFolderController::class, 'destroy'])->name('folders.destroy');
            Route::get('documents', [BiddingDocumentController::class, 'index'])->name('documents.index');
            Route::post('documents', [BiddingDocumentController::class, 'store'])->name('documents.store');
            Route::post('documents/zip', [BiddingDocumentController::class, 'zip'])->name('documents.zip');
            Route::put('documents/{document}', [BiddingDocumentController::class, 'update'])->name('documents.update');
            Route::delete('documents/{document}', [BiddingDocumentController::class, 'destroy'])->name('documents.destroy');
            Route::post('documents/{document}/replace', [BiddingDocumentController::class, 'replace'])->name('documents.replace');
            Route::get('documents/{document}/download', [BiddingDocumentController::class, 'download'])->name('documents.download');
            Route::get('documents/{document}/preview', [BiddingDocumentController::class, 'preview'])->name('documents.preview');
            Route::get('documents/{document}/history', [BiddingDocumentController::class, 'history'])->name('documents.history');
            Route::get('documents/{document}/versions/{version}/download', [BiddingDocumentController::class, 'downloadVersion'])->name('documents.versions.download');
        });
    });
    Route::middleware(['company.context:MMC', 'role:HR'])->group(function (): void {
        Route::get('/hr/holidays', [HrHolidayController::class, 'index'])->name('hr.holidays.index');
        Route::post('/hr/holidays', [HrHolidayController::class, 'store'])->name('hr.holidays.store');
        Route::post('/hr/holidays/seed', [HrHolidayController::class, 'seedDefaults'])->name('hr.holidays.seed');
        Route::get('/hr/holidays/{holiday}/edit', [HrHolidayController::class, 'edit'])->name('hr.holidays.edit');
        Route::put('/hr/holidays/{holiday}', [HrHolidayController::class, 'update'])->name('hr.holidays.update');
        Route::delete('/hr/holidays/{holiday}', [HrHolidayController::class, 'destroy'])->name('hr.holidays.destroy');
        Route::get('/hr/attendance-analytics', [HrAttendanceAnalyticsController::class, 'index'])->name('hr.attendance-analytics.index');
        Route::get('/hr/compliance-report', [HrComplianceReportController::class, 'index'])->name('hr.compliance-report.index');
        Route::get('/hr/compliance-report/{employee}/nte', [HrComplianceReportController::class, 'nte'])->name('hr.compliance-report.nte');
        Route::put('/hr/compliance-report/cutoff-settings', [HrComplianceReportController::class, 'updateCutoffSettings'])->name('hr.compliance-report.cutoff-settings.update');
        Route::prefix('hr/attendance-cases')->name('hr.cases.')->group(function (): void {
            Route::get('/', [HrAttendanceCaseController::class, 'index'])->name('index');
            Route::post('/policies', [HrAttendanceCaseController::class, 'savePolicy'])->name('policies.save');
            Route::post('/leaves', [HrAttendanceCaseController::class, 'saveLeave'])->name('leaves.save');
            Route::post('/evaluate', [HrAttendanceCaseController::class, 'evaluate'])->name('evaluate');
            Route::get('/{case}', [HrAttendanceCaseController::class, 'show'])->name('show');
            Route::post('/{case}/review', [HrAttendanceCaseController::class, 'review'])->name('review');
            Route::post('/{case}/dismiss', [HrAttendanceCaseController::class, 'dismiss'])->name('dismiss');
            Route::post('/{case}/delivery', [HrAttendanceCaseController::class, 'deliver'])->name('deliver');
            Route::post('/{case}/response', [HrAttendanceCaseController::class, 'respond'])->name('respond');
            Route::post('/{case}/decision', [HrAttendanceCaseController::class, 'decide'])->name('decide');
            Route::post('/{case}/evidence', [HrAttendanceCaseController::class, 'evidence'])->name('evidence');
            Route::get('/{case}/evidence/{evidence}', [HrAttendanceCaseController::class, 'downloadEvidence'])->name('evidence.download');
            Route::get('/{case}/documents/{type}', [HrAttendanceCaseController::class, 'document'])->name('document');
        });
        Route::prefix('hr')->name('hr.')->group(function (): void {
            Route::resource('employees', HrEmployeeController::class)->except('destroy');
        });
        Route::get('/hr/attendance', [MmcAttendanceController::class, 'index'])->name('hr.attendance.index');
        Route::get('/hr/attendance/export', [MmcAttendanceController::class, 'export'])->name('hr.attendance.export');
        Route::put('/hr/attendance/prefixes', [MmcAttendanceController::class, 'updatePrefixes'])
            ->name('hr.attendance.prefixes.update');
        Route::post('/hr/attendance/sync', [MmcAttendanceController::class, 'sync'])
            ->middleware('throttle:3,1')->name('hr.attendance.sync');
    });
    Route::get('/hr', [MmcHrController::class, 'index'])
        ->middleware(['company.context:MMC', 'role:HR'])
        ->name('hr.index');
    Route::middleware(['company.context:MMC', 'role:HR'])
        ->prefix('/hr/biometric-connection')
        ->name('hr.biometric.')
        ->group(function (): void {
            Route::get('/', [MmcBiometricConnectionController::class, 'index'])->name('index');
            Route::post('/', [MmcBiometricConnectionController::class, 'update'])->name('update');
            Route::post('/test', [MmcBiometricConnectionController::class, 'test'])
                ->middleware('throttle:5,1')
                ->name('test');
        });

    /*
        |--------------------------------------------------------------------------
        | ADMIN ROUTES
        |--------------------------------------------------------------------------
    */
    Route::get('/projects/{project:project_id}', [ProjectController::class, 'show'])
        ->middleware(['company.context:MMC', 'role:user,finance'])
        ->name('projects.show');

    Route::prefix('/projects/{project:project_id}/lots')
        ->middleware(['company.context:MMC', 'role:user,finance'])
        ->name('projects.lots.')
        ->group(function (): void {
            Route::post('/', [ProjectLotController::class, 'store'])->name('store');
            Route::post('/scan', [ProjectLotController::class, 'scan'])->middleware('throttle:10,1')->name('scan');
            Route::get('/{lotId}', [ProjectLotController::class, 'show'])->whereNumber('lotId')->name('show');
            Route::get('/{lotId}/edit', [ProjectLotController::class, 'edit'])->whereNumber('lotId')->name('edit');
            Route::put('/{lotId}', [ProjectLotController::class, 'update'])->whereNumber('lotId')->name('update');
        });

    Route::prefix('/projects/{project:project_id}/items')
        ->middleware(['company.context:MMC', 'role:user,finance'])
        ->name('projects.items.')
        ->group(function (): void {
            Route::get('/options', [ProjectItemsImportController::class, 'options'])->name('options');
            Route::post('/', [ProjectItemsImportController::class, 'store'])->name('store');
            Route::post('/scan', [ProjectItemsImportController::class, 'scan'])->middleware('throttle:10,1')->name('scan');
            Route::get('/{itemId}', [ProjectItemController::class, 'show'])->whereNumber('itemId')->name('show');
            Route::get('/{itemId}/edit', [ProjectItemController::class, 'edit'])->whereNumber('itemId')->name('edit');
            Route::put('/{itemId}', [ProjectItemController::class, 'update'])->whereNumber('itemId')->name('update');
        });

    Route::prefix('/projects/{project:project_id}/packages')
        ->middleware(['company.context:MMC', 'role:user,finance'])
        ->name('projects.packages.')
        ->group(function (): void {
            Route::post('/', [ProjectPackagesImportController::class, 'store'])->name('store');
            Route::post('/scan', [ProjectPackagesImportController::class, 'scan'])->middleware('throttle:10,1')->name('scan');
            Route::get('/{packageId}', [ProjectPackageController::class, 'show'])->whereNumber('packageId')->name('show');
            Route::get('/{packageId}/edit', [ProjectPackageController::class, 'edit'])->whereNumber('packageId')->name('edit');
            Route::put('/{packageId}', [ProjectPackageController::class, 'update'])->whereNumber('packageId')->name('update');
        });

    Route::middleware(['role:finance'])->group(function () {
        Route::get('/dashboard', [ProjectFinancialPlanController::class, 'dashboard'])
            ->name('finance.dashboard');
        Route::middleware('company.context:MMC')->prefix('/finance/ppl-management')->name('finance.ppl.')->group(function (): void {
            Route::get('/', [ProjectFinancialPlanController::class, 'dashboard'])->name('dashboard');
            Route::get('/factory-cost-entry', [PplFormController::class, 'factoryCostEntry'])->name('factory_cost_entry');
            Route::post('/factory-cost-entry', [PplFormController::class, 'storeFactoryCostEntry'])->name('factory_cost_entry.store');
            Route::post('/factory-cost-entry/batch', [PplFormController::class, 'storeFactoryCostBatchEntry'])->name('factory_cost_entry.batch');
            Route::get('/sources', [MmcPplManagementController::class, 'sources'])->name('sources.index');
            Route::post('/sources/{pplForm}/confirm', [MmcPplManagementController::class, 'confirm'])->whereNumber('pplForm')->name('sources.confirm');
            Route::get('/analytics', [MmcPplManagementController::class, 'analytics'])->name('analytics');
        });
        Route::get('/finance/plans/monitoring/export', [ProjectFinancialPlanController::class, 'exportMonitoring'])
            ->name('finance.plans.monitoring.export');

        Route::middleware('company.context:MMC')->prefix('/finance/ppl-import')->name('finance.ppl-import.')->group(function (): void {
            Route::get('/', [MmcPplWorkbookImportController::class, 'index'])->name('index');
            Route::post('/', [MmcPplWorkbookImportController::class, 'store'])->name('store');
            Route::get('/{batch}', [MmcPplWorkbookImportController::class, 'show'])->whereNumber('batch')->name('show');
            Route::patch('/{batch}/rows/{row}/mapping', [MmcPplWorkbookImportController::class, 'updateMapping'])
                ->whereNumber('batch')->whereNumber('row')->name('rows.mapping');
            Route::post('/{batch}/confirm', [MmcPplWorkbookImportController::class, 'confirm'])->whereNumber('batch')->name('confirm');
            Route::post('/{batch}/cancel', [MmcPplWorkbookImportController::class, 'cancel'])->whereNumber('batch')->name('cancel');
            Route::get('/{batch}/download', [MmcPplWorkbookImportController::class, 'download'])->whereNumber('batch')->name('download');
        });

        Route::get('/finance/plans', [ProjectFinancialPlanController::class, 'index'])
            ->name('finance.plans.index');
        Route::get('/finance/plans/create', [ProjectFinancialPlanController::class, 'create'])
            ->name('finance.plans.create');
        Route::post('/finance/projects/{project}/ppl', [ProjectFinancialPlanController::class, 'createForAwardedProject'])
            ->whereNumber('project')->middleware('company.context:MMC')->name('finance.projects.ppl.create');
        Route::post('/finance/plans', [ProjectFinancialPlanController::class, 'store'])
            ->name('finance.plans.store');
        Route::get('/finance/plans/{financialPlan}/edit', [ProjectFinancialPlanController::class, 'edit'])
            ->whereNumber('financialPlan')
            ->name('finance.plans.edit');
        Route::put('/finance/plans/{financialPlan}', [ProjectFinancialPlanController::class, 'update'])
            ->whereNumber('financialPlan')
            ->name('finance.plans.update');
        Route::put('/finance/plans/{financialPlan}/revenue', [ProjectFinancialPlanController::class, 'updateRevenue'])
            ->whereNumber('financialPlan')
            ->name('finance.plans.revenue.update');
        Route::get('/finance/plans/{financialPlan}', [ProjectFinancialPlanController::class, 'show'])
            ->whereNumber('financialPlan')
            ->name('finance.plans.show');
        Route::delete('/finance/plans/{financialPlan}', [ProjectFinancialPlanController::class, 'destroy'])
            ->whereNumber('financialPlan')
            ->middleware('company.context:MMC')
            ->name('finance.plans.destroy');

        Route::middleware('company.context:MMC')->group(function (): void {
            Route::get('/finance/operations/projects/{project}', [ProjectController::class, 'financeShow'])
                ->whereNumber('project')->name('finance.projects.show');

            Route::prefix('/finance/operations/lifecycle')->name('finance.operations.lifecycle.')->group(function (): void {
                Route::get('/', [OperationsLifecycleController::class, 'index'])->name('index');
                Route::get('/{track}', [OperationsLifecycleController::class, 'show'])
                    ->whereNumber('track')->name('show');
            });

            Route::get('/ppl-forms', [PplFormController::class, 'index'])
                ->name('ppl_forms.index');

            Route::get('/ppl-forms/create', [PplFormController::class, 'create'])
                ->name('ppl_forms.create');

            Route::get('/ppl-forms/source/{bidding}/{lot}', [PplFormController::class, 'sourceMapping'])
                ->whereNumber('bidding')->whereNumber('lot')->name('ppl_forms.source');

            Route::get('/ppl-forms/source/legacy/{bidding}/{project}/{lot}', [PplFormController::class, 'legacyLotSourceMapping'])
                ->whereNumber('bidding')->whereNumber('project')->whereNumber('lot')->name('ppl_forms.legacy_source');

            Route::post('/ppl-forms/store', [PplFormController::class, 'store'])
                ->name('ppl_forms.store');

            Route::get('/ppl-forms/{id}/edit', [PplFormController::class, 'edit'])
                ->whereNumber('id')->name('ppl_forms.edit');
            Route::put('/ppl-forms/{id}', [PplFormController::class, 'update'])
                ->whereNumber('id')->name('ppl_forms.update');
            Route::get('/ppl-forms/{id}/factory-cost/inventory-items', [PplFormController::class, 'inventoryItems'])
                ->whereNumber('id')->name('ppl_forms.factory_cost.inventory');
            Route::post('/ppl-forms/{id}/factory-cost/lines', [PplFormController::class, 'storeFactoryCostLine'])
                ->whereNumber('id')->name('ppl_forms.factory_cost.lines.store');
            Route::put('/ppl-forms/{id}/factory-cost/lines/{line}', [PplFormController::class, 'updateFactoryCostLine'])
                ->whereNumber('id')->whereNumber('line')->name('ppl_forms.factory_cost.lines.update');

            // ✅ FIXED HERE
            Route::get('/ppl-forms/{id}', [PplFormController::class, 'show'])
                ->name('ppl_forms.show');

            Route::post('/ppl-forms/import', [PplFormController::class, 'import'])
                ->name('ppl_forms.import');
        });

        /*
            |--------------------------------------------------------------------------
            | Change Profile
            |--------------------------------------------------------------------------
        */
        Route::get('/bidding', [BiddingController::class, 'index'])
            ->name('bidding.index');

        Route::get('/bidding/catalog', [BiddingController::class, 'catalog'])->name('bidding.catalog');

        Route::get('bidding/schools/search', [BiddingSchoolController::class, 'search'])->name('bidding.schools.search');
        Route::post('bidding/schools/workspace', [BiddingSchoolController::class, 'workspace'])->middleware('throttle:60,1')->name('bidding.schools.workspace');

        Route::get('/bidding/create', [BiddingController::class, 'create'])
            ->name('bidding.create');
        Route::get('deliveries/labels', [DeliveryController::class, 'generateLabels']);
        Route::post('/bidding', [BiddingController::class, 'store'])
            ->name('bidding.store');

        Route::get('/bidding/{bidding}', [BiddingController::class, 'show'])
            ->name('bidding.show');

        Route::get('/bidding/{bidding}/edit', [BiddingController::class, 'edit'])
            ->name('bidding.edit');

        Route::put('/bidding/{bidding}', [BiddingController::class, 'update'])
            ->name('bidding.update');

        Route::post('/bidding/{bidding}/award-reversal', [BiddingController::class, 'reverseAward'])
            ->name('bidding.award-reversal');

        Route::delete('/bidding/{bidding}', [BiddingController::class, 'destroy'])
            ->name('bidding.destroy');

        Route::prefix('bidding/{bidding}')->middleware('company.context:MMC')->name('bidding.')->group(function (): void {
            Route::put('folders/unfiled', [BiddingFolderController::class, 'renameUnfiled'])->name('folders.unfiled.update');
            Route::post('folders', [BiddingFolderController::class, 'store'])->name('folders.store');
            Route::put('folders/{folder}', [BiddingFolderController::class, 'update'])->name('folders.update');
            Route::delete('folders/{folder}', [BiddingFolderController::class, 'destroy'])->name('folders.destroy');
            Route::get('documents', [BiddingDocumentController::class, 'index'])->name('documents.index');
            Route::post('documents', [BiddingDocumentController::class, 'store'])->name('documents.store');
            Route::post('documents/zip', [BiddingDocumentController::class, 'zip'])->name('documents.zip');
            Route::put('documents/{document}', [BiddingDocumentController::class, 'update'])->name('documents.update');
            Route::delete('documents/{document}', [BiddingDocumentController::class, 'destroy'])->name('documents.destroy');
            Route::post('documents/{document}/replace', [BiddingDocumentController::class, 'replace'])->name('documents.replace');
            Route::get('documents/{document}/download', [BiddingDocumentController::class, 'download'])->name('documents.download');
            Route::get('documents/{document}/preview', [BiddingDocumentController::class, 'preview'])->name('documents.preview');
            Route::get('documents/{document}/history', [BiddingDocumentController::class, 'history'])->name('documents.history');
            Route::get('documents/{document}/versions/{version}/download', [BiddingDocumentController::class, 'downloadVersion'])->name('documents.versions.download');
        });
    });
    /*
        |--------------------------------------------------------------------------
        | Change Profile
        |--------------------------------------------------------------------------
    */
    Route::get('/profile', [ProfileController::class, 'edit'])
        ->name('profile.edit');

    Route::patch('/profile', [ProfileController::class, 'update'])
        ->name('profile.update');

    Route::delete('/profile', [ProfileController::class, 'destroy'])
        ->name('profile.destroy');
    Route::get('/tiktok/trends', [TikTokController::class, 'fetchHomeDecorTrends'])
        ->name('tiktok.trends');
    Route::get('/pinterest/trends', [TikTokController::class, 'fetchHomePinterestTrends'])
        ->name('pinterest.trends');
    Route::get('/google/trends', [TikTokController::class, 'fetchHomeGoogleTrends'])
        ->name('google.trends');

    Route::get('finance/items', [Finance_Item::class, 'index'])->name('items.index');
    Route::get('finance/items/create', [Finance_Item::class, 'create'])->name('items.create');
    Route::post('finance/items', [Finance_Item::class, 'store'])->name('items.store');
    Route::get('finance/items/{item}/edit', [Finance_Item::class, 'edit'])->name('items.edit');
    Route::put('finance/items/{item}', [Finance_Item::class, 'update'])->name('items.update');
    Route::delete('finance/items/{item}', [Finance_Item::class, 'destroy'])->name('items.destroy');

    Route::prefix('api')->group(function () {

        Route::get('/countries', [LocationController::class, 'countries']);

        Route::get('/regions', [LocationController::class, 'regions']);

        Route::get('/provinces', [LocationController::class, 'provinces']);

        Route::get('/cities', [LocationController::class, 'cities']);

        Route::get('/barangays', [LocationController::class, 'barangays']);
    });
    Route::get('/crawl', [ActionCrawlerController::class, 'crawl']);
    Route::middleware(['role:IT'])->group(function () {

        Route::get('/it_dashboard', function () {
            return view('it.dashboard');
        })->name('it.dashboard');
        Route::get('/it.assets/create', [ITinventoryController::class, 'create'])->name('it.asset.create');
        Route::get('/it.assets', [ITinventoryController::class, 'index'])->name('it.asset.index');
        Route::post('/it.assets', [ITinventoryController::class, 'store'])->name('it.asset.store');
        Route::get('/it.assets/{asset}/edit', [ITinventoryController::class, 'edit'])->name('it.asset.edit');
        Route::put('/it.assets/{asset}', [ITinventoryController::class, 'update'])->name('it.asset.update');
        Route::delete('/it.assets/{asset}', [ITinventoryController::class, 'destroy'])->name('it.asset.destroy');
    });
    Route::middleware(['role:Warehouse_officer'])
        ->prefix('warehouse')
        ->name('warehouse.')
        ->group(function () {
            /*
                |--------------------------------------------------------------------------
                | WAREHOUSE ROUTES
                |--------------------------------------------------------------------------
            */
            Route::post('/warehouse/inventory/scan', [WarehouseInventoryController::class, 'scan'])->name('inventory.scan');
            Route::post('/warehouse/inventory/scan/validate', [WarehouseInventoryController::class, 'validateScan'])->name('inventory.scan.validate');
            Route::post('/warehouse/inventory/scan/save', [WarehouseInventoryController::class, 'saveScan'])->name('inventory.scan.save');
            Route::get('/dashboard', [WarehouseInventoryController::class, 'dashboard'])->name('dashboard');
            Route::get('/stock-out', [WarehouseInventoryController::class, 'scanner'])->name('stock-out');
            Route::get('/categories', function () {
                return view('operation.warehouse.categories.index');
            })->name('categories.index');
            Route::get('/adjustments', function () {
                return view('operation.warehouse.adjustments.index');
            })->name('adjustments.index');
            Route::get('/stock-in', [WarehouseInventoryController::class, 'stockInIndex'])->name('stock-in');
            Route::get('/stock-in/lots', [WarehouseInventoryController::class, 'getLotsForProject'])->name('stock-in.lots');
            Route::get('/stock-in/deliveries', [WarehouseInventoryController::class, 'getDeliveriesForLot'])->name('stock-in.deliveries');
            Route::get('/stock-in/items', [WarehouseInventoryController::class, 'getDeliveryItems'])->name('stock-in.items');
            Route::post('/stock-in/save', [WarehouseInventoryController::class, 'saveStockIn'])->name('stock-in.save');
            Route::get('/transfer', function () {
                return view('operation.warehouse.transfer.index');
            })->name('transfer');
            Route::get('/returns', function () {
                return view('operation.warehouse.returns.index');
            })->name('returns');
            Route::get('/history', function () {
                return view('operation.warehouse.history.index');
            })->name('history');
            Route::get('/transactions', function () {
                return view('operation.warehouse.transactions.index');
            })->name('transactions');
        });

    // Inventory List — kept outside the 'warehouse.' name prefix so routes resolve
    // as inventory.index / inventory.show / etc., matching the view's route() calls.
    Route::middleware(['role:Warehouse_officer'])
        ->prefix('warehouse/inventory')
        ->name('warehouse.inventory.')
        ->group(function () {
            Route::get('/', [InventoryController::class, 'index'])->name('index');
            Route::get('/create', [InventoryController::class, 'create'])->name('create');
            Route::post('/', [InventoryController::class, 'store'])->name('store');
            Route::get('/{inventory}', [InventoryController::class, 'show'])->name('show');
            Route::get('/{inventory}/edit', [InventoryController::class, 'edit'])->name('edit');
            Route::put('/{inventory}', [InventoryController::class, 'update'])->name('update');
        });
    /*
        |--------------------------------------------------------------------------
        | MI ROUTES
        |--------------------------------------------------------------------------
    */
    Route::get('/mi/approvals', [MIApprovalController::class, 'index'])->middleware(['company.context:MI'])->name('mi.approvals');
    Route::post('/mi/approvals/{type}/{recordId}', [MIApprovalController::class, 'decide'])->middleware(['company.context:MI'])->whereIn('type', ['budget', 'travel'])->whereNumber('recordId')->name('mi.approvals.decide');
    Route::middleware(['company.context:MI', 'role:user,Accounting,accounting,Executive,executive'])->group(function () {

        Route::get('/mi/create', [MIAppController::class, 'create'])->name('mi_app.create');
        Route::post('/mi/create/image-draft', [MIProductImageDraftController::class, 'store'])->middleware('throttle:10,1')->name('mi_app.create.image-draft');
        Route::get('/mi/settings', [MIAppController::class, 'settings'])->name('mi_app.settings');
        Route::get('/mi/designer', [MIAppController::class, 'index'])->name('mi_app.index');
        Route::get('/mi/dashboard', [MIAppController::class, 'dashboard'])->name('mi_app.dashboard');
        Route::post('/mi/setting_store', [MIAppController::class, 'setting_store'])->name('mi_app.store');
        Route::post('/mi/store', [MIAppController::class, 'store'])->name('mi_app.store_1');
        Route::post('/mi/price-comparisons/search', [MIProductPriceComparisonController::class, 'search'])->middleware('throttle:10,1')->name('mi_app.price-comparisons.search');
        Route::post('/mi/price-comparisons/from-link', [MIProductPriceComparisonController::class, 'addByLink'])->middleware('throttle:10,1')->name('mi_app.price-comparisons.from-link');
        Route::post('/mi/price-comparisons/manual', [MIProductPriceComparisonController::class, 'confirmManual'])->middleware('throttle:10,1')->name('mi_app.price-comparisons.manual');
        Route::post('/mi/{product}/price-comparisons', [MIProductPriceComparisonController::class, 'store'])->name('mi_app.price-comparisons.store');
        Route::post('/mi/variants/{variant}/stock-movements', [MIProductVariantInventoryController::class, 'store'])->whereNumber('variant')->name('mi_app.variants.stock-movements.store');
        Route::get('/mi/{product}', [MIAppController::class, 'show'])->name('mi_app.show');
        Route::get('/mi/{product}/edit', [MIAppController::class, 'edit'])->name('mi_app.edit');
        Route::match(['put', 'patch'], '/mi/{product}', [MIAppController::class, 'update'])->name('mi_app.update');
        Route::delete('/mi/{product}', [MIAppController::class, 'destroy'])->name('mi_app.destroy');
        Route::get('/taxonomy/{type}/{product}/edit', [MIAppController::class, 'taxonomy_edit'])->name('taxonomy.edit');
        Route::put('/taxonomy/{type}/{product}', [MIAppController::class, 'taxonomy_update'])->name('taxonomy.update');
        Route::delete('/taxonomy/{type}/{product}', [MIAppController::class, 'taxonomy_destroy'])->name('taxonomy.destroy');

        Route::get('/liquidation', [LiquidationController::class, 'index'])->name('liquidation.index');
        Route::get('/liquidation/create', [LiquidationController::class, 'create'])->name('liquidation.create');
        Route::get('/liquidation/forex', MIForexRateController::class)->middleware('throttle:30,1')->name('liquidation.forex');
        Route::post('/liquidation', [LiquidationController::class, 'store'])->name('liquidation.store');
        Route::get('/liquidation/{liquidation}', [LiquidationController::class, 'show'])->name('liquidation.show');
        Route::get(
            '/liquidation/{liquidation}/edit',
            [LiquidationController::class, 'edit']
        )->name('liquidation.edit');
        Route::put('/liquidation/{liquidation}', [LiquidationController::class, 'update'])->name('liquidation.update');
        Route::delete('/liquidation/{liquidation}', [LiquidationController::class, 'destroy'])->name('liquidation.destroy');
        Route::get('/liquidation/{liquidation}/pdf', [LiquidationController::class, 'downloadPdf'])->name('liquidation.pdf');

        // --- Budget Request (employee submits, approver/accounting/release workflow) ---
        Route::get('/budget-requests', [BudgetRequestController::class, 'index'])->middleware('role:user')->name('budget_requests.index');
        Route::get('/budget-requests/create', [BudgetRequestController::class, 'create'])->name('budget_requests.create');
        Route::post('/budget-requests', [BudgetRequestController::class, 'store'])->name('budget_requests.store');
        Route::get('/budget-requests/{budgetRequest}', [BudgetRequestController::class, 'show'])->name('budget_requests.show');
        Route::get('/budget-requests/{budgetRequest}/edit', [BudgetRequestController::class, 'edit'])->name('budget_requests.edit');
        Route::put('/budget-requests/{budgetRequest}', [BudgetRequestController::class, 'update'])->name('budget_requests.update');
        Route::delete('/budget-requests/{budgetRequest}', [BudgetRequestController::class, 'destroy'])->name('budget_requests.destroy');

        // Workflow transitions - one per box in the diagram
        Route::post('/budget-requests/{budgetRequest}/received', [BudgetRequestController::class, 'markReceived'])->name('budget_requests.received');
        Route::post('/budget-requests/{budgetRequest}/resubmit', [BudgetRequestController::class, 'resubmit'])->name('budget_requests.resubmit');

        // --- Travel Liquidation (tied to a budget_requests row, review/approve workflow) ---
        // NOTE: renamed from 'liquidation.*' to 'travel_liquidation.*' to stop colliding
        // with the plain Liquidation routes above (both used the same route names,
        // so route()/redirect()->route() calls anywhere in the app always resolved
        // to whichever block was registered last).
        Route::get('/travel_liquidation', [TravelLiquidationController::class, 'index'])->name('travel_liquidation.index');
        Route::get('/travel_liquidation/create', [TravelLiquidationController::class, 'create'])->name('travel_liquidation.create');
        Route::post('/travel_liquidation', [TravelLiquidationController::class, 'store'])->name('travel_liquidation.store');
        Route::post('/travel_liquidation/{liquidation}/submit', [TravelLiquidationController::class, 'submit'])->name('travel_liquidation.submit');
        Route::get('/travel_liquidation/{liquidation}', [TravelLiquidationController::class, 'show'])->name('travel_liquidation.show');
        Route::get('/travel_liquidation/{liquidation}/edit', [TravelLiquidationController::class, 'edit'])->name('travel_liquidation.edit');
        Route::put('/travel_liquidation/{liquidation}', [TravelLiquidationController::class, 'update'])->name('travel_liquidation.update');
        Route::delete('/travel_liquidation/{liquidation}', [TravelLiquidationController::class, 'destroy'])->name('travel_liquidation.destroy');
        Route::get('/travel_liquidation/{liquidation}/pdf', [TravelLiquidationController::class, 'downloadPdf'])->name('travel_liquidation.pdf');

        // Balance-check sign-off (the dashed box in your diagram)
    });
    Route::middleware(['company.context:MI'])->group(function () {
        Route::post('/budget-requests/{budgetRequest}/approve', [BudgetRequestController::class, 'approve'])->name('budget_requests.approve');
        Route::post('/travel_liquidation/{liquidation}/approve', [TravelLiquidationController::class, 'approve'])->name('travel_liquidation.approve');
        Route::get('/mi/processing/budgets/{budgetRequest}', [BudgetRequestController::class, 'processing'])->name('budget_requests.processing');
        Route::get('/mi/processing/travel/{liquidation}', [TravelLiquidationController::class, 'processing'])->name('travel_liquidation.processing');
        Route::post('/travel_liquidation/{liquidation}/settlement', [TravelLiquidationController::class, 'recordSettlement'])->name('travel_liquidation.settlement');
        Route::post('/travel_liquidation/{liquidation}/close', [TravelLiquidationController::class, 'close'])->name('travel_liquidation.close');
    });
    Route::middleware(['company.context:MI', 'role:user,Executive,executive,Accounting,accounting'])->group(function () {
        Route::get('/mi-liquidation-receipts/{item}', [LiquidationController::class, 'receipt'])->name('liquidation.receipt');
        Route::get('/mi-liquidation-receipts/{item}/download', [LiquidationController::class, 'downloadReceipt'])->name('liquidation.receipt.download');
        Route::get('/mi-liquidation-receipt-attachments/{receipt}/preview', [LiquidationController::class, 'receiptAttachment'])->name('liquidation.receipt-attachments.preview');
        Route::get('/mi-liquidation-receipt-attachments/{receipt}/download', [LiquidationController::class, 'downloadReceiptAttachment'])->name('liquidation.receipt-attachments.download');
    });
    Route::middleware(['company.context:MI', 'role:Accounting,accounting'])->group(function () {
        Route::post('/budget-requests/{budgetRequest}/note', [BudgetRequestController::class, 'noteByAccounting'])->name('budget_requests.note');
        Route::post('/budget-requests/{budgetRequest}/release', [BudgetRequestController::class, 'release'])->name('budget_requests.release');
        Route::post('/travel_liquidation/{liquidation}/note', [TravelLiquidationController::class, 'noteByAccounting'])->name('travel_liquidation.note');

        Route::get('/accounting', [Accounting_DashboardController::class, 'dashboard'])->name('accounting.mi.home');
        Route::get('/accounting/dashboard', [Accounting_DashboardController::class, 'dashboard'])->name('accounting.mi.dashboard');
        Route::get('/accounting/workspace/{section}', [AccountingWorkspaceController::class, 'index'])->name('accounting.mi.workspace');
        Route::get('/accounting/budgets/{budgetRequest}', [AccountingWorkspaceController::class, 'budget'])->name('accounting.mi.budgets.show');
        Route::get('/accounting/travel/{liquidation}', [AccountingWorkspaceController::class, 'travel'])->name('accounting.mi.travel.show');
        Route::get('/accounting/liquidation', [Accounting_LiquidationController::class, 'index'])->name('accounting.mi.liquidation.index');
        Route::get('/accounting/liquidation/{liquidation}', [Accounting_LiquidationController::class, 'show'])->name('accounting.mi.liquidation.show');
        Route::get('/accounting/liquidation/{liquidation}/pdf', [Accounting_LiquidationController::class, 'downloadPdf'])->name('accounting.mi.liquidation.pdf');
    });

    Route::prefix('billing')
        ->name('billing.')
        ->middleware('company.context:MMC')
        ->group(function (): void {
            Route::middleware('role:user')->group(function (): void {
                Route::get('/google-sheets-settings', [GoogleSheetsSettingsController::class, 'index'])
                    ->name('google-sheets-settings');
                Route::post('/google-sheets-settings', [GoogleSheetsSettingsController::class, 'store'])
                    ->name('google-sheets-settings.store');
                Route::post('/google-sheets-settings/test-connection', [GoogleSheetsSettingsController::class, 'testConnection'])
                    ->middleware('throttle:5,1')
                    ->name('google-sheets-settings.test-connection');
            });

            Route::get('/dashboard', [BillingDashboardController::class, 'index'])
                ->middleware('can:billing.records.view')
                ->name('dashboard');

            Route::get('/scanner', [BillingScannerController::class, 'index'])
                ->middleware('can:billing.qr.scan')
                ->name('scanner');
            Route::get('/scanner/lookup', [BillingScannerController::class, 'lookup'])
                ->middleware('can:billing.qr.scan')
                ->name('scanner.lookup');
            Route::get('/prepare', [BillingPreparationController::class, 'index'])
                ->middleware('can:billing.qr.scan')
                ->name('prepare');
            Route::get('/prepare/scan', [BillingPreparationController::class, 'scanLookup'])
                ->middleware('can:billing.qr.scan')
                ->name('prepare.scan');
            Route::get('/prepare/search', [BillingPreparationController::class, 'search'])
                ->middleware('can:billing.qr.scan')
                ->name('prepare.search');
            Route::get('/prepare/range', [BillingPreparationController::class, 'range'])
                ->middleware('can:billing.qr.scan')
                ->name('prepare.range');
            Route::get('/prepare/all-delivered', [BillingPreparationController::class, 'allDelivered'])
                ->middleware('can:billing.qr.scan')
                ->name('prepare.all');
            Route::post('/prepare/confirm', [BillingPreparationController::class, 'confirm'])
                ->middleware('can:billing.for-billing.mark')
                ->name('prepare.confirm');
            Route::post('/prepare/{delivery}/undo', [BillingPreparationController::class, 'undo'])
                ->whereNumber('delivery')
                ->middleware('can:billing.for-billing.mark')
                ->name('prepare.undo');
            Route::get('/batches', [BillingBatchController::class, 'index'])
                ->middleware('can:billing.records.view')
                ->name('batches.index');
            Route::get('/batches/{batch}', [BillingBatchController::class, 'show'])
                ->whereNumber('batch')
                ->middleware('can:billing.records.view')
                ->name('batches.show');
            Route::post('/batches/{batch}/records/{record}/revoke', [BillingBatchController::class, 'revokeRecord'])
                ->whereNumber(['batch', 'record'])
                ->middleware('can:billing.for-billing.mark')
                ->name('batches.records.revoke');
            Route::post('/batches/{batch}/sheet-sync/retry', [BillingBatchController::class, 'retrySheetSync'])
                ->whereNumber('batch')
                ->middleware('can:billing.for-billing.mark')
                ->name('batches.sheet-sync.retry');
            Route::post('/records/{delivery}/for-billing', [BillingScannerController::class, 'markForBilling'])
                ->whereNumber('delivery')
                ->middleware('can:billing.for-billing.mark')
                ->name('for-billing');
            Route::post('/records/{delivery}/billed', [BillingScannerController::class, 'confirmBilled'])
                ->whereNumber('delivery')
                ->middleware('can:billing.billed.confirm')
                ->name('billed');
            Route::post('/records/{delivery}/hold', [BillingScannerController::class, 'placeOnHold'])
                ->whereNumber('delivery')
                ->middleware('can:billing.exceptions.manage')
                ->name('hold');
            Route::post('/records/{delivery}/release-hold', [BillingScannerController::class, 'releaseHold'])
                ->whereNumber('delivery')
                ->middleware('can:billing.exceptions.manage')
                ->name('release-hold');

            Route::get('/records', [BillingRecordController::class, 'index'])
                ->middleware('can:billing.records.view')
                ->name('records.index');
            Route::get('/records/export', [BillingRecordController::class, 'export'])
                ->middleware('can:billing.reports.export')
                ->name('records.export');
            Route::post('/records/{delivery}/sheet-sync/{sync}/retry', [BillingRecordController::class, 'retrySheetSync'])
                ->whereNumber(['delivery', 'sync'])
                ->middleware('can:billing.records.view')
                ->name('records.sheet-sync.retry');
            Route::get('/records/{delivery}', [BillingRecordController::class, 'show'])
                ->whereNumber('delivery')
                ->middleware('can:billing.records.view')
                ->name('records.show');
        });
});

Route::get('/it.assets/{asset}', [ITinventoryController::class, 'show'])->name('it.asset.show');

/*
    |--------------------------------------------------------------------------
    | Delivery Routes
    |--------------------------------------------------------------------------
*/
Route::get('/receive-delivery/{packageStatus}', [DeliveryReceiveController::class, 'show'])->name('delivery.receive');
Route::post('/receive-delivery/{packageStatus}', [DeliveryReceiveController::class, 'store'])->name('delivery.receive.store');
Route::get('/delivery-success', function () {
    return view('operation.delivery.success');
})->name('delivery.success');
Route::get('/test-drive', function () {
    return view('test');
});
Route::get('/p/{product}', [PublicProductController::class, 'show'])->name('public.product.show');
Route::prefix('mi-app')
    ->name('mi_app.')
    ->group(function () {

        Route::middleware(['throttle:10,1'])
            ->group(function () {

                Route::post(
                    '/quotation/download',
                    [QuotationController::class, 'download']
                )->name('quotation.download');

                Route::post(
                    '/quotation/print',
                    [QuotationController::class, 'print']
                )->name('quotation.print');

            });

        Route::get(
            '/scan',
            [ProductScanController::class, 'scan']
        )->name('scan');

    });
require __DIR__.'/auth.php';
