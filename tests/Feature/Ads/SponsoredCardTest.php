<?php

declare(strict_types=1);

use App\Data\PageContext;
use App\Enums\AdSlot;
use App\Models\Area;
use App\Models\HouseAd;
use App\Models\Page;
use App\Models\Town;
use Carbon\CarbonImmutable;
use Database\Seeders\AreaSeeder;
use Database\Seeders\BeachSeeder;
use Database\Seeders\HomePageSeeder;

/**
 * The part of a page inside the first element carrying the attribute (up to
 * the end of that element), or '' when there is none.
 */
function regionOf(string $html, string $attribute, string $tag = 'section'): string
{
    $start = strpos($html, $attribute);

    if ($start === false) {
        return '';
    }

    $open = strrpos(substr($html, 0, $start), "<{$tag}");
    $end = strpos($html, "</{$tag}>", $start);

    return substr($html, (int) $open, (int) $end - (int) $open);
}

/**
 * The page's main content (header and footer left out).
 */
function mainOf(string $html): string
{
    preg_match('#<main id="main">(.*)</main>#s', $html, $match);

    return $match[1] ?? '';
}

it('shows the home feature as a labeled band with a sponsored link', function (): void {
    $ad = HouseAd::factory()->create(['headline' => 'Find your beach home', 'url' => 'https://example.test/home', 'button_label' => 'Learn more']);
    $html = renderLiveSection('sponsored_card', 'band', ['slot' => 'home_feature']);
    expect($html)->toContain('Sponsored')->toContain('Find your beach home')
        ->toMatch('#<a[^>]+href="https://example.test/home"[^>]+rel="nofollow sponsored noopener"#');
});

it('shows the body, the photo and the button label on the band', function (): void {
    $ad = HouseAd::factory()->create(['body' => 'Local help from a coast native.', 'button_label' => 'Call Dana']);
    $html = renderLiveSection('sponsored_card', 'band', ['slot' => null]);

    expect($html)->toContain('Local help from a coast native.')
        ->toContain('<h2')
        ->toContain('src="'.$ad->media->url(960).'"')
        ->toMatch('#<a[^>]+>\s*Call Dana\s*</a>#');
});

it('renders nothing when no ad runs in the slot', function (): void {
    expect(trim(renderLiveSection('sponsored_card', 'band', ['slot' => 'home_feature'])))->toBe('');
});

it('marks a link to this site as sponsored too', function (): void {
    HouseAd::factory()->create(['url' => rtrim((string) config('app.url'), '/').'/newsletter']);

    expect(renderLiveSection('sponsored_card', 'band', ['slot' => 'home_feature']))->toContain('rel="nofollow sponsored noopener"');
});

it("picks the area sponsor for the context's area, else the town's areas", function (): void {
    $this->seed(AreaSeeder::class);
    $destin = Area::where('slug', 'destin')->firstOrFail();
    $pensacola = Area::where('slug', 'pensacola')->firstOrFail();
    HouseAd::factory()->create(['slots' => [AdSlot::AreaSponsor], 'area_ids' => [$destin->id], 'headline' => 'Only in Destin']);
    $sandestin = Town::where('slug', 'sandestin')->firstOrFail();

    expect(renderLiveSection('sponsored_card', 'band', ['slot' => 'area_sponsor'], new PageContext(null, $destin)))->toContain('Only in Destin')
        ->and(renderLiveSection('sponsored_card', 'band', ['slot' => 'area_sponsor'], new PageContext(null, $pensacola)))->not->toContain('Only in Destin')
        ->and(renderLiveSection('sponsored_card', 'band', ['slot' => 'area_sponsor'], new PageContext($sandestin, null)))->toContain('Only in Destin');
});

it("targets the home feature at the visitor's town", function (): void {
    $this->seed([AreaSeeder::class, HomePageSeeder::class]);
    $destin = Area::where('slug', 'destin')->firstOrFail();
    HouseAd::factory()->create(['area_ids' => [$destin->id], 'headline' => 'Only in Destin']);

    $this->withCookie('lec_town', 'destin')->get('/')->assertOk()->assertSee('Only in Destin');
});

it("hides the home feature of another area from the visitor's town", function (): void {
    $this->seed([AreaSeeder::class, HomePageSeeder::class]);
    $destin = Area::where('slug', 'destin')->firstOrFail();
    HouseAd::factory()->create(['area_ids' => [$destin->id], 'headline' => 'Only in Destin']);

    $this->withCookie('lec_town', 'pensacola')->get('/')->assertOk()->assertDontSee('Only in Destin');
});

it("reads the visitor's town when the page gives no place", function (): void {
    $this->seed(AreaSeeder::class);
    $destin = Area::where('slug', 'destin')->firstOrFail();   // the default town (site.default_town_slug) is Destin
    $pensacola = Area::where('slug', 'pensacola')->firstOrFail();
    HouseAd::factory()->create(['area_ids' => [$destin->id], 'headline' => 'For the default town']);
    HouseAd::factory()->create(['slots' => [AdSlot::AreaSponsor], 'area_ids' => [$pensacola->id], 'headline' => 'Not for it']);

    expect(renderLiveSection('sponsored_card', 'band', ['slot' => 'home_feature']))->toContain('For the default town')
        ->and(trim(renderLiveSection('sponsored_card', 'band', ['slot' => 'area_sponsor'])))->toBe('');
});

