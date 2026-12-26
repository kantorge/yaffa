<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How the cash plan treats an account. Independent flags, so later ones can combine with them:
 * - cash_plan_included: false = no band review and no verdict (the account stays in the forecast);
 * - cash_plan_credit_line: the band is a credit limit, [-limit, 0]. Ignored when not included.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->boolean('cash_plan_included')->default(true)->after('cash_band_max');
            $table->boolean('cash_plan_credit_line')->default(false)->after('cash_plan_included');
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn(['cash_plan_included', 'cash_plan_credit_line']);
        });
    }
};
