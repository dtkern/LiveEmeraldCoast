<?php

declare(strict_types=1);

namespace App\Services\Launch;

use App\Actions\Page\InstallLegalPagesAction;
use App\Data\LaunchCheckResult;
use App\Data\SourceStatus;
use App\Enums\AdSlot;
use App\Enums\AffiliateProgram;
use App\Enums\LaunchCheckLevel;
use App\Models\Area;
use App\Repositories\AreaRepository;
use App\Repositories\BeachRepository;
use App\Repositories\EventRepository;
use App\Repositories\HouseAdRepository;
use App\Repositories\PageRepository;
use App\Repositories\PlaceRepository;
use App\Repositories\UserRepository;
use App\Services\Affiliates\AffiliateLinks;
use App\Services\Settings\Settings;
use App\Services\Sources\SourceHealth;
use App\Support\AdCategories;
use Carbon\CarbonImmutable;

/**
 * What still stands between the site and its launch, read only: blocking
 * problems (Fail) and things worth a look (Warn), in the order the launch
 * checklist (docs/launch-checklist.md) handles them.
 */
final readonly class LaunchCheck
{
    /** How far ahead an area needs a listed event. */
    public const int EVENT_DAYS = 14;

    /** The main category pages a category sponsor must cover (AdCategories keys). */
    private const array CATEGORY_PAGES = ['eat', 'stay', 'do'];

    public function __construct(
        private Settings $settings,
        private PageRepository $pages,
        private UserRepository $users,
        private SourceHealth $sourceHealth,
        private AreaRepository $areas,
        private BeachRepository $beaches,
        private PlaceRepository $places,
        private EventRepository $events,
        private HouseAdRepository $ads,
        private AffiliateLinks $affiliateLinks,
    ) {}

    /**
     * @return list<LaunchCheckResult>
     */
    public function run(): array
    {
        return [
            $this->productionMode(),
            $this->secureAddress(),
            $this->mail(),
            $this->searchEngines(),
            $this->homePage(),
            $this->legalPages(),
            $this->owner(),
            $this->sourcesContact(),
            $this->feeds(),
            $this->areaData(),
            $this->mapTiles(),
            $this->shareImage(),
            $this->ownAds(),
            $this->affiliatePrograms(),
        ];
    }

    private function productionMode(): LaunchCheckResult
    {
        $env = (string) config('app.env');
        $debug = (bool) config('app.debug');

        return $env === 'production' && ! $debug
            ? self::pass('Production mode')
            : self::fail('Production mode', 'APP_ENV='.$env.' APP_DEBUG='.($debug ? 'true' : 'false'));
    }

    private function secureAddress(): LaunchCheckResult
    {
        $url = (string) config('app.url');

        return str_starts_with($url, 'https://') ? self::pass('Secure address') : self::fail('Secure address', "APP_URL is {$url}");
    }

    private function mail(): LaunchCheckResult
    {
        $mailer = (string) config('mail.default');

        return in_array($mailer, ['log', 'array'], true)
            ? self::fail('Mail can leave the server', "MAIL_MAILER is {$mailer}")
            : self::pass('Mail can leave the server');
    }

    private function searchEngines(): LaunchCheckResult
    {
        return (bool) $this->settings->get('seo.noindex_all')
            ? self::fail('Visible to search engines', 'Settings → SEO defaults → Hide the whole site from search engines')
            : self::pass('Visible to search engines');
    }

    private function homePage(): LaunchCheckResult
    {
        return $this->pages->home()?->isPublished() === true ? self::pass('Home page published') : self::fail('Home page published');
    }

    private function legalPages(): LaunchCheckResult
    {
        $missing = array_values(array_filter(
            array_keys(InstallLegalPagesAction::PAGES),
            fn (string $slug): bool => $this->pages->findPublishedBySlug($slug) === null,
        ));

        return $missing === [] ? self::pass('Legal pages published') : self::fail('Legal pages published', implode(', ', $missing));
    }

    private function owner(): LaunchCheckResult
    {
        return $this->users->ownerExists() ? self::pass('An owner can sign in') : self::fail('An owner can sign in', 'Run lec:owner {email}');
    }

    private function sourcesContact(): LaunchCheckResult
    {
        return filled(config('lec.sources.contact'))
            ? self::pass('Contact for the data sources')
            : self::fail('Contact for the data sources', 'Set LEC_SOURCES_CONTACT');
    }

    /**
     * An enabled source that is stale or never ran blocks; one that is not
     * connected (no key) is worth a look.
     */
    private function feeds(): LaunchCheckResult
    {
        $statuses = $this->sourceHealth->all();
        $labels = fn (array $of): string => implode(', ', array_map(fn (SourceStatus $status): string => $status->source->label(), $of));
        $stale = array_filter($statuses, fn (SourceStatus $status): bool => $status->source->isEnabled() && $status->isStale);
        $off = array_filter($statuses, fn (SourceStatus $status): bool => ! $status->source->isEnabled());

        return match (true) {
            $stale !== [] => self::fail('Data feeds are fresh', $labels($stale)),
            $off !== [] => new LaunchCheckResult('Data feeds are fresh', LaunchCheckLevel::Warn, $labels($off)),
            default => self::pass('Data feeds are fresh'),
        };
    }

    /**
     * Every area has a visible beach, a listed place and a listed event in
     * the next EVENT_DAYS days (coast time); no areas at all blocks too.
     */
    private function areaData(): LaunchCheckResult
    {
        $areas = $this->areas->ordered();

        if ($areas->isEmpty()) {
            return self::fail('Fresh data in every area', 'No areas yet');
        }

        $until = CarbonImmutable::now()->utc()->addDays(self::EVENT_DAYS);
        $gaps = [];

        foreach ($areas as $area) {
            /** @var Area $area */
            $townIds = array_values(array_map(intval(...), $area->towns->modelKeys()));
            $missing = array_keys(array_filter([
                'no beaches' => $this->beaches->visibleCountInTowns($townIds) === 0,
                'no places' => $this->places->listedCountInTowns($townIds) === 0,
                'no events' => $this->events->listedUpcomingCountInTowns($townIds, $until) === 0,
            ]));

            if ($missing !== []) {
                $gaps[] = $area->name.': '.implode(', ', $missing);
            }
        }

        return $gaps === [] ? self::pass('Fresh data in every area') : self::fail('Fresh data in every area', implode('; ', $gaps));
    }

    private function mapTiles(): LaunchCheckResult
    {
        return filled(config('lec.maps.tile_url')) ? self::pass('Map tiles') : self::warn('Map tiles', 'Maps show without a background');
    }

    private function shareImage(): LaunchCheckResult
    {
        return filled($this->settings->get('seo.default_og_media_id')) ? self::pass('Default share image') : self::warn('Default share image');
    }

    /**
     * Every slot has an ad running today for every area, and the category
     * sponsor slot one for each main category page (Eat, Stay, Things to do).
     */
    private function ownAds(): LaunchCheckResult
    {
        $today = CarbonImmutable::now((string) config('lec.display_timezone'))->startOfDay();
        $gaps = [];

        foreach (AdSlot::cases() as $slot) {
            if ($slot !== AdSlot::CategorySponsor) {
                if ($this->ads->pick($slot, [], $today) === null) {
                    $gaps[] = $slot->label();
                }

                continue;
            }

            $uncovered = array_values(array_filter(self::CATEGORY_PAGES, fn (string $key): bool => $this->ads->pick($slot, [], $today, [$key]) === null));

            if ($uncovered !== []) {
                $labels = array_map(fn (string $key): string => AdCategories::options()[$key], $uncovered);
                $gaps[] = count($uncovered) === count(self::CATEGORY_PAGES) && $this->ads->pick($slot, [], $today, AdCategories::keys()) === null
                    ? $slot->label()
                    : $slot->label().' ('.implode(', ', $labels).')';
            }
        }

        return $gaps === []
            ? self::pass('Own ads in every slot')
            : self::warn('Own ads in every slot', implode(', ', $gaps));
    }

    private function affiliatePrograms(): LaunchCheckResult
    {
        foreach (AffiliateProgram::cases() as $program) {
            if ($this->affiliateLinks->isOn($program)) {
                return self::pass('Affiliate programs');
            }
        }

        return self::warn('Affiliate programs', 'No booking links yet');
    }

    private static function pass(string $label): LaunchCheckResult
    {
        return new LaunchCheckResult($label, LaunchCheckLevel::Pass);
    }

    private static function warn(string $label, ?string $detail = null): LaunchCheckResult
    {
        return new LaunchCheckResult($label, LaunchCheckLevel::Warn, $detail);
    }

    private static function fail(string $label, ?string $detail = null): LaunchCheckResult
    {
        return new LaunchCheckResult($label, LaunchCheckLevel::Fail, $detail);
    }
}
