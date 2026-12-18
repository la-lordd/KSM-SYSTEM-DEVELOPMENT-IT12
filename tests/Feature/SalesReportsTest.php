<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Inventory;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\SalesReport;
use App\Models\Supplier;
use App\Models\User;
use App\Support\RoleAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SalesReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_and_inventory_reports_are_generated_with_sequential_names_and_saved_snapshots(): void
    {
        $owner = $this->createOwner();
        $product = $this->createProductWithStock(7);
        $noSaleProduct = $this->createProductWithStock(2, 'Slow Moving Gravel');
        $this->createCompletedOrder($owner, $product, '2026-12-10 12:00:00', 3, 450);

        $salesPayload = [
            'report_category' => 'sales',
            'report_type' => 'weekly',
            'date_from' => '2026-12-07',
            'date_to' => '2026-12-13',
        ];

        $this->actingAs($owner)
            ->post(route('admin.sales_reports.store'), $salesPayload)
            ->assertRedirect();

        $salesReport = SalesReport::where('report_category', 'sales')->firstOrFail();
        $this->assertSame('SALES-20261207-20261213-001', $salesReport->name);
        $this->assertSame(450.0, (float) $salesReport->total_sales);
        $this->assertSame('transactions', $salesReport->parameters['dataSource']);
        $this->assertSame(3.0, (float) $salesReport->parameters['topProducts'][0]['units_sold']);

        $this->actingAs($owner)
            ->post(route('admin.sales_reports.store'), $salesPayload)
            ->assertRedirect();
        $this->assertDatabaseHas('sales_reports', [
            'report_category' => 'sales',
            'name' => 'SALES-20261207-20261213-002',
        ]);
        SalesReport::where('name', 'SALES-20261207-20261213-002')->delete();
        $this->actingAs($owner)
            ->post(route('admin.sales_reports.store'), $salesPayload)
            ->assertRedirect();
        $this->assertDatabaseHas('sales_reports', [
            'report_category' => 'sales',
            'name' => 'SALES-20261207-20261213-003',
        ]);

        $this->actingAs($owner)
            ->post(route('admin.sales_reports.store'), [
                ...$salesPayload,
                'report_category' => 'inventory',
            ])
            ->assertRedirect();

        $inventoryReport = SalesReport::where('report_category', 'inventory')->firstOrFail();
        $this->assertSame('INVENTORY-20261207-20261213-001', $inventoryReport->name);
        $inventoryItem = collect($inventoryReport->parameters['inventoryItems'])
            ->firstWhere('name', $product->name);
        $this->assertSame(7.0, (float) $inventoryItem['remaining_stock']);
        $this->assertCount(2, $inventoryReport->parameters['inventoryItems']);

        $this->actingAs($owner)
            ->get(route('admin.sales_reports.show', $inventoryReport->report_id))
            ->assertOk()
            ->assertSee('Current Inventory Snapshot')
            ->assertSee($product->name)
            ->assertSee($noSaleProduct->name)
            ->assertSee($inventoryReport->name);
    }

    public function test_sales_analytics_support_all_overview_periods(): void
    {
        $owner = $this->createOwner();
        $product = $this->createProductWithStock(7);
        $this->createCompletedOrder($owner, $product, '2025-12-31 12:00:00', 1, 200);
        $this->createCompletedOrder($owner, $product, '2026-01-01 12:00:00', 3, 450);
        $expectedBuckets = [
            'daily' => 2,
            'weekly' => 1,
            'monthly' => 2,
            'quarterly' => 2,
            'yearly' => 2,
        ];

        foreach ($expectedBuckets as $period => $bucketCount) {
            $response = $this->actingAs($owner)
                ->get(route('admin.sales_reports.index', [
                    'period' => $period,
                    'date_from' => '2025-12-31',
                    'date_to' => '2026-01-01',
                ]))
                ->assertOk()
                ->assertSee(ucfirst($period).' Sales Overview')
                ->assertSee('Average Order Value')
                ->assertSee('Fast-Moving Items')
                ->assertSee('Low-Stock Products');
            $response->assertViewHas('salesTrend', function (array $trend) use ($bucketCount): bool {
                return count($trend['labels']) === $bucketCount
                    && array_sum($trend['values']) === 650.0;
            });
        }

        $this->assertSame(['2025', '2026'], $response->viewData('salesTrend')['labels']);
    }

    public function test_default_date_ranges_provide_multiple_buckets_for_each_period(): void
    {
        $owner = $this->createOwner();
        $expectedBuckets = [
            'daily' => 30,
            'weekly' => 12,
            'monthly' => 12,
            'quarterly' => 12,
            'yearly' => 5,
        ];

        foreach ($expectedBuckets as $period => $bucketCount) {
            $response = $this->actingAs($owner)
                ->get(route('admin.sales_reports.index', ['period' => $period]))
                ->assertOk();

            $response->assertViewHas('salesTrend', function (array $trend) use ($bucketCount): bool {
                return count($trend['labels']) === $bucketCount
                    && count($trend['values']) === $bucketCount;
            });
        }
    }

    public function test_store_manager_can_view_sales_reports(): void
    {
        $employee = Employee::create([
            'fname' => 'Store',
            'lname' => 'Manager',
            'birthdate' => '1985-01-01',
            'contact_number' => '09123456789',
            'email' => 'report-manager@example.test',
            'city' => 'Davao City',
            'province' => 'Davao del Sur',
            'position' => 'Manager',
            'salary' => 0,
            'status' => 'Active',
        ]);
        $manager = User::create([
            'username' => 'report-manager',
            'password' => 'password',
            'role' => RoleAccess::STORE_MANAGER,
            'emp_id' => $employee->emp_id,
        ]);

        $this->actingAs($manager)
            ->get(route('admin.sales_reports.index'))
            ->assertOk();
    }

    public function test_sample_reports_save_data_for_each_timeline_without_creating_transactions(): void
    {
        $owner = $this->createOwner();
        $this->actingAs($owner)
            ->get(route('admin.sales_reports.create'))
            ->assertOk()
            ->assertSee('Use sample data to demonstrate this report')
            ->assertSee('report_type');

        $periods = [
            'daily' => ['2026-12-01', '2026-12-07', 7],
            'weekly' => ['2026-10-01', '2026-12-31', 14],
            'monthly' => ['2025-01-01', '2026-12-31', 24],
            'quarterly' => ['2024-01-01', '2026-12-31', 12],
            'yearly' => ['2022-01-01', '2026-12-31', 5],
        ];

        foreach ($periods as $period => [$dateFrom, $dateTo, $expectedBuckets]) {
            $category = $period === 'yearly' ? 'inventory' : 'sales';
            $this->actingAs($owner)
                ->post(route('admin.sales_reports.store'), [
                    'report_category' => $category,
                    'report_type' => $period,
                    'sample_data' => 1,
                    'date_from' => $dateFrom,
                    'date_to' => $dateTo,
                ])
                ->assertRedirect();

            $report = SalesReport::where('report_type', $period)->firstOrFail();
            $this->assertSame('sample', $report->parameters['dataSource']);
            $this->assertCount($expectedBuckets, $report->parameters['salesTrend']['labels']);
            $this->assertGreaterThan(0, array_sum($report->parameters['salesTrend']['values']));
            $this->assertSame(5, count($report->parameters['topProducts']));
        }

        $inventoryReport = SalesReport::where('report_category', 'inventory')->firstOrFail();
        $this->actingAs($owner)
            ->get(route('admin.sales_reports.show', $inventoryReport->report_id))
            ->assertOk()
            ->assertSee('Sample data report.')
            ->assertSee('Current Inventory Snapshot')
            ->assertSee('Washed Sand');

        $this->assertDatabaseCount('sales_reports', 5);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('inventories', 0);
        $this->assertDatabaseCount('products', 0);
    }

    private function createOwner(): User
    {
        $employee = Employee::create([
            'fname' => 'Report',
            'lname' => 'Owner',
            'birthdate' => '1985-01-01',
            'contact_number' => '09123456789',
            'email' => 'report-owner@example.test',
            'city' => 'Davao City',
            'province' => 'Davao del Sur',
            'position' => 'Admin',
            'salary' => 0,
            'status' => 'Active',
        ]);

        return User::create([
            'username' => 'report-owner',
            'password' => 'password',
            'role' => RoleAccess::OWNER,
            'emp_id' => $employee->emp_id,
        ]);
    }

    private function createProductWithStock(int $stock, string $name = 'Report Sand'): Product
    {
        $supplier = Supplier::create([
            'company_name' => 'Report Supplier',
            'email' => 'report-supplier-'.strtolower(str_replace(' ', '-', $name)).'@example.test',
            'contact_number' => '09123456789',
            'street' => 'Main Street',
            'city' => 'Davao City',
            'province' => 'Davao del Sur',
            'prod_type' => 'Sand',
        ]);
        $product = Product::create([
            'name' => $name,
            'category' => str_contains($name, 'Gravel') ? 'Gravel' : 'Sand',
            'unit' => 'cubic meter',
            'status' => 'Active',
            'supp_id' => $supplier->supp_id,
            'min_stock_level' => 2,
        ]);
        Inventory::create([
            'prod_id' => $product->prod_id,
            'curr_stock' => $stock,
            'move_type' => 'Stock_in',
            'stock_in' => $stock,
            'stock_out' => 0,
            'move_date' => '2026-12-01',
        ]);

        return $product;
    }

    private function createCompletedOrder(User $owner, Product $product, string $createdAt, int $quantity, int $total): void
    {
        $customer = Customer::create([
            'fname' => 'Report',
            'lname' => 'Customer',
            'birthdate' => '1990-01-01',
            'contact_number' => '09123456789',
            'email' => 'report-customer-'.str_replace([' ', ':', '-'], '', $createdAt).'@example.test',
            'city' => 'Davao City',
            'province' => 'Davao del Sur',
        ]);
        $orderId = DB::table('orders')->insertGetId([
            'cus_id' => $customer->cus_id,
            'created_by' => $owner->getKey(),
            'order_date' => $createdAt,
            'total_amount' => $total,
            'pay_status' => 'Paid',
            'order_status' => 'Completed',
            'order_type' => 'Retail',
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ], 'order_id');
        OrderDetail::create([
            'order_id' => $orderId,
            'prod_id' => $product->prod_id,
            'quantity' => $quantity,
            'unit_price' => $total / $quantity,
            'subtotal' => $total,
        ]);
    }
}
