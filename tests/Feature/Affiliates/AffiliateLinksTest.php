<?php

declare(strict_types=1);

use App\Actions\Setting\SaveSettingsAction;
use App\Enums\AffiliateProgram;
use App\Enums\PlaceKind;
use App\Models\Activity;
use App\Models\Place;
use App\Models\Town;
use App\Services\Affiliates\AffiliateLinks;
use App\Services\Affiliates\LinkPattern;
use Database\Seeders\AreaSeeder;

beforeEach(fn () => $this->seed(AreaSeeder::class));

function affiliatePlace(string $townSlug, string $name, PlaceKind $kind): Place
{
    $town = Town::where('slug', $townSlug)->first();

    return Place::factory()->kind($kind)->create(['name' => $name, 'town_id' => $town->id, 'latitude' => $town->latitude, 'longitude' => $town->longitude]);
}

/**
 * @param  array<string, string>  $patterns  program value => pattern, switched on
 */
function switchOnAffiliates(array $patterns): void
{
    $values = [];

    foreach ($patterns as $program => $pattern) {
        $values["affiliates.{$program}.pattern"] = $pattern;
        $values["affiliates.{$program}.on"] = true;
    }

    app(SaveSettingsAction::class)->execute($values);
}

it('fills the pattern with an encoded query so a name cannot add parameters', function (): void {
    expect(LinkPattern::fill('https://www.booking.com/searchresults.html?ss={query}&aid=123', 'Bob & Sons Inn, Destin, FL', 30.39, -86.49))
        ->toBe('https://www.booking.com/searchresults.html?ss=Bob%20%26%20Sons%20Inn%2C%20Destin%2C%20FL&aid=123');
});

it('encodes the query once more inside a network deep link, so a name cannot change the inner link', function (): void {
    $pattern = 'https://www.anrdoezrs.net/click-1234-5678?url=https%3A%2F%2Fwww.booking.com%2Fsearchresults.html%3Faid%3D111%26ss%3D{query}';
    $link = LinkPattern::fill($pattern, 'Inn & Suites&aid=999, Destin, FL', 30.39, -86.49);

    parse_str((string) parse_url($link, PHP_URL_QUERY), $outer);
    parse_str((string) parse_url($outer['url'], PHP_URL_QUERY), $inner);

    expect(LinkPattern::problem(AffiliateProgram::Booking, $pattern))->toBeNull()
        ->and($inner)->toBe(['aid' => '111', 'ss' => 'Inn & Suites&aid=999, Destin, FL']);
});

it('encodes the query to the depth it sits at, in a link nested twice', function (): void {
    $link = LinkPattern::fill('https://prf.hn/click/destination:https%3A%2F%2Fa.example%2F%3Fu%3Dhttps%253A%252F%252Fb.example%252F%253Fq%253D{query}', 'A&B', 0.0, 0.0);

    expect($link)->toEndWith('q%253D'.rawurlencode(rawurlencode(rawurlencode('A&B'))));
});

it('fills the coordinates too', function (): void {
    expect(LinkPattern::fill('https://www.expedia.com/Hotel-Search?destination={query}&latLong={lat},{lng}', 'Destin, FL', 30.3935, -86.4958))
        ->toBe('https://www.expedia.com/Hotel-Search?destination=Destin%2C%20FL&latLong=30.3935,-86.4958');
});

it('names the programs, their settings and their hosts', function (): void {
    expect(AffiliateProgram::Booking->label())->toBe('Booking.com')
        ->and(AffiliateProgram::Expedia->settingKey())->toBe('affiliates.expedia')
        ->and(AffiliateProgram::GetYourGuide->allowedHosts())->toBe(['getyourguide.com', 'www.getyourguide.com'])
        ->and(AffiliateProgram::Booking->allowedHosts())->toContain('www.anrdoezrs.net')
        ->and(AffiliateProgram::Expedia->allowedHosts())->toContain('prf.hn');
});

it('shows the switched-on booking buttons on a hotel page only', function (): void {
    switchOnAffiliates(['booking' => 'https://www.booking.com/searchresults.html?ss={query}&aid=123']);
    $hotel = affiliatePlace('destin', 'Harbor Hotel', PlaceKind::Hotel);
    $restaurant = affiliatePlace('destin', 'Harbor Grill', PlaceKind::Restaurant);

    $this->get("/places/{$hotel->slug}")->assertOk()
        ->assertSee('Check rates on Booking.com')
        ->assertSee('href="https://www.booking.com/searchresults.html?ss=Harbor%20Hotel%2C%20Destin%2C%20FL&amp;aid=123"', false)
        ->assertSee('rel="nofollow sponsored noopener"', false)
        ->assertSee('We may earn a commission when you book through these links.')
        ->assertDontSee('Check rates on Expedia');

    $this->get("/places/{$restaurant->slug}")->assertOk()
        ->assertDontSee('Check rates on')
        ->assertDontSee('We may earn a commission');
});

