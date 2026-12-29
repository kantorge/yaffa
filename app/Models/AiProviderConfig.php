<?php

namespace App\Models;

use App\Exceptions\UnsafeEndpointUrlException;
use App\Http\Traits\ModelOwnedByUserTrait;
use App\Services\PublicEndpointUrlValidator;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Prism\Prism\Enums\FinishReason;
use Prism\Prism\Enums\StructuredMode;
use RuntimeException;

/**
 * @property int $id
 * @property int $user_id
 * @property string $provider
 * @property string $model
 * @property string $api_key
 * @property string|null $base_url
 * @property bool $vision_enabled
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read User $user
 * @method static \Database\Factories\AiProviderConfigFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiProviderConfig newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiProviderConfig newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiProviderConfig query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiProviderConfig whereApiKey($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiProviderConfig whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiProviderConfig whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiProviderConfig whereModel($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiProviderConfig whereProvider($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiProviderConfig whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiProviderConfig whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiProviderConfig whereVisionEnabled($value)
 * @mixin \Eloquent
 */
#[Hidden('api_key')]
#[Fillable('provider', 'model', 'api_key', 'base_url', 'vision_enabled')]
class AiProviderConfig extends Model
{
    use HasFactory;
    use ModelOwnedByUserTrait;

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'vision_enabled' => 'boolean',
        ];
    }

    /**
     * Whether the configured model is still listed in config/ai-documents.php.
     * Models flagged `supported => false` are still listed, so they keep working until removed.
     */
    public function isModelAvailable(): bool
    {
        if (config('ai-documents.providers.' . $this->provider . '.custom_models', false)) {
            return true;
        }

        $models = config('ai-documents.providers.' . $this->provider . '.models', []);

        return array_is_list($models)
            ? in_array($this->model, $models, true)
            : array_key_exists($this->model, $models);
    }

    /** Prism driver name; `openai_compatible` runs on the `openai` driver with a custom URL. */
    public function prismProvider(): string
    {
        return $this->provider === 'openai_compatible' ? 'openai' : $this->provider;
    }

    /**
     * @return array<string, string>
     */
    public function prismConfig(): array
    {
        return self::buildPrismConfig($this->provider, $this->api_key, $this->base_url);
    }

    /**
     * @return array<string, string>
     */
    public static function buildPrismConfig(string $provider, string $apiKey, ?string $baseUrl): array
    {
        $config = ['api_key' => $apiKey];

        if ($provider === 'openai_compatible' && $baseUrl !== null) {
            $config['url'] = $baseUrl;
        }

        return $config;
    }

    /**
     * @return array<string, mixed>
     */
    public function prismClientOptions(): array
    {
        return self::buildPrismClientOptions($this->provider, $this->base_url);
    }

    /**
     * Mandatory for every Prism request. For custom endpoints, re-validates the URL at send time
     * and pins the connection to the validated addresses (DNS rebinding).
     *
     * @return array<string, mixed>
     *
     * @throws UnsafeEndpointUrlException also when the host does not resolve, as there is nothing to pin
     */
    public static function buildPrismClientOptions(string $provider, ?string $baseUrl): array
    {
        $options = ['allow_redirects' => false];

        if ($provider !== 'openai_compatible' || $baseUrl === null) {
            return $options;
        }

        $resolvedIps = PublicEndpointUrlValidator::assertPublic($baseUrl, (bool) config('yaffa.ai_allow_private_endpoints'));

        // IP literals involve no DNS lookup, so there is nothing to pin.
        $host = mb_trim((string) parse_url($baseUrl, PHP_URL_HOST), '[]');
        if (filter_var($host, FILTER_VALIDATE_IP) === false) {
            $options['curl'] = PublicEndpointUrlValidator::buildDnsPinningCurlOptions($baseUrl, $resolvedIps);
        }

        return $options;
    }

    /**
     * Mandatory for every structured Prism request. Prism uses `json_schema` for model names it doesn't
     * know, which many OpenAI-compatible servers can't handle.
     */
    public function prismStructuredMode(): StructuredMode
    {
        return $this->provider === 'openai_compatible' ? StructuredMode::Json : StructuredMode::Auto;
    }

    /**
     * Mandatory for every Prism response, before its content is used. Prism returns refusals, content
     * filters and unknown finish reasons as normal responses, so only known good ones are accepted.
     *
     * @throws RuntimeException
     */
    public static function assertPrismResponseUsable(FinishReason $finishReason): void
    {
        if (! in_array($finishReason, [FinishReason::Stop, FinishReason::Length], true)) {
            throw new RuntimeException("The AI provider did not complete the response (finish reason: {$finishReason->value}).");
        }
    }

    public function unavailableModelMessage(): string
    {
        return "The AI model \"{$this->model}\" is no longer available. Please select a different model in your AI provider settings.";
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
