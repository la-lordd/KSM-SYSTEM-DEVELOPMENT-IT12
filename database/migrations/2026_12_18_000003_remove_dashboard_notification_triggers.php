<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (config('database.platform') === 'tidb') {
            return;
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_after_order_complete ON orders');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_after_inventory_update ON inventories');
            DB::unprepared('DROP FUNCTION IF EXISTS notify_order_completed()');
            DB::unprepared('DROP FUNCTION IF EXISTS notify_low_inventory()');

            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS trg_after_order_complete');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_after_inventory_update');
    }

    public function down(): void
    {
        // Notification behavior lives in Eloquent events; do not recreate triggers.
    }
};
