<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'updated_at')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->timestamp('updated_at')->nullable();
            });
        }

        if (DB::getDriverName() === 'mysql') {
            Schema::table('orders', function (Blueprint $table) {
                $table->enum('order_type', ['Online', 'Walk-in', 'Retail', 'Bulk'])->change();
            });
        }
    }

    public function down(): void
    {
        DB::table('orders')->where('order_type', 'Retail')->update(['order_type' => 'Walk-in']);
        DB::table('orders')->where('order_type', 'Bulk')->update(['order_type' => 'Online']);

        if (DB::getDriverName() === 'mysql') {
            Schema::table('orders', function (Blueprint $table) {
                $table->enum('order_type', ['Online', 'Walk-in'])->change();
            });
        }

        if (Schema::hasColumn('orders', 'updated_at')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('updated_at');
            });
        }
    }
};
