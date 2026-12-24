<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\Telescope;
use Laravel\Telescope\TelescopeApplicationServiceProvider;
use App\Models\User;

class TelescopeServiceProvider extends TelescopeApplicationServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Telescope::night();

        $this->hideSensitiveRequestDetails();

        Telescope::filter(function (IncomingEntry $entry) {
            if ($this->app->environment('local')) {
                return true;
            }

            return $entry->isReportableException() ||
                   $entry->isFailedRequest() ||
                   $entry->isFailedJob() ||
                   $entry->isScheduledTask() ||
                   $entry->hasMonitoredTag();
        });
    }

    /**
     * Prevent sensitive request details from being logged by Telescope.
     */
    protected function hideSensitiveRequestDetails(): void
    {
        if ($this->app->environment('local')) {
            return;
        }

        // Its page is for the panel's administrators; keys, passwords and codes are for nobody.
        Telescope::hideRequestParameters([
            '_token', 'token', 'login_token', 'code', 'verify_code', 'session_id',
            'current_password', 'new_password', 'new_password_confirmation', 'linode_root_password',
            'client_id', 'client_secret', 'access_key', 'access_secret', 'license_key', 'secret',
        ]);
        Telescope::hideResponseParameters(['token', 'login_token', 'license_key', 'google2fa_url', 'backup_codes']);

        Telescope::hideRequestHeaders([
            'cookie',
            'x-csrf-token',
            'x-xsrf-token',
        ]);
    }

    /**
     * Register the Telescope gate.
     *
     * This gate determines who can access Telescope in non-local environments.
     */
    protected function gate(): void
    {
        try{
            Gate::define('viewTelescope', function ($user) {
                return in_array($user->email,User::where("role", "administrator")->pluck('email')->all());
            });
        }catch(\Exception $e){
            Gate::define('viewTelescope', function ($user) {
                return false;
            });
        }
    }
}