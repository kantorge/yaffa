<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('ai_user_settings', function (Blueprint $table) {
            $table->dropColumn('prompt_chat_history_enabled');
        });
    }

    /**
     * The users' choices are not restored, only the column with its default.
     */
    public function down(): void
    {
        Schema::table('ai_user_settings', function (Blueprint $table) {
            $table->boolean('prompt_chat_history_enabled')->default(true)->after('ai_enabled');
        });
    }
};
