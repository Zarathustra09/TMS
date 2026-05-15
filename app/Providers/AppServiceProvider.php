<?php

namespace App\Providers;

use App\Contracts\TranslationQueryInterface;
use App\Contracts\TranslationWriterInterface;
use App\Services\TranslationQueryService;
use App\Services\TranslationWriterService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(TranslationQueryInterface::class, TranslationQueryService::class);
        $this->app->bind(TranslationWriterInterface::class, TranslationWriterService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
