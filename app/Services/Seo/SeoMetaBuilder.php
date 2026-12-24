<?php

declare(strict_types=1);

namespace App\Services\Seo;

use App\Contracts\HasSeoFields;
use App\Data\PageContext;
use App\Data\SeoImage;
use App\Data\SeoMeta;
use App\Enums\EventStatus;
use App\Enums\PageKind;
use App\Enums\PlaceCategory;
use App\Models\Activity;
use App\Models\Area;
use App\Models\Beach;
use App\Models\Event;
use App\Models\Media;
use App\Models\Page;
use App\Models\Place;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Town;
use App\Repositories\MediaRepository;
use App\Services\Settings\Settings;
use App\Support\EventTimes;
use App\Support\NoSeoFields;
use App\Support\SafeLink;
use App\Support\Weekend;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * The SEO head of every public page (spec 6.4): the owner's SEO fields where
 * set, generated defaults otherwise, so the owner overrides only what they want.
 */
final readonly class SeoMetaBuilder
{
    public const int DESCRIPTION_LENGTH = 160;

    public const string ROBOTS_HIDDEN = 'noindex, nofollow';

    public const string HOME_TITLE_TAIL = ' · Beaches, events and things to do from Panama City to Pensacola';

    public const string SITE_DESCRIPTION = 'Beaches, events, places to eat and stay, and things to do on Florida\'s Emerald Coast, from Panama City to Pensacola.';

    private const int SHARE_WIDTH = 1600;

    public function __construct(
        private Settings $settings,
        private MediaRepository $mediaRepository,
        private JsonLdBuilder $jsonLd,
    ) {}

    public function forPage(Page $page, PageContext $context): SeoMeta
    {
        $isHome = $page->kind === PageKind::Home;
        $path = $isHome ? '/' : '/'.$page->slug;

        $seo = $this->build(
            $page,
            $isHome ? $this->siteName().self::HOME_TITLE_TAIL : $page->title,
            self::plainTextOfSections($page->sections ?? []),
            $this->heroImageOf($page),
            $path,
            isPreview: $context->isPreview,
        );

        return $seo->withJsonLd($isHome ? [$this->jsonLd->website()] : [$this->jsonLd->breadcrumbs([
            ['name' => 'Home', 'url' => JsonLdBuilder::siteUrl().'/'],
            ['name' => $page->title, 'url' => $seo->canonical],
        ])]);
    }

    /**
     * A town page: the intro page's SEO fields when it has one (published or
     * not), generated values otherwise; the share image is the published
     * intro's hero picture, else the town's main photo; breadcrumbs Home ›
     * first area › town.
     */
    public function forTown(Town $town, ?Page $intro): SeoMeta
    {
        $seo = $this->build(
            $intro ?? new NoSeoFields,
            "Things to do in {$town->name}, Florida",
            "Beaches, events, places to eat and things to do in {$town->name}, on Florida's Emerald Coast.",
            ($intro?->isPublished() ? $this->heroImageOf($intro) : null) ?? $town->mainPhoto,
            '/towns/'.$town->slug,
        );

        $area = $town->areas->first();

        return $seo->withJsonLd([$this->jsonLd->breadcrumbs([
            ['name' => 'Home', 'url' => JsonLdBuilder::siteUrl().'/'],
            ...($area === null ? [] : [['name' => $area->name, 'url' => self::canonicalFor('/areas/'.$area->slug)]]),
            ['name' => $town->name, 'url' => $seo->canonical],
        ])]);
    }

    /**
     * "This weekend in {town}": breadcrumbs Home › town › This weekend.
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $window
     */
    public function forTownWeekend(Town $town, array $window): SeoMeta
    {
        $seo = $this->build(
            new NoSeoFields,
            "This weekend in {$town->name}: events ".Weekend::shortLabel($window),
            "Concerts, festivals, markets and things to do in {$town->name} and nearby towns this weekend, ".Weekend::label($window).'.',
            null,
            '/towns/'.$town->slug.'/this-weekend',
        );

        return $seo->withJsonLd([$this->jsonLd->breadcrumbs([
            ['name' => 'Home', 'url' => JsonLdBuilder::siteUrl().'/'],
            ['name' => $town->name, 'url' => self::canonicalFor('/towns/'.$town->slug)],
            ['name' => 'This weekend', 'url' => $seo->canonical],
        ])]);
    }

    /**
     * An area page, like forTown; breadcrumbs Home › Areas › area.
     */
    public function forArea(Area $area, ?Page $intro): SeoMeta
    {
        $seo = $this->build(
            $intro ?? new NoSeoFields,
            "{$area->name} area guide",
            $area->description ?? "Towns, beaches, events, places to eat and things to do in the {$area->name} area of Florida's Emerald Coast.",
            $intro?->isPublished() ? $this->heroImageOf($intro) : null,
            '/areas/'.$area->slug,
        );

        return $seo->withJsonLd([$this->jsonLd->breadcrumbs([
            ['name' => 'Home', 'url' => JsonLdBuilder::siteUrl().'/'],
            ['name' => 'Areas', 'url' => self::canonicalFor('/areas')],
            ['name' => $area->name, 'url' => $seo->canonical],
        ])]);
    }

    /**
     * A beach page, like forTown; Beach data and breadcrumbs Home › Beaches › beach.
     */
    public function forBeach(Beach $beach, ?Page $intro): SeoMeta
    {
        $seo = $this->build(
            $intro ?? new NoSeoFields,
            "{$beach->name} beach conditions and access",
            "Rip current risk, water temperature, tides and every public beach access with parking and restrooms at {$beach->name} in {$beach->town->name}, Florida.",
            ($intro?->isPublished() ? $this->heroImageOf($intro) : null) ?? $beach->mainPhoto,
            '/beaches/'.$beach->slug,
        );

        return $seo->withJsonLd([
            $this->jsonLd->beach($beach, $seo->canonical),
            $this->jsonLd->breadcrumbs([
                ['name' => 'Home', 'url' => JsonLdBuilder::siteUrl().'/'],
                ['name' => 'Beaches', 'url' => self::canonicalFor('/beaches')],
                ['name' => $beach->name, 'url' => $seo->canonical],
            ]),
        ]);
    }

    public function forBeaches(): SeoMeta
    {
        $seo = $this->build(
            new NoSeoFields,
            'Emerald Coast beaches',
            'Rip current risk, water temperature and every public access for the beaches of Florida\'s Emerald Coast, from Panama City to Pensacola.',
            null,
            '/beaches',
        );

        return $seo->withJsonLd([$this->jsonLd->breadcrumbs([
            ['name' => 'Home', 'url' => JsonLdBuilder::siteUrl().'/'],
            ['name' => 'Beaches', 'url' => $seo->canonical],
        ])]);
    }

    /**
     * An event: "{title} — {date} in {town}"; hidden from search once it has
     * ended or when it is canceled or postponed. The share image is the
     * owner's, else the event's picture, else the source's picture address.
     * Event data and breadcrumbs Home › Events › event.
     */
    public function forEvent(Event $event): SeoMeta
    {
        $start = $event->starts_at->setTimezone(EventTimes::zone());
        $town = $event->town->name;

        $seo = $this->build(
            $event,
            "{$event->title} — {$start->format('D, M j, Y')} in {$town}",
            self::filled($event->description) ?? "{$event->title} at ".(self::filled($event->venue_name) ?? $town)." in {$town}, Florida, on {$start->format('l, F j, Y')}.",
            $event->image,
            '/events/'.$event->slug,
        );

        if ($event->ends_at->isPast() || $event->status !== EventStatus::Scheduled) {
            $seo = $seo->withRobots(self::ROBOTS_HIDDEN);
        }

        $sourceImage = SafeLink::web($event->image_url);

        if ($sourceImage !== null && $event->image === null && $this->mediaRepository->find($event->og_image_media_id) === null) {
            $seo = $seo->withOgImage(new SeoImage($sourceImage, null, null, $event->title));
        }

        return $seo->withJsonLd([
            $this->jsonLd->event($event, $seo->canonical, $seo->ogImage?->url),
            $this->jsonLd->breadcrumbs([
                ['name' => 'Home', 'url' => JsonLdBuilder::siteUrl().'/'],
                ['name' => 'Events', 'url' => self::canonicalFor('/events')],
                ['name' => $event->title, 'url' => $seo->canonical],
            ]),
        ]);
    }

    /**
     * The events list of one area, or of every area (null). Its canonical
     * address is `/events`, plus the area the visitor chose in the address
     * (`$chosen`) and the page from page 2.
     */
    public function forEvents(?Area $area, int $page = 1, bool $chosen = false): SeoMeta
    {
        $title = $area === null ? 'Events on the Emerald Coast' : "Events in {$area->name}";

        $seo = $this->build(
            new NoSeoFields,
            $page > 1 ? "{$title} — page {$page}" : $title,
            $area === null
                ? "Concerts, festivals, markets and things to do on Florida's Emerald Coast, from Panama City to Pensacola, day by day."
                : "Concerts, festivals, markets and things to do in the {$area->name} area of Florida's Emerald Coast, day by day.",
            null,
            '/events',
        );

        $query = array_filter([
            'area' => $chosen ? ($area === null ? 'all' : $area->slug) : null,
            'page' => $page > 1 ? $page : null,
        ]);

        return $seo->withCanonical($seo->canonical.($query === [] ? '' : '?'.http_build_query($query)))
            ->withJsonLd([$this->jsonLd->breadcrumbs([
                ['name' => 'Home', 'url' => JsonLdBuilder::siteUrl().'/'],
                ['name' => 'Events', 'url' => self::canonicalFor('/events')],
            ])]);
    }

    /**
     * "{name}, {town}"; "{kind} in {town}, Florida: {cuisines}. Address,
     * hours, phone and map."; the main picture to share.
     */
    public function forPlace(Place $place): SeoMeta
    {
        $town = $place->town->name;
        $cuisine = $place->cuisine === null || $place->cuisine === [] ? '' : ': '.implode(', ', $place->cuisine);

        $seo = $this->build(
            $place,
            "{$place->name}, {$town}",
            "{$place->kind->label()} in {$town}, Florida{$cuisine}. Address, hours, phone and map.",
            $place->mainPhoto,
            '/places/'.$place->slug,
        );

        return $seo->withJsonLd([
            $this->jsonLd->place($place, $seo->canonical, $seo->ogImage?->url),
            $this->jsonLd->breadcrumbs([
                ['name' => 'Home', 'url' => JsonLdBuilder::siteUrl().'/'],
                ['name' => $place->category->label(), 'url' => self::canonicalFor(self::placesPath($place->category))],
                ['name' => $place->name, 'url' => $seo->canonical],
            ]),
        ]);
    }

    /**
     * `/eat` or `/stay`, of one area or every area; the canonical keeps a
     * chosen area and the page, as forEvents.
     */
    public function forPlaces(PlaceCategory $category, ?Area $area, int $page = 1, bool $chosen = false): SeoMeta
    {
        $what = $category === PlaceCategory::Stay ? 'Places to stay' : 'Places to eat';
        $title = $area === null ? "{$what} on the Emerald Coast" : "{$what} in {$area->name}";
        $where = $area === null ? "Florida's Emerald Coast, from Panama City to Pensacola" : "the {$area->name} area of Florida's Emerald Coast";
        $path = self::placesPath($category);

        $seo = $this->build(
            new NoSeoFields,
            $page > 1 ? "{$title} — page {$page}" : $title,
            $category === PlaceCategory::Stay
                ? "Hotels, motels, guest houses, campgrounds and RV parks in {$where}, with maps and contacts."
                : "Restaurants, cafés, bars and ice cream in {$where}, with hours, maps and contacts.",
            null,
            $path,
        );

        $query = array_filter([
            'area' => $chosen ? ($area === null ? 'all' : $area->slug) : null,
            'page' => $page > 1 ? $page : null,
        ]);

        return $seo->withCanonical($seo->canonical.($query === [] ? '' : '?'.http_build_query($query)))
            ->withJsonLd([$this->jsonLd->breadcrumbs([
                ['name' => 'Home', 'url' => JsonLdBuilder::siteUrl().'/'],
                ['name' => $category->label(), 'url' => self::canonicalFor($path)],
            ])]);
    }

    /**
     * "{title} in {town}" (the title alone when it names the town); the
     * summary; the partner's picture to share.
     */
    public function forActivity(Activity $activity): SeoMeta
    {
        $town = $activity->town->name;

        $seo = $this->build(
            $activity,
            Str::contains($activity->title, $town, ignoreCase: true) ? $activity->title : "{$activity->title} in {$town}",
            self::filled($activity->summary) ?? "{$activity->category->label()} in {$town}, Florida: {$activity->title}.",
            null,
            '/things-to-do/'.$activity->slug,
        );

        $image = SafeLink::web($activity->image_url);

        if ($image !== null && $this->mediaRepository->find($activity->og_image_media_id) === null) {
            $seo = $seo->withOgImage(new SeoImage($image, null, null, $activity->title));
        }

        return $seo->withJsonLd([
            $this->jsonLd->activity($activity, $seo->canonical),
            $this->jsonLd->breadcrumbs([
                ['name' => 'Home', 'url' => JsonLdBuilder::siteUrl().'/'],
                ['name' => 'Things to do', 'url' => self::canonicalFor('/things-to-do')],
                ['name' => $activity->title, 'url' => $seo->canonical],
            ]),
        ]);
    }

    /**
     * `/things-to-do` of one area or every area; the canonical keeps a
     * chosen area and the page, as forEvents.
     */
    public function forActivities(?Area $area, int $page = 1, bool $chosen = false): SeoMeta
    {
        $title = $area === null ? 'Things to do on the Emerald Coast' : "Things to do in {$area->name}";

        $seo = $this->build(
            new NoSeoFields,
            $page > 1 ? "{$title} — page {$page}" : $title,
            $area === null
                ? "Dolphin cruises, fishing trips, snorkeling, attractions and museums on Florida's Emerald Coast, from Panama City to Pensacola."
                : "Dolphin cruises, fishing trips, snorkeling, attractions and museums in the {$area->name} area of Florida's Emerald Coast.",
            null,
            '/things-to-do',
        );

        $query = array_filter([
            'area' => $chosen ? ($area === null ? 'all' : $area->slug) : null,
            'page' => $page > 1 ? $page : null,
        ]);

        return $seo->withCanonical($seo->canonical.($query === [] ? '' : '?'.http_build_query($query)))
            ->withJsonLd([$this->jsonLd->breadcrumbs([
                ['name' => 'Home', 'url' => JsonLdBuilder::siteUrl().'/'],
                ['name' => 'Things to do', 'url' => self::canonicalFor('/things-to-do')],
            ])]);
    }

    /**
     * The list a place category lives in.
     */
    public static function placesPath(PlaceCategory $category): string
    {
        return match ($category) {
            PlaceCategory::Eat => '/eat',
            PlaceCategory::Stay => '/stay',
            PlaceCategory::Do => '/things-to-do',
        };
    }

    public function forAreas(): SeoMeta
    {
        $seo = $this->build(
            new NoSeoFields,
            'Emerald Coast areas',
            "The areas of Florida's Emerald Coast, from Panama City to Pensacola, and the towns in each.",
            null,
            '/areas',
        );

        return $seo->withJsonLd([$this->jsonLd->breadcrumbs([
            ['name' => 'Home', 'url' => JsonLdBuilder::siteUrl().'/'],
            ['name' => 'Areas', 'url' => $seo->canonical],
        ])]);
    }

    /**
     * The newsletter page; `hidden` for its confirm, unsubscribe and
     * change-your-areas pages, which search engines never list.
     */
    public function forNewsletter(bool $hidden = false): SeoMeta
    {
        $seo = $this->build(
            new NoSeoFields,
            'Newsletter',
            "Get the Emerald Coast's weekend events, beach conditions and new places in your inbox every Thursday.",
            null,
            '/newsletter',
        );

        return $hidden ? $seo->withRobots(self::ROBOTS_HIDDEN) : $seo;
    }

    /**
     * A post: an article with BlogPosting data; breadcrumbs Home › Blog ›
     * category › post. The excerpt, else the body, is the fallback text and
     * the cover the fallback image.
     */
    public function forPost(Post $post, bool $isPreview = false): SeoMeta
    {
        $seo = $this->build(
            $post,
            $post->title,
            self::filled($post->excerpt) ?? html_entity_decode(strip_tags(str_replace('<', ' <', $post->body_html)), ENT_QUOTES | ENT_HTML5),
            $post->cover,
            '/blog/'.$post->slug,
            ogType: 'article',
            isPreview: $isPreview,
        );

        $category = $post->category;

        return $seo->withJsonLd([
            $this->jsonLd->blogPosting($post, $seo->canonical, $seo->ogImage?->url),
            $this->jsonLd->breadcrumbs([
                ['name' => 'Home', 'url' => JsonLdBuilder::siteUrl().'/'],
                ['name' => 'Blog', 'url' => self::canonicalFor('/blog')],
                ...($category === null ? [] : [['name' => $category->name, 'url' => self::canonicalFor('/blog/category/'.$category->slug)]]),
                ['name' => $post->title, 'url' => $seo->canonical],
            ]),
        ]);
    }

    public function forCategory(PostCategory $category, int $page = 1): SeoMeta
    {
        $seo = $this->build(
            $category,
            $category->name,
            $category->description ?? "Stories about {$category->name} from Florida's Emerald Coast.",
            null,
            '/blog/category/'.$category->slug,
        );

        return self::paged($seo, $page, filled($category->canonical_url))->withJsonLd([$this->jsonLd->breadcrumbs([
            ['name' => 'Home', 'url' => JsonLdBuilder::siteUrl().'/'],
            ['name' => 'Blog', 'url' => self::canonicalFor('/blog')],
            ['name' => $category->name, 'url' => $seo->canonical],
        ])]);
    }

    public function forBlogIndex(int $page = 1): SeoMeta
    {
        $seo = $this->build(
            new NoSeoFields,
            'Emerald Coast blog',
            "Local stories, guides and news from Florida's Emerald Coast, from Panama City to Pensacola.",
            null,
            '/blog',
        );

        return self::paged($seo, $page, false)->withJsonLd([$this->jsonLd->breadcrumbs([
            ['name' => 'Home', 'url' => JsonLdBuilder::siteUrl().'/'],
            ['name' => 'Blog', 'url' => $seo->canonical],
        ])]);
    }

    /**
     * Page N (> 1) of a list is its own canonical address (`?page=N`),
     * unless the owner set a canonical address.
     */
    private static function paged(SeoMeta $seo, int $page, bool $ownerCanonical): SeoMeta
    {
        return $page > 1 && ! $ownerCanonical ? $seo->withCanonical($seo->canonical.'?page='.$page) : $seo;
    }

    public function build(
        HasSeoFields $subject,
        string $fallbackTitle,
        string $fallbackText,
        ?Media $fallbackImage,
        string $path,
        string $ogType = 'website',
        bool $isPreview = false,
    ): SeoMeta {
        $baseTitle = self::filled($subject->seoField('seo_title')) ?? $fallbackTitle;
        $description = self::filled($subject->seoField('seo_description')) ?? self::excerpt($fallbackText);
        $hidden = $isPreview || (bool) $subject->seoField('noindex') || (bool) $this->settings->get('seo.noindex_all');
        $image = $this->mediaRepository->find(self::intOrNull($subject->seoField('og_image_media_id')))
            ?? $fallbackImage
            ?? $this->mediaRepository->find(self::intOrNull($this->settings->get('seo.default_og_media_id')));

        return new SeoMeta(
            title: $this->withSuffix($baseTitle),
            description: $description,
            canonical: self::filled($subject->seoField('canonical_url')) ?? self::canonicalFor($path),
            robots: $hidden ? self::ROBOTS_HIDDEN : null,
            siteName: $this->siteName(),
            ogTitle: self::filled($subject->seoField('og_title')) ?? $baseTitle,
            ogDescription: self::filled($subject->seoField('og_description')) ?? $description,
            ogImage: $image === null ? null : self::shareImage($image),
            ogType: $ogType,
            twitterSite: $this->twitterHandle(),
        );
    }

    /**
     * APP_URL plus the path, without a query string or a trailing slash (but `/`).
     */
    public static function canonicalFor(string $path): string
    {
        $path = '/'.trim((string) parse_url($path, PHP_URL_PATH), '/');

        return JsonLdBuilder::siteUrl().$path;
    }

    /**
     * The first DESCRIPTION_LENGTH characters of the text, cut at a word, with "…".
     */
    public static function excerpt(string $text): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if ($text === '') {
            return self::SITE_DESCRIPTION;
        }

        if (mb_strlen($text) <= self::DESCRIPTION_LENGTH) {
            return $text;
        }

        $cut = mb_substr($text, 0, self::DESCRIPTION_LENGTH);
        $lastSpace = mb_strrpos($cut, ' ');

        return rtrim($lastSpace === false ? $cut : mb_substr($cut, 0, $lastSpace), ' ,.;:-–—').'…';
    }

    /**
     * The readable text of stored sections, in order.
     *
     * @param  iterable<mixed>  $sections
     */
    public static function plainTextOfSections(iterable $sections): string
    {
        $parts = [];

        foreach ($sections as $section) {
            $data = is_array($section) && is_array($section['data'] ?? null) ? $section['data'] : [];

            array_walk_recursive($data, function (mixed $value, string|int $key) use (&$parts): void {
                if (is_string($value) && in_array($key, ['headline', 'subheadline', 'html', 'text', 'question', 'answer_html', 'caption', 'heading', 'title'], true)) {
                    $parts[] = html_entity_decode(strip_tags(str_replace('<', ' <', $value)), ENT_QUOTES | ENT_HTML5);
                }
            });
        }

        return implode(' ', $parts);
    }

    public function withSuffix(string $title): string
    {
        $siteName = $this->siteName();

        if ($siteName !== '' && Str::contains($title, $siteName)) {
            return $title;
        }

        return $title.(string) $this->settings->get('seo.title_suffix');
    }

    private function heroImageOf(Page $page): ?Media
    {
        foreach ($page->sections ?? [] as $section) {
            if ($section['type'] === 'hero') {
                return $this->mediaRepository->find(self::intOrNull($section['data']['image_media_id'] ?? null));
            }
        }

        return null;
    }

    /**
     * The 1600 wide variant when there is one, else the original.
     */
    private static function shareImage(Media $media): SeoImage
    {
        if (isset($media->variants[self::SHARE_WIDTH])) {
            return new SeoImage(
                $media->url(self::SHARE_WIDTH),
                self::SHARE_WIDTH,
                (int) round($media->height * self::SHARE_WIDTH / max(1, $media->width)),
                $media->alt,
            );
        }

        return new SeoImage($media->url(), $media->width, $media->height, $media->alt);
    }

    /**
     * `@handle` from the X profile URL (https://x.com/handle).
     */
    private function twitterHandle(): ?string
    {
        $url = $this->settings->get('social.x');
        $path = is_string($url) ? trim((string) parse_url($url, PHP_URL_PATH), '/') : '';
        $handle = explode('/', $path)[0];

        return preg_match('/^[A-Za-z0-9_]+$/', $handle) === 1 ? '@'.$handle : null;
    }

    private function siteName(): string
    {
        return (string) $this->settings->get('site.name');
    }

    private static function filled(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private static function intOrNull(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
