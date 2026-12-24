<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Splits account balance summary rows by flow (income, expense, transfer, investment), so
 * the cash plan can show them separately. NULL for the opening balance and investment_value rows, and for
 * rows written before this column existed until the summaries are rebuilt (see UPGRADE.md).
 * Readers that sum every row, such as the cash flow report, are unaffected.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('account_monthly_summaries', function (Blueprint $table) {
            $table->string('flow', 16)->nullable()->after('data_type');
        });
    }

    public function down(): void
    {
        Schema::table('account_monthly_summaries', function (Blueprint $table) {
            $table->dropColumn('flow');
        });
    }
};
