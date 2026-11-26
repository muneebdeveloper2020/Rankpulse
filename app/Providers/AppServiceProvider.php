<?php

namespace App\Providers;

use App\Services\Ai\AiProvider;
use App\Services\Ai\DataForSeoAiProvider;
use App\Services\Serp\DataForSeoProvider;
use App\Services\Serp\ProviderConfig;
use App\Services\Serp\SerperProvider;
use App\Services\Serp\SerpProvider;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SerpProvider::class, fn ($app) => $app->make(ProviderConfig::name() === 'serper' ? SerperProvider::class : DataForSeoProvider::class));
        $this->app->bind(AiProvider::class, DataForSeoAiProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
