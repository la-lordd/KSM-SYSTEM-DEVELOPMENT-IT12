<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'sku')) {
                $table->string('sku')->nullable();
            }

            if (! Schema::hasColumn('products', 'archived_at')) {
                $table->timestamp('archived_at')->nullable()->index();
            }
        });

        DB::table('products')
            ->whereNull('sku')
            ->orderBy('prod_id')
            ->chunkById(100, function ($products): void {
                foreach ($products as $product) {
                    DB::table('products')
                        ->where('prod_id', $product->prod_id)
                        ->update(['sku' => 'SKU-'.str_pad((string) $product->prod_id, 6, '0', STR_PAD_LEFT)]);
                }
            }, 'prod_id');

        Schema::table('products', function (Blueprint $table) {
            $table->unique('sku');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['sku']);
            $table->dropIndex(['archived_at']);
            $table->dropColumn(['sku', 'archived_at']);
        });
    }
};
