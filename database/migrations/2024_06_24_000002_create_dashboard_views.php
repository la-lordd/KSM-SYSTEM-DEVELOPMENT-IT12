<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class CreateDashboardViews extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        $replaceExistingViews = DB::getDriverName() !== 'sqlite';
        if (! $replaceExistingViews) {
            DB::statement('DROP VIEW IF EXISTS vw_sales_analytics');
            DB::statement('DROP VIEW IF EXISTS vw_inventory_analytics');
        }

        $createView = $replaceExistingViews ? 'CREATE OR REPLACE VIEW' : 'CREATE VIEW';

        DB::statement("
            {$createView} vw_sales_analytics AS
            SELECT
                DATE(o.created_at) as sale_date,
                COUNT(DISTINCT o.order_id) as order_count,
                SUM(o.total_amount) as revenue,
                SUM(od.quantity) as items_sold,
                p.category as product_category
            FROM orders o
            JOIN order_details od ON o.order_id = od.order_id
            JOIN products p ON od.prod_id = p.prod_id
            WHERE o.order_status = 'Completed'
            GROUP BY DATE(o.created_at), p.category
            ORDER BY sale_date DESC
        ");

        DB::statement("
            {$createView} vw_inventory_analytics AS
            SELECT
                p.prod_id,
                p.name as product_name,
                p.category,
                i.curr_stock as current_stock,
                i.move_date as last_updated,
                CASE
                    WHEN i.curr_stock <= 10 THEN 'Low'
                    WHEN i.curr_stock <= 20 THEN 'Medium'
                    ELSE 'Good'
                END as stock_status,
                COUNT(od.detail_id) as times_ordered
            FROM products p
            LEFT JOIN (
                SELECT prod_id, MAX(inv_id) as inv_id
                FROM inventories
                GROUP BY prod_id
            ) latest_inventory ON p.prod_id = latest_inventory.prod_id
            LEFT JOIN inventories i ON i.inv_id = latest_inventory.inv_id
            LEFT JOIN order_details od ON p.prod_id = od.prod_id
            GROUP BY p.prod_id, p.name, p.category, i.curr_stock, i.move_date
            ORDER BY times_ordered DESC
        ");
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        if (config('database.platform') !== 'tidb') {
            if (DB::getDriverName() === 'pgsql') {
                DB::unprepared('DROP TRIGGER IF EXISTS trg_after_order_complete ON orders');
                DB::unprepared('DROP TRIGGER IF EXISTS trg_after_inventory_update ON inventories');
                DB::unprepared('DROP FUNCTION IF EXISTS notify_order_completed()');
                DB::unprepared('DROP FUNCTION IF EXISTS notify_low_inventory()');
            } else {
                DB::unprepared('DROP TRIGGER IF EXISTS trg_after_order_complete');
                DB::unprepared('DROP TRIGGER IF EXISTS trg_after_inventory_update');
            }
        }

        DB::statement('DROP VIEW IF EXISTS vw_sales_analytics');
        DB::statement('DROP VIEW IF EXISTS vw_inventory_analytics');
    }
}
