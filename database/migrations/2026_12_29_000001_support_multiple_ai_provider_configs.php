<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('ai_provider_configs', function (Blueprint $table) {
            $table->string('name')->nullable()->after('user_id');
            $table->boolean('is_default')->default(false)->after('vision_enabled');
            $table->text('api_key')->nullable()->change();
        });

        // The lowest ID is the one used before defaults existed
        $defaultIds = DB::table('ai_provider_configs')->groupBy('user_id')->selectRaw('MIN(id) as id')->pluck('id');
        DB::table('ai_provider_configs')->whereIn('id', $defaultIds)->update(['is_default' => true]);
    }

    public function down(): void
    {
        // The encrypted cast reads this back as an empty key
        DB::table('ai_provider_configs')->whereNull('api_key')->update(['api_key' => Crypt::encryptString('')]);

        Schema::table('ai_provider_configs', function (Blueprint $table) {
            $table->text('api_key')->nullable(false)->change();
            $table->dropColumn(['name', 'is_default']);
        });
    }
};
