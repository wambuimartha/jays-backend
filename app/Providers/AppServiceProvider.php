<?php

namespace App\Providers;

use App\Contracts\WhatsAppNotifier;
use App\Services\WhatsApp\CloudWhatsAppNotifier;
use App\Services\WhatsApp\ManualWhatsAppNotifier;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        require_once app_path('Helpers/helpers.php');

        $this->app->bind(WhatsAppNotifier::class, function () {
            return config('jays.whatsapp.driver', 'manual') === 'cloud'
                ? new CloudWhatsAppNotifier()
                : new ManualWhatsAppNotifier();
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
