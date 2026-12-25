<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Models\Admin\Smtp;
use App\Http\Helper;
use App\Services\Branding\ButtonColor;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Number;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        try {

            // Set SMTP Detail
            $smtp = cache()->rememberForever(Smtp::CACHE_KEYS['main'], function() {
                return Smtp::latest()->first();
            });

            if ($smtp) {
                $smtp = Smtp::latest()->first();
                config()->set('mail', array_merge(config('mail'), [
                    'driver' => 'smtp',
                    'host' => $smtp->host,
                    'port' => $smtp->port,
                    'encryption' => $smtp->encryption,
                    'username' => $smtp->username,
                    'password' => $smtp->password,
                    'from' => [
                        'address' => $smtp->from_email,
                        'name' => $smtp->from_name
                    ]
                ]));
            }

        } catch (\Exception $e) {
            // Report any exceptions that occur during the configuration setup
            //report($e);
        }

        $siteSetting = Helper::siteSetting();
        view()->share('brandButton', ButtonColor::for($siteSetting?->color_code));
        if($siteSetting) {
            // The brand's own name, in every email and page title.
            config()->set('app.title', $siteSetting->app_name);
            // For the emails. Most mail programs show no SVG: the name is there then.
            view()->share('logo', collect([$siteSetting->icon, $siteSetting->logo])->first(fn (?string $url) => $url !== null && ! str_ends_with($url, '.svg')));
            view()->share('currencySymbol', $siteSetting->currency_symbol);
            config()->set("currency.default", $siteSetting->currency);
            config()->set("currency.symbol", $siteSetting->currency_symbol);
            config()->set("currency.locale", $siteSetting->locale);
        } else {
            view()->share('logo',url('logo/logo-sm.png'));
            view()->share('currencySymbol', '$');
        }

        UploadedFile::macro('getUuidName', function () {
            // From what the file is, not from its name: a picture called x.html would run as a page.
            $extension = $this->extension();
            $fileName = str()->uuid().'.'.$extension;
            return $fileName;
        });

        // A mail server that is away for some minutes must not cost a customer the email.
        Queue::createPayloadUsing(fn ($connection, $queue, array $payload) => ($payload['data']['command'] ?? null) instanceof SendQueuedMailable
            ? ['maxTries' => 5, 'backoff' => '60,300,900,3600']
            : []);

        Blade::directive('formatCurrency', function ($amount) {
            return "<?php echo \Illuminate\Support\Number::currency(floatval($amount), config('currency.default'), config('currency.locale')); ?>";
        });
    }
}
