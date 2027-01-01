<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('investments', function (Blueprint $table) {
            // Multiplier from the provider's quote unit to the investment currency, e.g. 0.01 for GBX -> GBP
            $table->decimal('provider_price_factor', 10, 6)->default(1)->after('investment_price_provider');
        });
    }

    public function down(): void
    {
        Schema::table('investments', function (Blueprint $table) {
            $table->dropColumn('provider_price_factor');
        });
    }
};
