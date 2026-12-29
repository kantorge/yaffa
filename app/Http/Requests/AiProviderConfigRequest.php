<?php

namespace App\Http\Requests;

use App\Exceptions\UnresolvableEndpointUrlException;
use App\Exceptions\UnsafeEndpointUrlException;
use App\Models\AiProviderConfig;
use App\Services\PublicEndpointUrlValidator;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

class AiProviderConfigRequest extends FormRequest
{
    private ?AiProviderConfig $storedConfig = null;

    /** Whether a partial update left out both the provider and the URL, before they were filled in. */
    private bool $omitsEndpoint = false;

    /** Sent by clients of the deprecated routes in place of a key they don't know. */
    private const string STORED_KEY_PLACEHOLDER = '__existing__';

    /**
     * PATCH /ai/providers takes only the changed fields. The model and the URL belong to the provider, so they
     * are kept only together with it.
     */
    protected function prepareForValidation(): void
    {
        $config = $this->route('aiProviderConfig');

        if (! $this->routeIs('api.v1.ai.providers.update') || ! $config instanceof AiProviderConfig) {
            return;
        }

        $this->omitsEndpoint = ! $this->hasAny(['provider', 'base_url']);
        $this->mergeIfMissing(['provider' => $config->provider]);

        if ($this->input('provider') === $config->provider) {
            $this->mergeIfMissing(['model' => $config->model, 'base_url' => $config->base_url]);
        }
    }

