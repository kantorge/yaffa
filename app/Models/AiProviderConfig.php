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
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Prism\Prism\Enums\FinishReason;
use Prism\Prism\Enums\StructuredMode;
use RuntimeException;

/**
 * @property int $id
 * @property int $user_id
 * @property string|null $name
 * @property string $provider
 * @property string $model
 * @property string|null $api_key
 * @property string|null $base_url
 * @property bool $vision_enabled
 * @property bool $is_default
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, AiTaskAssignment> $taskAssignments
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
#[Fillable('name', 'provider', 'model', 'api_key', 'base_url', 'vision_enabled')]
class AiProviderConfig extends Model
{
    use HasFactory;
    use ModelOwnedByUserTrait;

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'vision_enabled' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // A user with providers has exactly one default: the first one, until makeDefault() moves it
        static::creating(function (self $config): void {
            $config->is_default = self::query()->where('user_id', $config->user_id)->doesntExist();
        });
    }

    /**
     * Serializes changes to the set of a user's providers, so that the default stays unique.
     * Call it inside a transaction, before reading that set.
     */
    public static function lockForUser(int $userId): void
    {
        User::query()->whereKey($userId)->lockForUpdate()->value('id');
    }

    public function makeDefault(): void
    {
        DB::transaction(function (): void {
            self::lockForUser($this->user_id);
            $this->refresh(); // fails if it was deleted meanwhile, which would leave no default

            self::query()->where('user_id', $this->user_id)->whereKeyNot($this->id)->update(['is_default' => false]);
            $this->is_default = true;
            $this->save();
        });
    }

    /** Checked without decrypting, which fails if the key was encrypted with a different APP_KEY. */
    public function hasApiKey(): bool
    {
        return $this->getRawOriginal('api_key') !== null;
    }

    /**
     * Whether images can be sent to this provider: the user allows it and the model supports it.
     */
    public function canReadImages(): bool
    {
        if (! $this->vision_enabled) {
            return false;
        }

        // Custom-model providers have no catalogue; trust the user's vision_enabled setting.
        if (config('ai-documents.providers.' . $this->provider . '.custom_models', false)) {
            return true;
        }

        $models = config('ai-documents.providers.' . $this->provider . '.models', []);

        // Models given as a plain list have no metadata, so no known vision support
        return (bool) ($models[$this->model]['vision'] ?? false);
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
     * @return array<string, string|null>
     */
    public function prismConfig(): array
    {
        return self::buildPrismConfig($this->provider, $this->api_key, $this->base_url);
    }

    /**
     * Prism fills every missing value from its own config. A custom endpoint must therefore always get
     * explicit values, or the operator's OpenAI credentials would be sent to it.
     *
     * @return array<string, string|null>
     */
    public static function buildPrismConfig(string $provider, ?string $apiKey, ?string $baseUrl): array
    {
        $config = ['api_key' => $apiKey ?? ''];

        if ($provider === 'openai_compatible') {
            $config['organization'] = null;
            $config['project'] = null;

            if ($baseUrl !== null) {
                $config['url'] = $baseUrl;
            }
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

    /** The name given by the user, or what the provider is. */
    public function label(): string
    {
        return $this->name ?? config('ai-documents.providers.' . $this->provider . '.name', $this->provider) . ", {$this->model}";
    }

    /**
     * @return HasMany<AiTaskAssignment, $this>
     */
    public function taskAssignments(): HasMany
    {
        return $this->hasMany(AiTaskAssignment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
