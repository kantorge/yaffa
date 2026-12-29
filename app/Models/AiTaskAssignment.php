<?php

namespace App\Models;

use App\Enums\AiTask;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The provider a user chose for a task. Without a row, the task is not assigned. Without a provider, the row
 * means Tesseract, which is valid for AiTask::Ocr only.
 *
 * @property int $id
 * @property int $user_id
 * @property AiTask $task
 * @property int|null $ai_provider_config_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read AiProviderConfig|null $aiProviderConfig
 * @mixin \Eloquent
 */
#[Fillable('task', 'ai_provider_config_id')]
class AiTaskAssignment extends Model
{
    protected function casts(): array
    {
        return [
            'task' => AiTask::class,
        ];
    }

    /**
     * @return BelongsTo<AiProviderConfig, $this>
     */
    public function aiProviderConfig(): BelongsTo
    {
        return $this->belongsTo(AiProviderConfig::class);
    }
}
