<?php

namespace App\Http\Requests;

use App\Enums\AiTask;
use App\Models\AiProviderConfig;
use Closure;
use Illuminate\Support\Str;

class AiTaskRequest extends FormRequest
{
    /** The value that assigns Tesseract instead of a provider. */
    public const string TESSERACT = 'tesseract';

    public function rules(): array
    {
        return [
            'assignments' => ['required', 'array:' . implode(',', array_column(AiTask::cases(), 'value'))],
            'assignments.*' => ['nullable', $this->validateAssignment(...)],
        ];
    }

    private function validateAssignment(string $attribute, mixed $value, Closure $fail): void
    {
        $isOcr = Str::after($attribute, '.') === AiTask::Ocr->value;

        if ($value === self::TESSERACT) {
            if (! $isOcr) {
                $fail(__('Tesseract can only be used for reading images.'));
            } elseif (! tesseract_is_available()) {
                $fail(__('Tesseract is not available on this server.'));
            }

            return;
        }

        /** @var AiProviderConfig|null $provider */
        $provider = is_int($value) ? $this->user()?->aiProviderConfigs()->find($value) : null;

        if ($provider === null) {
            $fail(__('The selected AI provider does not exist.'));
        } elseif ($isOcr && ! $provider->canReadImages()) {
            $fail(__('The selected AI provider cannot read images.'));
        }
    }
}
