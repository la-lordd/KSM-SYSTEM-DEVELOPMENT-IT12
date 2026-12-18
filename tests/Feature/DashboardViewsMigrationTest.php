<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DashboardViewsMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_views_migration_can_run_when_the_views_already_exist(): void
    {
        (new \CreateDashboardViews)->up();

        $this->assertTrue(Schema::hasView('vw_sales_analytics'));
        $this->assertTrue(Schema::hasView('vw_inventory_analytics'));
    }
}
