<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Payment;
use App\Models\Pricing;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Support\RoleAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\ProductSeeder;
use Database\Seeders\CustomerSeeder;
use Tests\TestCase;

class PurchaseOrderReceivingTest extends TestCase
{
    use RefreshDatabase;

    public function test_low_stock_alerts_use_the_product_minimum_level(): void
    {
        $supplier = Supplier::create([
            'company_name' => 'KSM Supplier',
            'email' => 'supplier@example.test',
            'contact_number' => '09123456789',
            'street' => 'Main Street',
            'city' => 'Manila',
            'province' => 'Metro Manila',
            'prod_type' => 'Sand',
        ]);
        $lowStockProduct = Product::create([
            'name' => 'Low Stock Sand',
            'category' => 'Sand',
            'unit' => 'cubic meter',
            'status' => 'Active',
            'supp_id' => $supplier->supp_id,
            'min_stock_level' => 5,
        ]);
        $inStockProduct = Product::create([
            'name' => 'Available Gravel',
            'category' => 'Gravel',
            'unit' => 'cubic meter',
            'status' => 'Active',
            'supp_id' => $supplier->supp_id,
            'min_stock_level' => 5,
        ]);
        foreach ([[$lowStockProduct, 5], [$inStockProduct, 6]] as [$product, $quantity]) {
            Inventory::create([
                'prod_id' => $product->prod_id,
                'curr_stock' => $quantity,
                'move_type' => 'Stock_in',
                'stock_in' => $quantity,
                'stock_out' => 0,
                'move_date' => now(),
            ]);
        }
        $admin = User::create([
            'username' => 'admin',
            'password' => 'password',
            'role' => RoleAccess::OWNER,
            'emp_id' => $this->createEmployee('admin-staff@example.test')->emp_id,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.inventories.low_stock_alerts'))
            ->assertOk()
            ->assertSee('Low Stock Sand')
            ->assertDontSee('Available Gravel');
    }

    public function test_partial_receipts_update_stock_and_cannot_exceed_the_ordered_quantity(): void
    {
        $supplier = Supplier::create([
            'company_name' => 'KSM Supplier',
            'email' => 'supplier@example.test',
            'contact_number' => '09123456789',
            'street' => 'Main Street',
            'city' => 'Manila',
            'province' => 'Metro Manila',
            'prod_type' => 'Sand',
        ]);
        $product = Product::create([
            'name' => 'Washed Sand',
            'category' => 'Sand',
            'unit' => 'cubic meter',
            'status' => 'Active',
            'supp_id' => $supplier->supp_id,
            'min_stock_level' => 3,
        ]);
        $employee = $this->createEmployee('admin-staff@example.test');
        $admin = User::create([
            'username' => 'admin',
            'password' => 'password',
            'role' => RoleAccess::OWNER,
            'emp_id' => $employee->emp_id,
        ]);
        Inventory::create([
            'prod_id' => $product->prod_id,
            'curr_stock' => 4,
            'move_type' => 'Stock_in',
            'stock_in' => 4,
            'stock_out' => 0,
            'move_date' => now(),
        ]);

        $this->actingAs($admin)->post(route('admin.purchase-orders.store'), [
            'supp_id' => $supplier->supp_id,
            'order_date' => now()->toDateString(),
            'items' => [
                [
                    'prod_id' => $product->prod_id,
                    'quantity' => 10,
                    'unit_cost' => 25,
                ],
            ],
        ])->assertRedirect();

        $purchaseOrder = PurchaseOrder::firstOrFail();
        $item = $purchaseOrder->items()->firstOrFail();

        $this->post(route('admin.purchase-orders.receive', $purchaseOrder), [
            'received' => [$item->getKey() => 0],
        ])->assertSessionHasErrors('received');
        $this->assertDatabaseHas('purchase_orders', [
            'purchase_order_id' => $purchaseOrder->getKey(),
            'status' => 'Ordered',
        ]);

        $this->post(route('admin.purchase-orders.receive', $purchaseOrder), [
            'received' => [$item->getKey() => 6],
        ])->assertRedirect();

        $this->assertDatabaseHas('purchase_orders', [
            'purchase_order_id' => $purchaseOrder->getKey(),
            'status' => 'Partially Received',
        ]);
        $this->assertDatabaseHas('purchase_order_items', [
            'purchase_order_item_id' => $item->getKey(),
            'received_quantity' => 6,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'delivery.received',
            'subject_type' => 'Purchase Order',
            'subject_id' => (string) $purchaseOrder->getKey(),
        ]);
        $this->assertSame(10.0, (float) $product->fresh()->getStockAttribute());

        $this->post(route('admin.purchase-orders.receive', $purchaseOrder), [
            'received' => [$item->getKey() => 5],
        ])->assertSessionHasErrors();

        $this->assertSame(10.0, (float) $product->fresh()->getStockAttribute());

        $this->post(route('admin.purchase-orders.receive', $purchaseOrder), [
            'received' => [$item->getKey() => 4],
        ])->assertRedirect();

        $this->assertDatabaseHas('purchase_orders', [
            'purchase_order_id' => $purchaseOrder->getKey(),
            'status' => 'Received',
        ]);
        $this->assertSame(14.0, (float) $product->fresh()->getStockAttribute());
    }

    public function test_decimal_supplier_receipts_update_decimal_inventory(): void
    {
        $supplier = Supplier::create([
            'company_name' => 'Decimal Supplier',
            'email' => 'decimal-supplier@example.test',
            'contact_number' => '09123456789',
            'street' => 'Main Street',
            'city' => 'Manila',
            'province' => 'Metro Manila',
            'prod_type' => 'Sand',
        ]);
        $product = Product::create([
            'name' => 'Washed Sand',
            'category' => 'Sand',
            'unit' => 'cubic meter',
            'status' => 'Active',
            'supp_id' => $supplier->supp_id,
            'min_stock_level' => 1.5,
        ]);
        Inventory::create([
            'prod_id' => $product->prod_id,
            'curr_stock' => 2.25,
            'move_type' => 'Stock_in',
            'stock_in' => 2.25,
            'stock_out' => 0,
            'move_date' => now(),
        ]);
        $owner = $this->createUser('owner', RoleAccess::OWNER, 'Admin');

        $this->actingAs($owner)->post(route('admin.purchase-orders.store'), [
            'supp_id' => $supplier->supp_id,
            'order_date' => now()->toDateString(),
            'items' => [[
                'prod_id' => $product->prod_id,
                'quantity' => 3.5,
                'unit_cost' => 250,
            ]],
        ])->assertRedirect();

        $purchaseOrder = PurchaseOrder::firstOrFail();
        $item = $purchaseOrder->items()->firstOrFail();

        $this->post(route('admin.purchase-orders.receive', $purchaseOrder), [
            'received' => [$item->getKey() => 1.25],
        ])->assertRedirect();

        $this->assertSame(3.5, (float) $product->fresh()->getStockAttribute());
        $this->assertSame(1.25, (float) $item->fresh()->received_quantity);
    }

    public function test_staff_login_requires_a_matching_password(): void
    {
        $employee = $this->createEmployee('staff@example.test');
        User::create([
            'username' => 'staff',
            'password' => 'correct-password',
            'role' => RoleAccess::CASHIER,
            'emp_id' => $employee->emp_id,
        ]);

        $this->post('/login', [
            'email' => $employee->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();

        $this->post('/login', [
            'email' => $employee->email,
            'password' => 'correct-password',
        ])->assertRedirect('/admin/dashboard');

        $this->assertAuthenticated();
        $this->get('/admin/employees')->assertRedirect('/admin/dashboard');
    }

    public function test_inventory_clerks_can_view_purchase_orders(): void
    {
        $employee = $this->createEmployee('clerk@example.test', 'Inventory Clerk');
        $clerk = User::create([
            'username' => 'clerk',
            'password' => 'password',
            'role' => RoleAccess::INVENTORY_CLERK,
            'emp_id' => $employee->emp_id,
        ]);

        $this->actingAs($clerk)
            ->get(route('admin.purchase-orders.index'))
            ->assertOk();
    }

    public function test_database_backup_requires_mysql_or_mariadb(): void
    {
        config(['database.default' => 'sqlite']);

        $this->artisan('database:backup')
            ->expectsOutput('Database backups require a MySQL or MariaDB connection.')
            ->assertExitCode(1);
    }

    public function test_inventory_clerk_can_record_stock_movements_but_cannot_create_products_or_purchase_orders(): void
    {
        $clerk = $this->createUser('inventory-clerk', RoleAccess::INVENTORY_CLERK, 'Inventory Clerk');
        $supplier = Supplier::create([
            'company_name' => 'KSM Supplier',
            'email' => 'supplier@example.test',
            'contact_number' => '09123456789',
            'street' => 'Main Street',
            'city' => 'Manila',
            'province' => 'Metro Manila',
            'prod_type' => 'Sand',
        ]);
        $product = Product::create([
            'name' => 'Stock Movement Sand',
            'category' => 'Sand',
            'unit' => 'cubic meter',
            'status' => 'Active',
            'supp_id' => $supplier->supp_id,
            'min_stock_level' => 3,
        ]);

        $this->actingAs($clerk)
            ->post(route('admin.products.store'), [])
            ->assertRedirect(route('admin.dashboard'));
        $this->post(route('admin.purchase-orders.store'), [])
            ->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.inventories.create'))->assertOk();
        $this->post(route('admin.inventories.store'), [
            'prod_id' => $product->prod_id,
            'move_type' => 'Stock_in',
            'quantity' => 4,
            'move_date' => now()->toDateString(),
        ])->assertRedirect(route('admin.inventories.index'));

        $this->assertSame(4.0, (float) $product->fresh()->getStockAttribute());
    }

    public function test_store_manager_can_monitor_staff_without_user_management_access(): void
    {
        $manager = $this->createUser('manager', RoleAccess::STORE_MANAGER, 'Manager');

        $this->actingAs($manager)
            ->get(route('admin.staff-monitoring'))
            ->assertOk()
            ->assertSee('Staff Activity')
            ->assertSee('Member');
        $this->get(route('admin.employees.index'))
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_cashiers_can_view_active_products_without_inventory_controls(): void
    {
        $supplier = Supplier::create([
            'company_name' => 'Private Supplier',
            'email' => 'supplier@example.test',
            'contact_number' => '09123456789',
            'street' => 'Main Street',
            'city' => 'Manila',
            'province' => 'Metro Manila',
            'prod_type' => 'Sand',
        ]);
        Product::create([
            'name' => 'Available Sand',
            'category' => 'Sand',
            'unit' => 'cubic meter',
            'status' => 'Active',
            'supp_id' => $supplier->supp_id,
            'min_stock_level' => 3,
        ]);
        Product::create([
            'name' => 'Inactive Gravel',
            'category' => 'Gravel',
            'unit' => 'cubic meter',
            'status' => 'Inactive',
            'supp_id' => $supplier->supp_id,
            'min_stock_level' => 3,
        ]);
        $cashier = $this->createUser('cashier', RoleAccess::CASHIER, 'Cashier');

        $this->actingAs($cashier)
            ->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('Products Management')
            ->assertSee('Available Sand')
            ->assertDontSee('Inactive Gravel')
            ->assertDontSee('Private Supplier')
            ->assertDontSee('Add New Product')
            ->assertDontSee('Low Stock Alerts');
    }

    public function test_cashier_cannot_change_product_pricing_or_inventory(): void
    {
        $supplier = Supplier::create([
            'company_name' => 'Private Supplier',
            'email' => 'cashier-lock-supplier@example.test',
            'contact_number' => '09123456789',
            'street' => 'Main Street',
            'city' => 'Manila',
            'province' => 'Metro Manila',
            'prod_type' => 'Sand',
        ]);
        $product = Product::create([
            'name' => 'Protected Sand',
            'category' => 'Sand',
            'unit' => 'cubic meter',
            'status' => 'Active',
            'supp_id' => $supplier->supp_id,
            'min_stock_level' => 1,
        ]);
        Pricing::create([
            'prod_id' => $product->prod_id,
            'original_price' => 50,
            'selling_price' => 75,
            'markup' => 25,
            'start_date' => now()->toDateString(),
        ]);
        Inventory::create([
            'prod_id' => $product->prod_id,
            'curr_stock' => 4,
            'move_type' => 'Stock_in',
            'stock_in' => 4,
            'stock_out' => 0,
            'move_date' => now(),
        ]);
        $cashier = $this->createUser('cashier', RoleAccess::CASHIER, 'Cashier');

        $this->actingAs($cashier)
            ->put(route('admin.products.update', $product), [
                'name' => 'Protected Sand',
                'category' => 'Sand',
                'unit' => 'cubic meter',
                'status' => 'Active',
                'selling_price' => 1,
            ])
            ->assertRedirect(route('admin.dashboard'));
        $this->post(route('admin.inventories.store'), [
            'prod_id' => $product->prod_id,
            'move_type' => 'Stock_out',
            'quantity' => 4,
            'move_date' => now()->toDateString(),
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertSame(75.0, (float) $product->fresh()->price);
        $this->assertSame(4.0, (float) $product->fresh()->getStockAttribute());
    }

    public function test_cashier_product_catalog_shows_an_empty_state_when_no_products_exist(): void
    {
        $cashier = $this->createUser('cashier', RoleAccess::CASHIER, 'Cashier');

        $this->actingAs($cashier)
            ->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('No products found for the selected filters.');
    }

    public function test_owner_and_manager_can_open_the_products_page(): void
    {
        $owner = $this->createUser('owner', RoleAccess::OWNER, 'Admin');
        $manager = $this->createUser('manager', RoleAccess::STORE_MANAGER, 'Manager');

        $this->actingAs($owner)
            ->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('Products Management');

        $this->actingAs($manager)
            ->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('Products Management');
    }

    public function test_demo_customers_are_available_for_pos_and_seeding_is_idempotent(): void
    {
        $this->seed(CustomerSeeder::class);
        $this->assertSame(3, Customer::count());

        $this->seed(CustomerSeeder::class);
        $this->assertSame(3, Customer::count());

        $cashier = $this->createUser('cashier', RoleAccess::CASHIER, 'Cashier');
        $this->actingAs($cashier)
            ->get(route('admin.orders.create'))
            ->assertOk()
            ->assertSee('Walk-in Customer')
            ->assertSee('Demo Contractor')
            ->assertSee('Demo Customer');
    }

    public function test_cashier_can_create_a_customer_record_without_creating_a_login_account(): void
    {
        $cashier = $this->createUser('cashier', RoleAccess::CASHIER, 'Cashier');

        $this->actingAs($cashier)
            ->get(route('admin.customers.create', ['return_to' => 'sale']))
            ->assertOk()
            ->assertSee('does not create a login account');

        $response = $this->post(route('admin.customers.store'), [
            'fname' => 'Jamie',
            'lname' => 'Customer',
            'birthdate' => '1990-01-01',
            'contact_number' => '09123456780',
            'email' => 'jamie@example.test',
            'city' => 'Manila',
            'province' => 'Metro Manila',
            'country' => 'Philippines',
            'return_to' => 'sale',
        ]);

        $customer = Customer::where('email', 'jamie@example.test')->firstOrFail();
        $response->assertRedirect(route('admin.orders.create', ['customer_id' => $customer->cus_id]))
            ->assertSessionHas('success', 'Customer created. No login account was created.');
        $this->assertSame(1, User::count());

        $this->get(route('admin.orders.create', ['customer_id' => $customer->cus_id]))
            ->assertOk()
            ->assertSee('value="'.$customer->cus_id.'" selected', false);

        $this->get(route('admin.customers.index'))
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_delivery_drivers_do_not_sign_in_to_the_system(): void
    {
        $employee = $this->createEmployee('driver@example.test', 'Driver');
        User::create([
            'username' => 'driver',
            'password' => 'password',
            'role' => RoleAccess::CASHIER,
            'emp_id' => $employee->emp_id,
        ]);

        $this->post('/login', [
            'email' => $employee->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_role_dashboards_and_navigation_are_separated(): void
    {
        $owner = $this->createUser('owner', RoleAccess::OWNER, 'Admin');
        $manager = $this->createUser('manager', RoleAccess::STORE_MANAGER, 'Manager');
        $cashier = $this->createUser('cashier', RoleAccess::CASHIER, 'Cashier');
        $inventoryClerk = $this->createUser('inventory', RoleAccess::INVENTORY_CLERK, 'Inventory Clerk');

        $this->actingAs($owner)
            ->get(route('admin.employees.index'))
            ->assertOk();

        $this->actingAs($manager)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Store Manager Dashboard')
            ->assertDontSee('User Management');
        $this->get(route('admin.employees.index'))
            ->assertRedirect(route('admin.dashboard'));

        $this->actingAs($cashier)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Cashier Dashboard')
            ->assertDontSee('Employees');
        $this->get(route('admin.inventories.index'))
            ->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.purchase-orders.index'))
            ->assertRedirect(route('admin.dashboard'));

        $this->actingAs($inventoryClerk)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Inventory Clerk Dashboard')
            ->assertDontSee('My Sales');
        $this->get(route('admin.orders.create'))
            ->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.purchase-orders.index'))
            ->assertOk();
    }

    public function test_sales_dashboards_show_average_sale_and_cashier_metrics_are_private(): void
    {
        $cashier = $this->createUser('cashier', RoleAccess::CASHIER, 'Cashier');
        $otherCashier = $this->createUser('other-cashier', RoleAccess::CASHIER, 'Cashier');
        $manager = $this->createUser('manager', RoleAccess::STORE_MANAGER, 'Manager');
        $owner = $this->createUser('owner', RoleAccess::OWNER, 'Admin');
        $customer = $this->createCustomer('analytics-customer@example.test');

        foreach ([[$cashier, 100], [$cashier, 200], [$otherCashier, 10000]] as [$creator, $amount]) {
            $orderId = $this->createOrderRecord($creator, $customer);
            \Illuminate\Support\Facades\DB::table('orders')
                ->where('order_id', $orderId)
                ->update([
                    'order_status' => 'Completed',
                    'total_amount' => $amount,
                    'order_date' => now(),
                ]);
        }

        $this->actingAs($cashier)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Average Sale Today')
            ->assertSee('₱150.00')
            ->assertDontSee('₱3,433.33');

        $this->actingAs($manager)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee("Today's Average Sale")
            ->assertSee('₱3,433.33')
            ->assertSee('Completed Sales Trend');

        $this->actingAs($owner)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Average Sale Today')
            ->assertSee('₱3,433.33')
            ->assertSee('Monthly Revenue Trend');
    }

    public function test_audit_logs_are_visible_only_to_owner(): void
    {
        $owner = $this->createUser('owner', RoleAccess::OWNER, 'Admin');
        $manager = $this->createUser('manager', RoleAccess::STORE_MANAGER, 'Manager');
        $cashier = $this->createUser('cashier', RoleAccess::CASHIER, 'Cashier');

        $this->actingAs($owner);
        AuditLog::create([
            'actor_user_id' => $owner->getKey(),
            'actor_name' => 'Staff Member',
            'actor_role' => RoleAccess::OWNER,
            'action' => 'product.archived',
            'subject_type' => 'Product',
            'subject_id' => '42',
            'description' => 'Product Washed Sand archived.',
        ]);

        $this->get(route('admin.audit-logs.index'))
            ->assertOk()
            ->assertSee('Product Washed Sand archived.')
            ->assertSee('Staff Member');

        $this->actingAs($manager)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('Recent Audit Activity')
            ->assertDontSee('Product Washed Sand archived.')
            ->assertDontSee('Audit Logs');

        $this->get(route('admin.audit-logs.index'))
            ->assertRedirect(route('admin.dashboard'));

        $this->actingAs($cashier)
            ->get(route('admin.audit-logs.index'))
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_cashier_cannot_view_another_cashiers_order(): void
    {
        $cashier = $this->createUser('cashier', RoleAccess::CASHIER, 'Cashier');
        $otherCashier = $this->createUser('other-cashier', RoleAccess::CASHIER, 'Cashier');
        $customer = $this->createCustomer('sale-customer@example.test');
        $orderId = \Illuminate\Support\Facades\DB::table('orders')->insertGetId([
            'cus_id' => $customer->cus_id,
            'created_by' => $otherCashier->getKey(),
            'order_date' => now(),
            'total_amount' => 100,
            'pay_status' => 'Unpaid',
            'order_status' => 'Pending',
            'order_type' => 'Retail',
            'created_at' => now(),
        ], 'order_id');

        $this->actingAs($cashier)
            ->get(route('admin.orders.show', $orderId))
            ->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.orders.receipt', $orderId))
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_cashier_order_list_only_contains_their_sales(): void
    {
        $cashier = $this->createUser('cashier', RoleAccess::CASHIER, 'Cashier');
        $otherCashier = $this->createUser('other-cashier', RoleAccess::CASHIER, 'Cashier');
        $visibleCustomer = $this->createCustomer('visible-sale@example.test');
        $visibleCustomer->update(['fname' => 'Visible', 'lname' => 'Customer']);
        $hiddenCustomer = $this->createCustomer('hidden-sale@example.test');
        $hiddenCustomer->update(['fname' => 'Hidden', 'lname' => 'Customer']);

        $visibleOrderId = $this->createOrderRecord($cashier, $visibleCustomer);
        $this->createOrderRecord($otherCashier, $hiddenCustomer);

        $response = $this->actingAs($cashier)
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('Visible Customer')
            ->assertDontSee('Hidden Customer');

        $this->assertSame(
            [$visibleOrderId],
            $response->viewData('orders')->getCollection()->pluck('order_id')->all()
        );
    }

    public function test_cashier_sales_are_attributed_to_the_logged_in_cashier(): void
    {
        $cashier = $this->createUser('cashier', RoleAccess::CASHIER, 'Cashier');
        $customer = $this->createCustomer('sale-customer@example.test');
        $supplier = Supplier::create([
            'company_name' => 'POS Supplier',
            'email' => 'pos-supplier@example.test',
            'contact_number' => '09123456789',
            'street' => 'Main Street',
            'city' => 'Manila',
            'province' => 'Metro Manila',
            'prod_type' => 'Sand',
        ]);
        $product = Product::create([
            'name' => 'Sale Sand',
            'category' => 'Sand',
            'unit' => 'cubic meter',
            'status' => 'Active',
            'supp_id' => $supplier->supp_id,
            'min_stock_level' => 1,
        ]);
        Pricing::create([
            'prod_id' => $product->prod_id,
            'original_price' => 50,
            'selling_price' => 75,
            'markup' => 25,
            'start_date' => now()->toDateString(),
        ]);
        Inventory::create([
            'prod_id' => $product->prod_id,
            'curr_stock' => 4,
            'move_type' => 'Stock_in',
            'stock_in' => 4,
            'stock_out' => 0,
            'move_date' => now(),
        ]);

        $this->actingAs($cashier)
            ->get(route('admin.orders.create'))
            ->assertOk()
            ->assertSee($product->sku)
            ->assertSee('Search by product name or code')
            ->assertSee('data-stock="4"', false);
        $orderFormData = [
            'cus_id' => $customer->cus_id,
            'pay_method' => 'Cash',
            'order_type' => 'Retail',
            'delivery_cost' => 10,
            'street' => '123 Main Street',
            'city' => 'Manila',
            'province' => 'Metro Manila',
            'special_instructions' => 'Call before delivery',
            'products' => [
                ['prod_id' => $product->prod_id, 'quantity' => 1],
            ],
        ];

        $this->post(route('admin.orders.calculate'), $orderFormData)
            ->assertOk()
            ->assertViewHas('orderData', fn (array $orderData) => $orderData['total_amount'] === 85.0);

        $this->post(route('admin.orders.store'), array_merge($orderFormData, [
            '_action' => 'edit',
            'amount_tendered' => 100,
        ]))->assertRedirect(route('admin.orders.create', ['restore' => 1]));

        $this->get(route('admin.orders.create', ['restore' => 1]))
            ->assertOk()
            ->assertSeeInOrder([
                'name="products[0][prod_id]"',
                'value="'.$product->prod_id.'"',
                'selected',
            ], false)
            ->assertSee('name="products[0][quantity]" class="form-control quantity-input" min="0" step="0.01" value="1"', false)
            ->assertSee('name="amount_tendered" value="100"', false)
            ->assertViewHas('formData', fn (array $formData) => $formData['cus_id'] == $customer->cus_id
                && $formData['street'] === '123 Main Street'
                && $formData['special_instructions'] === 'Call before delivery'
                && (float) $formData['amount_tendered'] === 100.0)
            ->assertViewHas('productRows', fn (array $productRows) => $productRows[0]['prod_id'] == $product->prod_id
                && (float) $productRows[0]['quantity'] === 1.0);

        $this->post(route('admin.orders.calculate'), array_merge($orderFormData, [
            'amount_tendered' => 100,
        ]))->assertOk()
            ->assertViewHas('orderData', fn (array $orderData) => (float) $orderData['amount_tendered'] === 100.0);

        $this->actingAs($cashier)->post(route('admin.orders.store'), [
            'cus_id' => $customer->cus_id,
            'pay_method' => 'Cash',
            'amount_tendered' => 100,
            'order_type' => 'Retail',
            'delivery_cost' => 10,
            'products' => [
                ['prod_id' => $product->prod_id, 'quantity' => 1],
            ],
        ])->assertRedirect();

        $order = Order::firstOrFail();
        $this->assertSame((int) $cashier->getKey(), (int) $order->created_by);
        $this->assertSame(75.0, (float) $order->total_amount);
        $this->assertSame(3.0, (float) $product->fresh()->getStockAttribute());
        $this->assertDatabaseHas('order_details', [
            'order_id' => $order->order_id,
            'prod_id' => $product->prod_id,
            'unit_price' => 75,
            'subtotal' => 75,
        ]);
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->order_id,
            'amount_paid' => 85,
            'change_amount' => 15,
            'outstanding_balance' => 0,
            'pay_status' => 'Paid',
        ]);
        $this->get(route('admin.orders.receipt', $order))
            ->assertOk()
            ->assertSee('SALES RECEIPT')
            ->assertSee('Sale Sand')
            ->assertSee('₱75.00');
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'sale.created',
            'subject_type' => 'Order',
            'subject_id' => (string) $order->order_id,
        ]);
        $this->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Print Receipt')
            ->assertSee('INV-'.$order->order_id);
    }

    public function test_failed_cashier_sale_does_not_create_order_or_change_stock(): void
    {
        $cashier = $this->createUser('cashier', RoleAccess::CASHIER, 'Cashier');
        $customer = $this->createCustomer('sale-customer@example.test');
        $supplier = Supplier::create([
            'company_name' => 'POS Supplier',
            'email' => 'pos-supplier@example.test',
            'contact_number' => '09123456789',
            'street' => 'Main Street',
            'city' => 'Manila',
            'province' => 'Metro Manila',
            'prod_type' => 'Sand',
        ]);
        $product = Product::create([
            'name' => 'Limited Sand',
            'category' => 'Sand',
            'unit' => 'cubic meter',
            'status' => 'Active',
            'supp_id' => $supplier->supp_id,
            'min_stock_level' => 1,
        ]);
        Pricing::create([
            'prod_id' => $product->prod_id,
            'original_price' => 50,
            'selling_price' => 75,
            'markup' => 25,
            'start_date' => now()->toDateString(),
        ]);
        Inventory::create([
            'prod_id' => $product->prod_id,
            'curr_stock' => 1,
            'move_type' => 'Stock_in',
            'stock_in' => 1,
            'stock_out' => 0,
            'move_date' => now(),
        ]);

        $this->actingAs($cashier)->post(route('admin.orders.store'), [
            'cus_id' => $customer->cus_id,
            'pay_method' => 'Cash',
            'amount_tendered' => 200,
            'order_type' => 'Retail',
            'products' => [
                ['prod_id' => $product->prod_id, 'quantity' => 2],
            ],
        ])->assertSessionHasErrors('products');

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(1.0, (float) $product->fresh()->getStockAttribute());
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_products_can_be_archived_and_restored_without_deleting_sales_history(): void
    {
        $manager = $this->createUser('manager', RoleAccess::STORE_MANAGER, 'Manager');
        $cashier = $this->createUser('cashier', RoleAccess::CASHIER, 'Cashier');
        $customer = $this->createCustomer('archive-customer@example.test');
        $supplier = Supplier::create([
            'company_name' => 'Archive Supplier',
            'email' => 'archive-supplier@example.test',
            'contact_number' => '09123456789',
            'street' => 'Main Street',
            'city' => 'Manila',
            'province' => 'Metro Manila',
            'prod_type' => 'Sand',
        ]);
        $product = Product::create([
            'name' => 'Archived Sand',
            'category' => 'Sand',
            'unit' => 'cubic meter',
            'status' => 'Active',
            'supp_id' => $supplier->supp_id,
            'min_stock_level' => 1,
        ]);
        $orderId = $this->createOrderRecord($cashier, $customer);
        OrderDetail::create([
            'order_id' => $orderId,
            'prod_id' => $product->prod_id,
            'quantity' => 1,
            'unit_price' => 75,
            'subtotal' => 75,
        ]);

        $this->actingAs($manager)
            ->delete(route('admin.products.destroy', $product))
            ->assertRedirect();
        $this->assertNotNull($product->fresh()->archived_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'product.archived',
            'subject_type' => 'Product',
            'subject_id' => (string) $product->prod_id,
        ]);
        $this->assertDatabaseHas('order_details', [
            'order_id' => $orderId,
            'prod_id' => $product->prod_id,
        ]);

        $this->actingAs($cashier)
            ->get(route('admin.products.index'))
            ->assertDontSee('Archived Sand');
        $this->get(route('admin.orders.create'))
            ->assertDontSee('Archived Sand');
        $this->post(route('admin.orders.store'), [
            'cus_id' => $customer->cus_id,
            'pay_method' => 'Cash',
            'amount_tendered' => 100,
            'order_type' => 'Retail',
            'products' => [
                ['prod_id' => $product->prod_id, 'quantity' => 1],
            ],
        ])->assertSessionHasErrors('products');
        $this->assertDatabaseCount('orders', 1);

        $this->actingAs($manager)
            ->post(route('admin.products.restore', $product))
            ->assertRedirect();
        $this->assertNull($product->fresh()->archived_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'product.restored',
            'subject_type' => 'Product',
            'subject_id' => (string) $product->prod_id,
        ]);
        $this->actingAs($cashier)
            ->get(route('admin.products.index'))
            ->assertSee('Archived Sand');
    }

    public function test_demo_product_seeder_is_repeatable_and_preserves_existing_products(): void
    {
        $this->seed(ProductSeeder::class);
        $productCount = Product::count();
        $washedSand = Product::where('name', 'Washed Sand')->firstOrFail();
        $washedSand->update(['min_stock_level' => 99]);

        $this->seed(ProductSeeder::class);

        $this->assertSame(19, $productCount);
        $this->assertSame($productCount, Product::count());
        $this->assertSame(99, (int) $washedSand->fresh()->min_stock_level);
        $this->assertSame(3.0, (float) Product::where('name', 'Crusher Run')->firstOrFail()->getStockAttribute());
    }

    private function createUser(string $username, string $role, string $position): User
    {
        $employee = $this->createEmployee($username.'@example.test', $position);

        return User::create([
            'username' => $username,
            'password' => 'password',
            'role' => $role,
            'emp_id' => $employee->emp_id,
        ]);
    }

    private function createOrderRecord(User $creator, Customer $customer): int
    {
        $orderId = \Illuminate\Support\Facades\DB::table('orders')->insertGetId([
            'cus_id' => $customer->cus_id,
            'created_by' => $creator->getKey(),
            'order_date' => now(),
            'total_amount' => 100,
            'pay_status' => 'Unpaid',
            'order_status' => 'Pending',
            'order_type' => 'Retail',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'order_id');

        \Illuminate\Support\Facades\DB::table('deliveries')->insert([
            'order_id' => $orderId,
            'delivery_status' => 'Pending',
            'delivery_cost' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $orderId;
    }

    private function createCustomer(string $email): Customer
    {
        return Customer::create([
            'fname' => 'Test',
            'lname' => 'Customer',
            'birthdate' => '1990-01-01',
            'contact_number' => '09123456789',
            'email' => $email,
            'city' => 'Manila',
            'province' => 'Metro Manila',
        ]);
    }

    private function createEmployee(string $email, string $position = 'Cashier'): Employee
    {
        return Employee::create([
            'fname' => 'Staff',
            'lname' => 'Member',
            'birthdate' => '1990-01-01',
            'contact_number' => '09123456789',
            'email' => $email,
            'street' => 'Main Street',
            'barangay' => 'Central',
            'city' => 'Manila',
            'province' => 'Metro Manila',
            'position' => $position,
            'salary' => 0,
            'hired_date' => now()->toDateString(),
            'status' => 'Active',
        ]);
    }
}
