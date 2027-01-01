<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * How far from zero the balance of a settled claim may be, in this currency. NULL means that it
     * is derived from the decimal precision of the currency.
     */
    public function up(): void
    {
        Schema::table('currencies', function (Blueprint $table): void {
            $table->decimal('recharge_tolerance', 12, 4)->nullable()->after('detailed_decimal_precision');
        });
    }

    public function down(): void
    {
        Schema::table('currencies', function (Blueprint $table): void {
            $table->dropColumn('recharge_tolerance');
        });
    }
};
