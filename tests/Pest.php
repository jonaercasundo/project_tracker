<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in(...array_filter(glob(__DIR__.'/Feature/*'), fn (string $path): bool => ! in_array(basename($path), ['HrHolidayTest.php', 'HrAttendanceAnalyticsTest.php', 'HrAttendanceCaseTest.php', 'HrEmployeeTest.php', 'MmcBiometricConnectionTest.php', 'MmcPlatformIntegrationTest.php', 'MmcPplManagementTest.php', 'MIProductEditTest.php', 'VerifiedListingImageResolverTest.php', 'MIProductFactoryCostSchemaTest.php', 'MIExecutiveTest.php', 'DashboardLaunchTest.php', 'OperationInventoryWarehouseFilterTest.php', 'MIApproverTest.php', 'AccountingWorkspaceTest.php', 'UserRoleProvisioningTest.php', 'MISchemaInstallationTest.php', 'CreateAdministratorTest.php', 'MIWorkflowTest.php', 'MIFinancialEnhancementTest.php', 'JarvisIntegrationTest.php', 'JarvisReadTest.php', 'ProjectDetailsTest.php', 'ProjectFinancialPlanTest.php', 'MmcPplWorkbookImportTest.php', 'MmcPplSourceLinkTest.php', 'OperationsLifecycleTest.php', 'FinanceOperationsLifecycleTest.php', 'PplFormsSearchTest.php', 'PplFactoryCostTest.php', 'BiddingWorkflowTest.php', 'BiddingDocumentsTest.php', 'BiddingStoreTest.php', 'BiddingSchoolsTest.php', 'SchoolManagementTest.php', 'SchoolManagementMariaDbTest.php', 'ItemManagementTest.php', 'ItemManagementMariaDbTest.php', 'BillingWorkflowTest.php', 'GoogleSheetsSettingsTest.php', 'LogisticsWebhookTest.php', 'LogisticsChannelTest.php', 'DeliveryTrackingFilterTest.php', 'DeliveryAuditTrailTest.php', 'AiAssistantTest.php', 'AiConfigurationTest.php', 'AiQuotationAssistantTest.php', 'AdministratorControlCenterTest.php', 'AdminAiPermissionCatalogTest.php', 'BillingOperationalSyncServiceTest.php', 'DeliveryReturnTest.php', 'SyncProjectListToBiddingTest.php'], true)));

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}