it('uses the coast date for the day', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-03-11 03:00', 'UTC'));   // still Mar 10 on the coast
    HouseAd::factory()->create(['ends_on' => '2027-03-10', 'headline' => 'Last day today']);

    expect(renderLiveSection('sponsored_card', 'band', ['slot' => 'home_feature']))->toContain('Last day today');
});

it('puts the area sponsor near the top of the area page', function (): void {
    $this->seed(AreaSeeder::class);
    HouseAd::factory()->create(['slots' => [AdSlot::AreaSponsor], 'headline' => 'Destin area sponsor']);
    $this->get('/areas/destin')->assertOk()->assertSeeInOrder(['Sponsored', 'Destin area sponsor']);
});

it('shows the area sponsor before the other automatic sections', function (): void {
    $this->seed(AreaSeeder::class);
    HouseAd::factory()->create(['slots' => [AdSlot::AreaSponsor], 'headline' => 'Destin area sponsor']);

    $html = mainOf($this->get('/areas/destin')->assertOk()->getContent());

    expect(strpos($html, 'Destin area sponsor'))->toBeLessThan(strpos($html, 'Towns in'));
});

it('shows the conditions sponsor inside the beach conditions section', function (): void {
    $this->seed([AreaSeeder::class, BeachSeeder::class]);
    HouseAd::factory()->create(['slots' => [AdSlot::ConditionsSponsor], 'headline' => 'Flags brought to you by Gulf Surf']);
    $this->get('/beaches/navarre-beach')->assertOk()
        ->assertSeeInOrder(['Conditions at Navarre Beach', 'Sponsored', 'Flags brought to you by Gulf Surf']);
});

it('shows the conditions sponsor as one sponsored line in the compact conditions too', function (): void {
    $this->seed([AreaSeeder::class, BeachSeeder::class]);
    $ad = HouseAd::factory()->create(['slots' => [AdSlot::ConditionsSponsor], 'headline' => 'Flags by Gulf Surf', 'button_label' => 'Rent a board', 'url' => 'https://example.test/surf']);
    $town = Town::where('slug', 'navarre-beach')->firstOrFail();

    $region = regionOf(renderLiveSection('beach_conditions', 'compact', [], new PageContext($town, $town->areas->first())), 'data-beach-conditions');

    expect($region)->toContain('Sponsored')
        ->toMatch('#<a[^>]+href="https://example.test/surf"[^>]+rel="nofollow sponsored noopener"[^>]*>\s*Flags by Gulf Surf — Rent a board\s*</a>#')
        ->toContain('src="'.$ad->media->url(960).'"')->toContain('sizes="48px"');
});

it('targets the conditions sponsor at the beach town areas', function (): void {
    $this->seed([AreaSeeder::class, BeachSeeder::class]);
    $pensacola = Area::where('slug', 'pensacola')->firstOrFail();
    HouseAd::factory()->create(['slots' => [AdSlot::ConditionsSponsor], 'area_ids' => [$pensacola->id], 'headline' => 'Pensacola surf shop']);

    expect(regionOf($this->get('/beaches/navarre-beach')->assertOk()->getContent(), 'data-beach-conditions'))->not->toContain('Pensacola surf shop');
});

it('adds the home feature after "This weekend" on a fresh home page', function (): void {
    $this->seed([AreaSeeder::class, HomePageSeeder::class]);

    $types = array_column(Page::where('kind', 'home')->firstOrFail()->sections, 'type');

    expect(array_slice($types, array_search('events_in_area', $types, true) + 1, 1))->toBe(['sponsored_card']);
});

/**
 * The page of a slot, and the region of the page the slot's card is in.
 *
 * @return array{0: string, 1: Closure(string): string}
 */
function slotPage(AdSlot $slot): array
{
    return match ($slot) {
        AdSlot::HomeFeature => ['/', fn (string $html): string => mainOf($html)],
        AdSlot::AreaSponsor => ['/areas/destin', fn (string $html): string => mainOf($html)],
        default => ['/beaches/navarre-beach', fn (string $html): string => regionOf($html, 'data-beach-conditions')],
    };
}

it('labels the card and marks its link sponsored in every slot', function (AdSlot $slot): void {
    $this->seed([AreaSeeder::class, BeachSeeder::class, HomePageSeeder::class]);
    HouseAd::factory()->create(['slots' => [$slot], 'url' => 'https://example.test/ad', 'headline' => 'The ad of the slot']);
    [$path, $region] = slotPage($slot);

    $html = $region($this->get($path)->assertOk()->getContent());

    expect($html)->toContain('Sponsored')->toContain('The ad of the slot')
        ->toMatch('#<a[^>]+href="https://example.test/ad"[^>]+rel="nofollow sponsored noopener"#');
})->with([AdSlot::HomeFeature, AdSlot::AreaSponsor, AdSlot::ConditionsSponsor]);

it('leaves no trace of the slot when its ad is off', function (AdSlot $slot): void {
    $this->seed([AreaSeeder::class, BeachSeeder::class, HomePageSeeder::class]);
    HouseAd::factory()->create(['slots' => [$slot], 'is_active' => false, 'headline' => 'The ad of the slot']);
    [$path, $region] = slotPage($slot);

    $page = $this->get($path)->assertOk()->getContent();
    $html = $region($page);

    expect($html)->not->toBe('')->not->toContain('Sponsored')->not->toContain('The ad of the slot')
        ->and($page)->not->toContain('data-sponsored-card');
})->with([AdSlot::HomeFeature, AdSlot::AreaSponsor, AdSlot::ConditionsSponsor]);
