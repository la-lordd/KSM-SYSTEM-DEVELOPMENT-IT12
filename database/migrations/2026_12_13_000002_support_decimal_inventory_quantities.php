<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('order_details', function (Blueprint $table) {
            $table->decimal('quantity', 12, 2)->change();
        });

        Schema::table('inventories', function (Blueprint $table) {
            $table->decimal('curr_stock', 12, 2)->change();
            $table->decimal('stock_in', 12, 2)->default(0)->change();
            $table->decimal('stock_out', 12, 2)->default(0)->change();
        });

        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->decimal('quantity', 12, 2)->change();
            $table->decimal('received_quantity', 12, 2)->default(0)->change();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->decimal('min_stock_level', 12, 2)->default(0)->change();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('order_details', function (Blueprint $table) {
            $table->unsignedInteger('quantity')->change();
        });

        Schema::table('inventories', function (Blueprint $table) {
            $table->integer('curr_stock')->change();
            $table->integer('stock_in')->default(0)->change();
            $table->integer('stock_out')->default(0)->change();
        });

        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->unsignedInteger('quantity')->change();
            $table->unsignedInteger('received_quantity')->default(0)->change();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('min_stock_level')->default(10)->change();
        });
    }
};
