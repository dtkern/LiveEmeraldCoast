<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\ConditionsProvider;
use App\Models\Area;
use App\Models\Beach;
use App\Models\Town;
use App\Services\Conditions\BeachConditionsProvider;
use App\Services\Content\AutomaticSections;
use App\Services\Content\LiveSectionRegistry;
use App\Services\Content\LiveSections\BeachAccessMapSection;
use App\Services\Content\LiveSections\BeachConditionsSection;
use App\Services\Content\LiveSections\BeachesNearbySection;
use App\Services\Content\LiveSections\TownsInAreaSection;
use App\Services\Location\CurrentTown;
use App\Services\Seo\Sitemap\AreaSitemapSource;
use App\Services\Seo\Sitemap\BeachSitemapSource;
use App\Services\Seo\Sitemap\CategorySitemapSource;
use App\Services\Seo\Sitemap\PageSitemapSource;
use App\Services\Seo\Sitemap\PostSitemapSource;
use App\Services\Seo\Sitemap\TownSitemapSource;
use App\Services\Seo\SitemapBuilder;
use App\Services\Settings\Settings;
use App\Services\Sources\Access\FdepAccessImporter;
use App\Services\Sources\Access\WaltonAccessImporter;
use App\Services\Sources\Epa\UvImporter;
use App\Services\Sources\Events\TicketmasterImporter;
use App\Services\Sources\Fdoh\WaterQualitySiteImporter;
use App\Services\Sources\Fwc\RedTideImporter;
use App\Services\Sources\ImporterRegistry;
use App\Services\Sources\Noaa\TidesImporter;
use App\Services\Sources\Noaa\WaterTemperatureImporter;
use App\Services\Sources\Nws\NwsAlertsImporter;
use App\Services\Sources\Nws\NwsWeatherImporter;
use App\Services\Sources\Nws\SurfZoneImporter;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Settings::class);
        $this->app->scoped(CurrentTown::class);
        $this->app->bind(ConditionsProvider::class, BeachConditionsProvider::class);
        $this->app->singleton(LiveSectionRegistry::class);
        $this->app->singleton(AutomaticSections::class);

        $this->app->tag([
            PageSitemapSource::class,
            AreaSitemapSource::class,
            TownSitemapSource::class,
            BeachSitemapSource::class,
            PostSitemapSource::class,
            CategorySitemapSource::class,
        ], SitemapBuilder::SOURCES_TAG);
        $this->app->when(SitemapBuilder::class)->needs('$sources')->giveTagged(SitemapBuilder::SOURCES_TAG);

        $this->app->tag([
            FdepAccessImporter::class,
            WaltonAccessImporter::class,
            NwsWeatherImporter::class,
            NwsAlertsImporter::class,
            SurfZoneImporter::class,
            TidesImporter::class,
            WaterTemperatureImporter::class,
            UvImporter::class,
            RedTideImporter::class,
            WaterQualitySiteImporter::class,
            TicketmasterImporter::class,
        ], ImporterRegistry::TAG);
        $this->app->singleton(ImporterRegistry::class);
        $this->app->when(ImporterRegistry::class)->needs('$importers')->giveTagged(ImporterRegistry::TAG);
    }

    public function boot(): void
    {
        // The dashboard reads and shows dates in the coast's time (stored in UTC).
        FilamentTimezone::set((string) config('lec.display_timezone'));

        Blade::anonymousComponentPath(resource_path('views/site/layouts'), 'site');

        Relation::morphMap([
            'town' => Town::class,
            'area' => Area::class,
            'beach' => Beach::class,
        ]);

        $this->app->make(LiveSectionRegistry::class)->register($this->app->make(TownsInAreaSection::class));
        $this->app->make(LiveSectionRegistry::class)->register($this->app->make(BeachConditionsSection::class));
        $this->app->make(LiveSectionRegistry::class)->register($this->app->make(BeachAccessMapSection::class));
        $this->app->make(LiveSectionRegistry::class)->register($this->app->make(BeachesNearbySection::class));

        $automatic = $this->app->make(AutomaticSections::class);
        $automatic->appendForTown('beach_conditions', 'compact', [], 20);
        $automatic->appendForTown('beaches_nearby', 'cards', [], 30);
        $automatic->appendForArea('beaches_nearby', 'list', [], 30);
        $automatic->appendForBeach('beach_conditions', 'panel', [], 10);
        $automatic->appendForBeach('beach_access_map', 'map', [], 20);
        $automatic->appendForBeach('beaches_nearby', 'cards', [], 40);
        $automatic->appendForBeach('towns_in_area', 'chips', [], 50);
    }
}
