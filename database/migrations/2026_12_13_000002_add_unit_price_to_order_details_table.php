<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_details', function (Blueprint $table) {
            if (! Schema::hasColumn('order_details', 'unit_price')) {
                $table->decimal('unit_price', 10, 2)->nullable();
            }
        });

        DB::table('order_details')
            ->whereNull('unit_price')
            ->orderBy('detail_id')
            ->chunkById(100, function ($details): void {
                foreach ($details as $detail) {
                    $unitPrice = $detail->quantity > 0
                        ? round($detail->subtotal / $detail->quantity, 2)
                        : 0;

                    DB::table('order_details')
                        ->where('detail_id', $detail->detail_id)
                        ->update(['unit_price' => $unitPrice]);
                }
            }, 'detail_id');
    }

    public function down(): void
    {
        Schema::table('order_details', function (Blueprint $table) {
            $table->dropColumn('unit_price');
        });
    }
};
