<?php

namespace Tests;

class FinancialPlanTestCase extends BiddingTestCase
{
    protected function migrateFreshUsing(): array
    {
        $migrations = parent::migrateFreshUsing()['--path'];
        $migrations[] = 'database/migrations/2026_07_27_073520_create_m_i__products_table.php';
        $migrations[] = 'database/migrations/2026_10_12_055813_create_mi_product_factory_costs_table.php';
        $migrations[] = 'database/migrations/2026_11_13_093239_change_mi_factory_cost_currency_to_usd.php';
        $migrations[] = 'database/migrations/2026_10_20_082229_add_country_of_production_to_mi_products_table.php';
        $migrations[] = 'database/migrations/2026_06_17_040839_create_ppl_form_table.php';
        $migrations[] = 'database/migrations/2026_10_16_074412_create_project_financial_plan_tables.php';
        $migrations[] = 'database/migrations/2026_10_22_015100_create_mmc_ppl_import_tables.php';
        $migrations[] = 'database/migrations/2026_10_22_020051_add_revenue_year_to_project_financial_plans_table.php';
        $migrations[] = 'database/migrations/2026_10_22_022026_add_soft_deletes_to_project_financial_plans_table.php';
        $migrations[] = 'database/migrations/2026_10_22_033928_create_mmc_ppl_source_links_and_add_source_ownership.php';
        $migrations[] = 'database/migrations/2026_10_22_044840_create_project_lifecycle_monitoring_tables.php';
        $migrations[] = 'database/migrations/2026_12_04_053841_add_awarded_lot_group_to_project_financial_plans.php';
        $migrations[] = 'database/migrations/2026_10_26_115437_add_description_to_roles_and_create_admin_activity_logs_table.php';
        $migrations[] = 'database/migrations/2026_12_07_063726_create_ppl_factory_cost_lines_table.php';
        $migrations[] = 'database/migrations/2026_12_07_085819_add_project_item_and_keystage_to_ppl_factory_cost_lines_table.php';
        $migrations[] = 'database/migrations/2026_12_07_094342_add_implementation_allocation_to_ppl_factory_cost_lines_table.php';
        $migrations[] = 'database/migrations/2026_12_09_045929_add_purchase_cost_details_to_ppl_factory_cost_lines_table.php';

        $migrations[] = 'tests/Fixtures/lifecycle_delivery_schema.php';

        return ['--path' => $migrations];
    }
}
