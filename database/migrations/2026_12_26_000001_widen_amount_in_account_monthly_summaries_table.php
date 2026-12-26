<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An opening balance (DECIMAL(30,10)) is stored as a summary row, but DECIMAL(14,4) can't hold
 * its whole range: the account's summary calculation failed from 10 billion.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('account_monthly_summaries', function (Blueprint $table) {
            $table->decimal('amount', 30, 4)->change();
        });
    }

    public function down(): void
    {
        Schema::table('account_monthly_summaries', function (Blueprint $table) {
            $table->decimal('amount', 14, 4)->change();
        });
    }
};
