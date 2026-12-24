<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\ConditionsProvider;
use App\Enums\AdSlot;
use App\Enums\ImportSource;
use App\Models\Area;
use App\Models\Beach;
use App\Models\Town;
use App\Services\Conditions\BeachConditionsProvider;
use App\Services\Content\AutomaticSections;
use App\Services\Content\LiveSectionRegistry;
use App\Services\Content\LiveSections\BeachAccessMapSection;
use App\Services\Content\LiveSections\BeachConditionsSection;
use App\Services\Content\LiveSections\BeachesNearbySection;
use App\Services\Content\LiveSections\EventsInAreaSection;
use App\Services\Content\LiveSections\PhotoGallerySection;
use App\Services\Content\LiveSections\PlacesToEatNearbySection;
use App\Services\Content\LiveSections\SponsoredCardSection;
use App\Services\Content\LiveSections\ThingsToDoNearbySection;
use App\Services\Content\LiveSections\TownsInAreaSection;
use App\Services\Events\EventSync;
use App\Services\Location\CurrentTown;
use App\Services\Pictures\PictureResolver;
use App\Services\Seo\Sitemap\ActivitySitemapSource;
use App\Services\Seo\Sitemap\AreaSitemapSource;
use App\Services\Seo\Sitemap\BeachSitemapSource;
use App\Services\Seo\Sitemap\CategorySitemapSource;
use App\Services\Seo\Sitemap\EventSitemapSource;
use App\Services\Seo\Sitemap\NewsletterSitemapSource;
use App\Services\Seo\Sitemap\PageSitemapSource;
use App\Services\Seo\Sitemap\PlaceSitemapSource;
use App\Services\Seo\Sitemap\PostSitemapSource;
use App\Services\Seo\Sitemap\TownSitemapSource;
use App\Services\Seo\SitemapBuilder;
use App\Services\Settings\Settings;
use App\Services\Sources\Access\FdepAccessImporter;
use App\Services\Sources\Access\WaltonAccessImporter;
use App\Services\Sources\Epa\UvImporter;
use App\Services\Sources\Events\CalendarFeedImporter;
use App\Services\Sources\Events\Feeds\IcalReader;
use App\Services\Sources\Events\Feeds\LocalistReader;
use App\Services\Sources\Events\Feeds\RssReader;
use App\Services\Sources\Events\Feeds\TribeReader;
use App\Services\Sources\Events\TicketmasterImporter;
use App\Services\Sources\Fdoh\WaterQualitySiteImporter;
use App\Services\Sources\Fwc\RedTideImporter;
use App\Services\Sources\ImporterRegistry;
use App\Services\Sources\Noaa\TidesImporter;
use App\Services\Sources\Noaa\WaterTemperatureImporter;
use App\Services\Sources\Nws\NwsAlertsImporter;
use App\Services\Sources\Nws\NwsWeatherImporter;
use App\Services\Sources\Nws\SurfZoneImporter;
use App\Services\Sources\Osm\OverpassPlacesImporter;
use App\Services\Sources\Viator\ViatorImporter;
use App\Services\Sources\Wikimedia\WikimediaPicturesImporter;
use App\Support\VisitorKey;
use Filament\Actions\Action;
use Filament\Support\Facades\FilamentTimezone;
use Filament\Tables\Table;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Settings::class);
        $this->app->scoped(CurrentTown::class);
        $this->app->scoped(PictureResolver::class);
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
            EventSitemapSource::class,
            PlaceSitemapSource::class,
            ActivitySitemapSource::class,
            NewsletterSitemapSource::class,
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
            OverpassPlacesImporter::class,
            ViatorImporter::class,
            WikimediaPicturesImporter::class,
            ...$this->registerFeedImporters(),
        ], ImporterRegistry::TAG);
        $this->app->singleton(ImporterRegistry::class);
        $this->app->when(ImporterRegistry::class)->needs('$importers')->giveTagged(ImporterRegistry::TAG);
    }

    /**
     * One CalendarFeedImporter per feed of config/lec/event_feeds.php, bound
     * as `lec.importers.feed.{source}` with the reader of the feed's format.
     *
     * @return list<string> the binding names
     */
    private function registerFeedImporters(): array
    {
        $readers = [
            'ical' => IcalReader::class,
            'tribe' => TribeReader::class,
            'localist' => LocalistReader::class,
            'rss' => RssReader::class,
        ];
        $names = [];

        /** @var array<string, array{format: string}> $feeds */
        $feeds = config('lec.event_feeds', []);

        foreach ($feeds as $value => $feed) {
            $source = ImportSource::from($value);
            $name = "lec.importers.feed.{$value}";
            $this->app->bind($name, fn (Application $app): CalendarFeedImporter => new CalendarFeedImporter(
                $source,
                $app->make($readers[$feed['format']]),
                $app->make(EventSync::class),
            ));
            $names[] = $name;
        }

        return $names;
    }

    public function boot(): void
    {
        // The dashboard reads and shows dates in the coast's time (stored in UTC).
        FilamentTimezone::set((string) config('lec.display_timezone'));

        // An icon-only filter trigger shows its count badge as text outside its name (WCAG 2.5.3).
        Table::configureUsing(fn (Table $table): Table => $table->filtersTriggerAction(fn (Action $action): Action => $action->button()));

        Blade::anonymousComponentPath(resource_path('views/site/layouts'), 'site');

        // "Report a problem": three posts a minute per visitor (an IPv6 visitor by its /64), in a bucket of its own.
        RateLimiter::for('place-reports', fn (Request $request): Limit => Limit::perMinute(3)->by('place-reports|'.VisitorKey::of($request->ip())));

        Relation::morphMap([
            'town' => Town::class,
            'area' => Area::class,
            'beach' => Beach::class,
        ]);

        $this->app->make(LiveSectionRegistry::class)->register($this->app->make(TownsInAreaSection::class));
        $this->app->make(LiveSectionRegistry::class)->register($this->app->make(BeachConditionsSection::class));
        $this->app->make(LiveSectionRegistry::class)->register($this->app->make(BeachAccessMapSection::class));
        $this->app->make(LiveSectionRegistry::class)->register($this->app->make(BeachesNearbySection::class));
        $this->app->make(LiveSectionRegistry::class)->register($this->app->make(EventsInAreaSection::class));
        $this->app->make(LiveSectionRegistry::class)->register($this->app->make(PhotoGallerySection::class));
        $this->app->make(LiveSectionRegistry::class)->register($this->app->make(ThingsToDoNearbySection::class));
        $this->app->make(LiveSectionRegistry::class)->register($this->app->make(PlacesToEatNearbySection::class));
        $this->app->make(LiveSectionRegistry::class)->register($this->app->make(SponsoredCardSection::class));

        $automatic = $this->app->make(AutomaticSections::class);
        $automatic->appendForTown('beach_conditions', 'compact', [], 20);
        $automatic->appendForTown('events_in_area', 'cards', ['window' => EventsInAreaSection::WEEKEND], 25);
        $automatic->appendForTown('beaches_nearby', 'cards', [], 30);
        $automatic->appendForTown('things_to_do_nearby', 'cards', [], 35);
        $automatic->appendForTown('places_to_eat_nearby', 'cards', [], 40);
        $automatic->appendForTown('photo_gallery', 'grid', [], 60);
        $automatic->appendForArea('sponsored_card', 'band', ['slot' => AdSlot::AreaSponsor->value], 15);
        $automatic->appendForArea('events_in_area', 'list', ['window' => EventsInAreaSection::UPCOMING], 20);
        $automatic->appendForArea('beaches_nearby', 'list', [], 30);
        $automatic->appendForArea('things_to_do_nearby', 'cards', [], 30);
        $automatic->appendForBeach('beach_conditions', 'panel', [], 10);
        $automatic->appendForBeach('beach_access_map', 'map', [], 20);
        $automatic->appendForBeach('beaches_nearby', 'cards', [], 40);
        $automatic->appendForBeach('events_in_area', 'list', ['window' => EventsInAreaSection::UPCOMING, 'limit' => 4], 45);
        $automatic->appendForBeach('things_to_do_nearby', 'cards', [], 50);
        $automatic->appendForBeach('towns_in_area', 'chips', [], 50);
        $automatic->appendForBeach('places_to_eat_nearby', 'cards', [], 55);
        $automatic->appendForBeach('photo_gallery', 'grid', [], 60);
    }
}
