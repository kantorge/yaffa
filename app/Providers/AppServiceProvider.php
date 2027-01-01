<?php

namespace App\Providers;

use App\Components\MailHandler;
use App\Jobs\GetInvestmentPrices;
use App\Models\Account;
use App\Models\AiDocument;
use App\Models\Payee;
use App\Models\User;
use App\Policies\ImportPolicy;
use App\Models\TransactionDetailInvestment;
use App\Models\TransactionDetailStandard;
use App\Services\InvestmentPriceProviderContextResolver;
use BeyondCode\Mailbox\Facades\Mailbox;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Schema as OpenApiSchema;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/';

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Register Telescope if enabled
        if (config('telescope.enabled')) {
            $this->app->register(\Laravel\Telescope\TelescopeServiceProvider::class);
            $this->app->register(TelescopeServiceProvider::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //Model::preventLazyLoading(! app()->isProduction());

        Schema::defaultStringLength(191);

        // Dates in JSON keep the app timezone and its offset ("p" gives "Z" in UTC, so the output
        // there is unchanged). Converting to UTC would move date-only values to the previous day in
        // every timezone ahead of UTC, as the frontend reads only their date part. Models use the
        // same format through SerializesDatesWithOffset.
        Date::serializeUsing('Y-m-d\TH:i:s.up');

        // Define the default password strength rules for the entire application
        Password::defaults(function () {
            $rule = Password::min(8);

            return $this->app->environment('production')
                ? $rule->letters()
                    ->mixedCase()
                    ->numbers()
                    ->symbols()
                    ->uncompromised()
                : $rule;
        });

        Relation::morphMap([
            'account' => Account::class,
            'payee' => Payee::class,
            'standard' => TransactionDetailStandard::class,
            'investment' => TransactionDetailInvestment::class,
            'ai_document' => AiDocument::class,
        ]);

        // Setup Mailbox to handle incoming emails sent to specified address, if this email address is configured
        if (config('yaffa.incoming_receipts_email')) {
            Mailbox::to(config('yaffa.incoming_receipts_email'), MailHandler::class);
        }

        // Manually override the default verification listener to use our own event which has a context parameter
        $this->app->bind(
            \Illuminate\Auth\Listeners\SendEmailVerificationNotification::class,
            \App\Listeners\SendEmailVerificationNotification::class
        );

        RateLimiter::for('investment-price-provider', function (object $job) {
            if (! $job instanceof GetInvestmentPrices) {
                return Limit::perMinute(10000)->by('investment-price-provider:default');
            }

            $policy = $job->getRateLimitPolicy(app(InvestmentPriceProviderContextResolver::class));
            $bucketKey = isset($policy['bucketKey']) && is_string($policy['bucketKey'])
                ? $policy['bucketKey']
                : 'investment-price-provider:default';

            $limits = [];

            if (isset($policy['perSecond']) && is_numeric($policy['perSecond'])) {
                $limits[] = Limit::perMinute(max(1, (int) $policy['perSecond'] * 60))->by($bucketKey . ':second');
            }

            if (isset($policy['perMinute']) && is_numeric($policy['perMinute'])) {
                $limits[] = Limit::perMinute(max(1, (int) $policy['perMinute']))->by($bucketKey . ':minute');
            }

            if (isset($policy['perDay']) && is_numeric($policy['perDay'])) {
                $limits[] = Limit::perDay(max(1, (int) $policy['perDay']))->by($bucketKey . ':day');
            }

            if ($limits === []) {
                return Limit::perMinute(10000)->by($bucketKey . ':fallback');
            }

            return $limits;
        });

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(
            $this->app->environment('testing') ? 6000 : 120
        )->by($request->user()?->id ?: $request->ip()));

        // Basic-auth proxies occupy the Authorization header, so prefer a dedicated header for tokens.
        Sanctum::getAccessTokenFromRequestUsing(
            fn (Request $request) => $request->header('X-Yaffa-Token') ?: $request->bearerToken()
        );

        $this->bootOpenApi();

        $this->bootEvent();
    }

    /**
     * Version the published spec with the release, and describe the shared error envelope once.
     */
    private function bootOpenApi(): void
    {
        Scramble::afterOpenApiGenerated(function (OpenApi $openApi) {
            $openApi->info->version = (string) config('yaffa.version');
            $openApi->info->description = <<<'MD'
Every error response uses one envelope: `{"error": {"code": "UPPER_SNAKE_CODE", "message": "..."}}` (schema `Error`).
Validation errors (422) additionally keep Laravel's `message` and an `errors` map keyed by field, with dotted keys for
rows such as `items.0.category_id`. Authenticate with a personal access token in the `X-Yaffa-Token` header (or as a
Bearer token). Retry-safe writes accept an `Idempotency-Key` header. The `v1` breaking-change policy is in
`.ai/docs/features/api-access-and-2fa/api-versioning.md`.
MD;

            $error = (new ObjectType())
                ->addProperty('code', new StringType())
                ->addProperty('message', new StringType())
                ->setRequired(['code', 'message']);

            // Same controller as /ai/providers, so the operations cannot be marked by a doc block
            foreach ($openApi->paths as $path) {
                if (str_contains($path->path, 'v1/ai/config')) {
                    foreach ($path->operations as $operation) {
                        $operation->deprecated(true);
                    }
                }
            }

            $openApi->components->addSchema('Error', OpenApiSchema::fromType(
                (new ObjectType())->addProperty('error', $error)->setRequired(['error'])
            ));
        });
    }

    public function bootEvent(): void
    {
        Gate::define('import.parse', [ImportPolicy::class, 'parse']);

        Gate::define('viewApiDocs', fn (?User $user) => match (config('yaffa.scramble_prod_auth', 'none')) {
            'guest' => true,
            'user' => $user !== null && $user->hasVerifiedEmail(),
            default => false,
        });
    }
}
