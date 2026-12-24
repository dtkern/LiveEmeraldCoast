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
use App\Repositories\NewsletterDeliveryRepository;
use App\Repositories\NewsletterIssueRepository;
use App\Repositories\PageRepository;
use App\Repositories\PlaceRepository;
use App\Repositories\UserRepository;
use App\Services\Affiliates\AffiliateLinks;
use App\Services\Settings\Settings;
use App\Services\Sources\SourceHealth;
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

    /** How long after a send SES has to report a delivery or a bounce. */
    public const int SES_REPORT_MINUTES = 60;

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
        private NewsletterIssueRepository $issues,
        private NewsletterDeliveryRepository $deliveries,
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
            $this->newsletter(),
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

        $until = CarbonImmutable::now((string) config('lec.display_timezone'))->addDays(self::EVENT_DAYS);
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
     * Every slot has an ad running today for every area.
     */
    private function ownAds(): LaunchCheckResult
    {
        $today = CarbonImmutable::now((string) config('lec.display_timezone'))->startOfDay();
        $empty = array_filter(AdSlot::cases(), fn (AdSlot $slot): bool => $this->ads->pick($slot, [], $today) === null);

        return $empty === []
            ? self::pass('Own ads in every slot')
            : self::warn('Own ads in every slot', implode(', ', array_map(fn (AdSlot $slot): string => $slot->label(), $empty)));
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

    /**
     * Off is worth a look; on without a postal address, with the log mailer,
     * or without the SNS topic or the SES configuration set blocks; an issue sent over an hour ago that
     * SES reported nothing for means the report link is broken.
     */
    private function newsletter(): LaunchCheckResult
    {
        if (! (bool) $this->settings->get('newsletter.on')) {
            return self::warn('Newsletter is off');
        }

        $missing = array_keys(array_filter([
            'No postal address (Settings → Newsletter)' => ! filled($this->settings->get('newsletter.postal_address')),
            'LEC_NEWSLETTER_MAILER is log' => config('lec.newsletter.mailer') === 'log',
            'Set LEC_NEWSLETTER_SNS_TOPIC_ARN' => ! filled(config('lec.newsletter.sns_topic_arn')),
            'Set LEC_NEWSLETTER_SES_CONFIGURATION_SET' => ! filled(config('lec.newsletter.configuration_set')),
        ]));

        if ($missing !== []) {
            return self::fail('Newsletter', implode(', ', $missing));
        }

        $issue = $this->issues->latestSentBefore(CarbonImmutable::now()->subMinutes(self::SES_REPORT_MINUTES));

        return $issue !== null && $this->deliveries->isUnreported($issue)
            ? self::warn('No SES reports yet', 'Check the SNS subscription to /newsletter/ses')
            : self::pass('Newsletter');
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
