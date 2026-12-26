<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The cash flow of an investment transaction is price (DECIMAL(20,10)) times quantity
 * (DECIMAL(14,4)), which DECIMAL(12,4) can't hold from 100 million.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->decimal('cashflow_value', 30, 4)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->decimal('cashflow_value', 12, 4)->nullable()->change();
        });
    }
};