it('lists the stay links of the switched-on programs in order', function (): void {
    switchOnAffiliates([
        'booking' => 'https://www.booking.com/searchresults.html?ss={query}',
        'expedia' => 'https://www.expedia.com/Hotel-Search?destination={query}',
    ]);
    $hotel = affiliatePlace('destin', 'Harbor Hotel', PlaceKind::Hotel);

    $links = app(AffiliateLinks::class)->forStay($hotel);

    expect(array_column($links, 'label'))->toBe(['Check rates on Booking.com', 'Check rates on Expedia'])
        ->and($links[1]['program'])->toBe(AffiliateProgram::Expedia)
        ->and($links[1]['url'])->toBe('https://www.expedia.com/Hotel-Search?destination=Harbor%20Hotel%2C%20Destin%2C%20FL')
        ->and(app(AffiliateLinks::class)->anyOn())->toBeTrue();
});

it('gives no stay links for a place that is not a stay', function (): void {
    switchOnAffiliates(['booking' => 'https://www.booking.com/searchresults.html?ss={query}']);

    expect(app(AffiliateLinks::class)->forStay(affiliatePlace('destin', 'Harbor Grill', PlaceKind::Restaurant)))->toBe([]);
});

it('ignores a pattern that is filled in but switched off', function (): void {
    app(SaveSettingsAction::class)->execute(['affiliates.booking.pattern' => 'https://www.booking.com/searchresults.html?ss={query}']);

    expect(app(AffiliateLinks::class)->forStay(affiliatePlace('destin', 'Harbor Hotel', PlaceKind::Hotel)))->toBe([])
        ->and(app(AffiliateLinks::class)->anyOn())->toBeFalse();
});

it('links GetYourGuide under the activities of the things-to-do list and of town pages', function (): void {
    switchOnAffiliates(['getyourguide' => 'https://www.getyourguide.com/s/?q={query}&partner_id=ABC']);
    $destin = Town::where('slug', 'destin')->first();
    Activity::factory()->create(['title' => 'Sunset Dolphin Cruise', 'town_id' => $destin->id, 'latitude' => $destin->latitude, 'longitude' => $destin->longitude]);

    expect(app(AffiliateLinks::class)->forTown($destin))->toMatchArray([
        'program' => AffiliateProgram::GetYourGuide,
        'label' => 'More tours on GetYourGuide',
        'url' => 'https://www.getyourguide.com/s/?q=Destin%2C%20Florida&partner_id=ABC',
    ]);

    $this->get('/things-to-do?area=destin')->assertOk()
        ->assertSeeInOrder(['Sunset Dolphin Cruise', 'More tours on GetYourGuide'])
        ->assertSee('href="https://www.getyourguide.com/s/?q=Destin%2C%20Florida&amp;partner_id=ABC"', false);

    $this->get('/towns/destin')->assertOk()
        ->assertSeeInOrder(['Things to do nearby', 'More tours on GetYourGuide'])
        ->assertSee('rel="nofollow sponsored noopener"', false);
});

it('links GetYourGuide on the things-to-do list even before any activity is listed', function (): void {
    switchOnAffiliates(['getyourguide' => 'https://www.getyourguide.com/s/?q={query}']);

    $this->get('/things-to-do?area=pensacola')->assertOk()
        ->assertSee('More tours on GetYourGuide')
        ->assertSee('q=Pensacola%2C%20Florida', false)
        ->assertSee('We may earn a commission when you book through these links.');
});

it('shows no booking words anywhere with every program off', function (): void {
    $hotel = affiliatePlace('destin', 'Harbor Hotel', PlaceKind::Hotel);
    affiliatePlace('destin', 'Big Kahuna Water Park', PlaceKind::WaterPark);

    foreach (['/stay?area=destin', "/places/{$hotel->slug}", '/things-to-do?area=destin', '/towns/destin'] as $path) {
        $this->get($path)->assertOk()
            ->assertDontSee('Booking.com')->assertDontSee('Expedia')->assertDontSee('GetYourGuide')
            ->assertDontSee('Check rates')->assertDontSee('We may earn a commission');
    }

    expect(app(AffiliateLinks::class)->anyOn())->toBeFalse()
        ->and(app(AffiliateLinks::class)->forTown(Town::where('slug', 'destin')->first()))->toBeNull();
});
