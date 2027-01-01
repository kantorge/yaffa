<?php

namespace App\Services;

use App\Enums\AiTask;
use App\Models\AiProviderConfig;
use App\Models\AiTaskAssignment;
use App\Models\User;
use LogicException;

/**
 * The only place that picks the AI provider of a task.
 */
class AiTaskProviderResolver
{
    /**
     * The assigned provider, or the user's default one. Null if the user has no providers.
     */
    public function providerFor(User $user, AiTask $task): ?AiProviderConfig
    {
        if ($task === AiTask::Ocr) {
            throw new LogicException('Image reading may exclude AI providers, use ocrChoice().');
        }

        return $this->assignment($user, $task)->aiProviderConfig ?? $this->defaultProvider($user);
    }

    /**
     * What may read the user's images. An assigned engine is strict: nothing else may be used instead of it.
     * Unassigned means Tesseract, then the default provider if it can read images.
     *
     * @return array{allowTesseract: bool, provider: AiProviderConfig|null}
     */
    public function ocrChoice(User $user): array
    {
        $assignment = $this->assignment($user, AiTask::Ocr);

        if ($assignment === null) {
            return ['allowTesseract' => true, 'provider' => $this->defaultProvider($user)];
        }

        return ['allowTesseract' => $assignment->aiProviderConfig === null, 'provider' => $assignment->aiProviderConfig];
    }

    private function assignment(User $user, AiTask $task): ?AiTaskAssignment
    {
        return $user->aiTaskAssignments()->with('aiProviderConfig')->where('task', $task)->first();
    }

    private function defaultProvider(User $user): ?AiProviderConfig
    {
        return $user->defaultAiProviderConfig()->first();
    }
}
