<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseNotificationEventsTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_completion_notifications_are_created_once_per_transition(): void
    {
        $customer = Customer::create([
            'fname' => 'Test',
            'lname' => 'Customer',
            'birthdate' => '2000-01-01',
            'contact_number' => '09123456789',
            'email' => 'customer@example.test',
            'city' => 'Manila',
            'province' => 'Metro Manila',
        ]);
        $order = Order::create([
            'cus_id' => $customer->cus_id,
            'order_date' => now(),
            'total_amount' => 100,
            'pay_status' => 'Unpaid',
            'order_status' => 'Processing',
            'order_type' => 'Retail',
        ]);

        $order->update(['order_status' => 'Completed']);
        $order->update(['order_status' => 'Completed']);

        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', [
            'type' => 'order_complete',
            'message' => "Order #{$order->order_id} has been completed",
        ]);

        $order->update(['order_status' => 'Cancelled']);
        $order->update(['order_status' => 'Completed']);

        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_low_stock_notifications_are_created_only_when_stock_crosses_the_threshold(): void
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
        ]);
        $inventory = Inventory::create([
            'prod_id' => $product->prod_id,
            'curr_stock' => 12,
            'move_type' => 'Stock_in',
            'stock_in' => 12,
            'stock_out' => 0,
            'move_date' => now(),
        ]);

        $inventory->update(['curr_stock' => 10]);
        $inventory->update(['curr_stock' => 9]);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', [
            'type' => 'low_stock',
            'message' => 'Test Sand is running low (10.00 left)',
        ]);

        $inventory->update(['curr_stock' => 12]);
        $inventory->update(['curr_stock' => 9]);

        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_legacy_trigger_cleanup_skips_trigger_ddl_for_tidb(): void
    {
        $originalPlatform = config('database.platform');
        $migration = require database_path('migrations/2026_12_18_000003_remove_dashboard_notification_triggers.php');

        config(['database.platform' => 'tidb']);
        DB::enableQueryLog();
        DB::flushQueryLog();

        try {
            $migration->up();

            $this->assertSame([], DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            config(['database.platform' => $originalPlatform]);
        }
    }
}
