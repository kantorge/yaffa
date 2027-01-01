<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * The recharge tracking start date hides older recharge activity from the reports.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->date('recharge_start_date')
                ->nullable()
                ->after('auto_merge_standard_transaction_items');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('recharge_start_date');
        });
    }
};