    public function rules(): array
    {
        $providerKeys = array_keys(config('ai-documents.providers', []));
        $isCustomModelProvider = $this->isCustomModelProvider((string) $this->input('provider'));

        return [
            'name' => ['nullable', 'string', 'max:' . self::DEFAULT_STRING_MAX_LENGTH],
            'provider' => [
                'required',
                'string',
                'max:' . self::DEFAULT_STRING_MAX_LENGTH, // Not really needed but for consistency
                Rule::in($providerKeys),
            ],
            'model' => [
                'required',
                'string',
                'max:' . self::DEFAULT_STRING_MAX_LENGTH, // Not really needed but for consistency
                function ($attribute, $value, $fail) {
                    $provider = $this->input('provider');
                    if ($this->isCustomModelProvider((string) $provider)) {
                        return;
                    }

                    $modelsConfig = config('ai-documents.providers.' . $provider . '.models', []);
                    $models = array_is_list($modelsConfig) ? $modelsConfig : array_keys($modelsConfig);

                    if (!in_array($value, $models, true)) {
                        $fail(__('The :attribute is invalid.', ['attribute' => $attribute]));
                    }
                },
            ],
            'vision_enabled' => [
                'sometimes',
                'boolean',
            ],
            // Whether a key is required is decided in withValidator()
            'api_key' => ['nullable', 'string', 'max:500', ...($isCustomModelProvider ? [] : ['min:10'])],
            'remove_api_key' => ['sometimes', 'boolean'],
            'is_default' => $this->routeIs('api.v1.ai.providers.update') ? ['sometimes', 'accepted'] : ['exclude'],
            'config_id' => $this->routeIs('api.v1.ai.providers.test')
                ? ['nullable', 'integer', Rule::exists('ai_provider_configs', 'id')->where('user_id', $this->user()?->id)]
                : ['exclude'],
            'base_url' => $isCustomModelProvider
                ? [
                    'bail',
                    'required',
                    'string',
                    'url:http,https',
                    'max:2048',
                    function ($attribute, $value, $fail) {
                        try {
                            PublicEndpointUrlValidator::assertPublic($value, (bool) config('yaffa.ai_allow_private_endpoints'));
                        } catch (UnresolvableEndpointUrlException) {
                            $fail(__('The host of the :attribute could not be found. Please check the address.', ['attribute' => __('Base URL')]));
                        } catch (UnsafeEndpointUrlException) {
                            $fail(__('The :attribute must point to a public host.', ['attribute' => __('Base URL')]));
                        }
                    },
                ]
                : ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator) {
            $provider = (string) $this->input('provider');
            $model = (string) $this->input('model');

            if ($provider !== '' && ! $this->isProviderSupported($provider) && ! $this->isKeepingCurrentSelection($provider, $model)) {
                $validator->errors()->add(
                    'provider',
                    __('The selected provider is no longer supported for new configurations.')
                );
            }

            if ($provider !== '' && $model !== '' && ! $this->isModelSupported($provider, $model) && ! $this->isKeepingCurrentSelection($provider, $model)) {
                $validator->errors()->add(
                    'model',
                    __('The selected model is no longer supported for new configurations.')
                );
            }

            $this->validateApiKeyPresence($validator, $provider);

            // The deprecated route still allows only one provider per user
            if ($this->routeIs('api.v1.ai.config.store') && $this->user()?->aiProviderConfigs()->exists()) {
                $validator->errors()->add(
                    'provider',
                    __('You already have an AI provider configuration. Please update your existing configuration instead.')
                );
            }
        });
    }

    private function validateApiKeyPresence(Validator $validator, string $provider): void
    {
        if ($provider === '' || $this->isCustomModelProvider($provider)) {
            return;
        }

        if ($this->boolean('remove_api_key')) {
            $validator->errors()->add('remove_api_key', __('The API key can only be removed for OpenAI-compatible servers.'));

            return;
        }

        if ($this->newApiKey() !== null || $this->usesStoredApiKey() || $this->isMissingStoredConfig()) {
            return;
        }

        $validator->errors()->add('api_key', $this->currentConfig() !== null && $this->currentConfig()->provider !== $provider
            ? __('Changing the provider requires a new API key.')
            : __('validation.required', ['attribute' => __('API key')]));
    }

    /** The key entered by the user, or null if there is none. */
    public function newApiKey(): ?string
    {
        $key = $this->input('api_key');

        return is_string($key) && $key !== '' && $key !== self::STORED_KEY_PLACEHOLDER ? $key : null;
    }

    /**
     * Whether the stored key applies to this request. It is only ever sent to the provider and URL it was
     * entered for: otherwise anyone holding a settings token could have it sent to a server of their own.
     */
    public function usesStoredApiKey(): bool
    {
        $config = $this->currentConfig();

        if ($config === null || $this->newApiKey() !== null || $this->boolean('remove_api_key')) {
            return false;
        }

        // The deprecated test route asks for the stored key explicitly
        if ($this->routeIs('api.v1.ai.config.test') && $this->input('api_key') !== self::STORED_KEY_PLACEHOLDER) {
            return false;
        }

        return $config->hasApiKey()
            && $config->provider === $this->input('provider')
            && $config->base_url === $this->input('base_url');
    }

    /** Whether this partial update leaves the provider, its URL and its key alone, even if there is no key. */
    public function keepsStoredConnection(): bool
    {
        return $this->omitsEndpoint && $this->newApiKey() === null && ! $this->boolean('remove_api_key');
    }

    /** The key this request works with: the entered one, or the stored one if it applies. */
    public function effectiveApiKey(): ?string
    {
        return $this->newApiKey() ?? ($this->usesStoredApiKey() ? $this->currentConfig()?->api_key : null);
    }

    /** The deprecated test route was asked to use the stored key, but the user has no provider. */
    public function isMissingStoredConfig(): bool
    {
        return $this->routeIs('api.v1.ai.config.test')
            && $this->input('api_key') === self::STORED_KEY_PLACEHOLDER
            && $this->currentConfig() === null;
    }

    /** The provider being updated or tested, or null for a new one. */
    private function currentConfig(): ?AiProviderConfig
    {
        $config = $this->route('aiProviderConfig');

        if ($config instanceof AiProviderConfig) {
            return $config;
        }

        return $this->storedConfig ??= match (true) {
            $this->routeIs('api.v1.ai.config.test') => $this->user()?->defaultAiProviderConfig()->first(),
            $this->routeIs('api.v1.ai.providers.test') => $this->user()?->aiProviderConfigs()->find($this->integer('config_id')),
            default => null,
        };
    }

    private function isCustomModelProvider(string $provider): bool
    {
        return (bool) config('ai-documents.providers.' . $provider . '.custom_models', false);
    }

    private function isProviderSupported(string $provider): bool
    {
        $providerConfig = config('ai-documents.providers.' . $provider, []);

        if (!is_array($providerConfig)) {
            return false;
        }

        return (bool) ($providerConfig['supported'] ?? true);
    }

    private function isModelSupported(string $provider, string $model): bool
    {
        if ($this->isCustomModelProvider($provider)) {
            return true;
        }

        $modelsConfig = config('ai-documents.providers.' . $provider . '.models', []);

        if (array_is_list($modelsConfig)) {
            return in_array($model, $modelsConfig, true);
        }

        if (!array_key_exists($model, $modelsConfig)) {
            return false;
        }

        $modelConfig = $modelsConfig[$model];
        if (!is_array($modelConfig)) {
            return true;
        }

        return (bool) ($modelConfig['supported'] ?? true);
    }

    private function isKeepingCurrentSelection(string $provider, string $model): bool
    {
        if ($provider === '' || $model === '') {
            return false;
        }

        $config = $this->currentConfig();

        return $config !== null && $config->provider === $provider && $config->model === $model;
    }
}
