<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Telescope\EntryType;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\Telescope;
use Laravel\Telescope\TelescopeApplicationServiceProvider;

class TelescopeServiceProvider extends TelescopeApplicationServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        Telescope::night();

        $this->hideSensitiveRequestDetails();

        Telescope::filter(function (IncomingEntry $entry) {
            if ($this->app->environment('local')) {
                return true;
            }

            // The minimum level of the recorded logs is set on the LogWatcher
            return $entry->isReportableException() ||
                $entry->type === EntryType::LOG ||
                $entry->isFailedRequest() ||
                $entry->type === EntryType::JOB || // Keep all jobs
                $entry->type === EntryType::EVENT || // Keep all events
                $entry->isSlowQuery() ||
                $entry->isScheduledTask() ||
                $entry->hasMonitoredTag();
        });
    }

    /**
     * Prevent sensitive request details from being logged by Telescope.
     */
    protected function hideSensitiveRequestDetails()
    {
        // API keys of the AI providers in outgoing requests: Gemini and Anthropic
        // don't use the authorization header, which is hidden by default
        Telescope::hideRequestHeaders([
            'x-goog-api-key',
            'x-api-key',
        ]);

        if ($this->app->environment('local')) {
            return;
        }

        // Laravel already hides passwords and the authorization header
        Telescope::hideRequestParameters([
            '_token',
            '_2fa_login',
            '2fa_code',
            'api_key',
            'code',
            'credentials',
            'current_password',
            'service_account_json',
        ]);

        Telescope::hideRequestHeaders([
            'cookie',
            'set-cookie',
            'x-csrf-token',
            'x-xsrf-token',
        ]);

        Telescope::hideResponseParameters([
            'deep_link',
            'otpauth_uri',
            'qr_svg',
            'recovery_codes',
            'secret',
            'token',
        ]);
    }

    /**
     * Register the Telescope gate.
     *
     * This gate determines who can access Telescope in non-local environments.
     */
    protected function gate()
    {
        Gate::define(
            'viewTelescope',
            fn (User $user) => in_array($user->email, [
                config('yaffa.admin_email'),
            ])
        );
    }
}
