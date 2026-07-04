<?php

namespace App\Providers;

use App\Services\FlightAggregatorService;
use App\Services\Providers\ProviderA;
use App\Services\Providers\ProviderB;
use App\Services\Providers\ProviderC;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Bind the aggregator with all provider implementations.
        //
        // To add Provider D: implement FlightProviderInterface, then add it here.
        // Nothing else needs to change.
        $this->app->singleton(FlightAggregatorService::class, function () {
            return new FlightAggregatorService(
                new ProviderA(),
                new ProviderB(),
                new ProviderC(),
            );
        });
    }

    public function boot(): void {}
}
