<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\ConditionsProvider;
use App\Services\Conditions\NullConditionsProvider;
use App\Services\Location\CurrentTown;
use App\Services\Settings\Settings;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Settings::class);
        $this->app->scoped(CurrentTown::class);
        $this->app->bind(ConditionsProvider::class, NullConditionsProvider::class);
    }

    public function boot(): void
    {
        Blade::anonymousComponentPath(resource_path('views/site/layouts'), 'site');
    }
}
