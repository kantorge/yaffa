<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        // No row means that the task is not assigned
        Schema::create('ai_task_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('task', 50); // App\Enums\AiTask
            // Null means Tesseract, for the OCR task only
            $table->foreignId('ai_provider_config_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'task']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_task_assignments');
    }
};
