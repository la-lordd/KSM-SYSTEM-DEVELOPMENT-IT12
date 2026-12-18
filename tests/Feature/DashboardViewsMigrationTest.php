<?php

namespace Tests\Feature;

use App\Models\Inventory;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    public function test_inventory_view_uses_the_latest_inventory_row(): void
    {
        $supplier = Supplier::create([
            'company_name' => 'Test Supplier',
            'email' => 'supplier@example.test',
            'contact_number' => '09123456789',
            'street' => 'Main Street',
            'city' => 'Manila',
            'province' => 'Metro Manila',
            'prod_type' => 'Sand',
        ]);
        $product = Product::create([
            'name' => 'Test Sand',
            'category' => 'Sand',
            'unit' => 'cubic meter',
            'status' => 'Active',
            'supp_id' => $supplier->supp_id,
            'min_stock_level' => 3,
        ]);

        foreach ([12, 7] as $stock) {
            Inventory::create([
                'prod_id' => $product->prod_id,
                'curr_stock' => $stock,
                'move_type' => 'Stock_in',
                'stock_in' => $stock,
                'stock_out' => 0,
                'move_date' => now(),
            ]);
        }

        $row = DB::table('vw_inventory_analytics')
            ->where('prod_id', $product->prod_id)
            ->first();

        $this->assertNotNull($row);
        $this->assertEquals(7, (float) $row->current_stock);
    }
}
