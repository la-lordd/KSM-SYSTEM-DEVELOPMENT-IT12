<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->enum('position', ['Manager', 'Cashier', 'Driver', 'Laborer', 'Admin', 'Inventory Clerk'])
                ->default('Laborer')
                ->change();
        });
    }

    public function down(): void
    {
        DB::table('employees')->where('position', 'Inventory Clerk')->update(['position' => 'Laborer']);

        Schema::table('employees', function (Blueprint $table) {
            $table->enum('position', ['Manager', 'Cashier', 'Driver', 'Laborer', 'Admin'])
                ->default('Laborer')
                ->change();
        });
    }
};
