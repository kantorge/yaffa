<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The cash plan's per-account band: the minimum is a buffer to keep, the maximum is the level
 * above which money is idle. Both are in the account's currency; NULL means no band is stored.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->decimal('cash_band_min', 30, 10)->nullable()->after('opening_balance');
            $table->decimal('cash_band_max', 30, 10)->nullable()->after('cash_band_min');
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn(['cash_band_min', 'cash_band_max']);
        });
    }
};
