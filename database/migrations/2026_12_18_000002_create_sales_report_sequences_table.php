<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_report_sequences', function (Blueprint $table) {
            $table->string('report_category');
            $table->date('date_from');
            $table->date('date_to');
            $table->unsignedInteger('last_sequence')->default(0);
            $table->primary(['report_category', 'date_from', 'date_to']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_report_sequences');
    }
};
