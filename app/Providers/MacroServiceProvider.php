<?php

namespace App\Providers;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;

class MacroServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Http::macro('jev', function (): PendingRequest {
            return Http::withToken(config('services.jev.api_key'))
                ->baseUrl(config('services.jev.base_url'));
        });
    }
}
