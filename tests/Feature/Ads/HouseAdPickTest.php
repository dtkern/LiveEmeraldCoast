<?php

declare(strict_types=1);

use App\Actions\HouseAd\DeleteHouseAdAction;
use App\Actions\HouseAd\SaveHouseAdAction;
use App\Enums\AdSlot;
use App\Events\SiteContentChanged;
use App\Models\Area;
use App\Models\HouseAd;
use App\Models\Media;
use App\Repositories\HouseAdRepository;
use Carbon\CarbonImmutable;
use Database\Seeders\AreaSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

it('picks one running ad per slot and rotates it daily', function (): void {
    $day = CarbonImmutable::parse('2027-03-10', 'America/Chicago');   // day of year 69
    [$a, $b] = HouseAd::factory()->count(2)->create(['slots' => [AdSlot::HomeFeature]]);
    HouseAd::factory()->create(['slots' => [AdSlot::HomeFeature], 'is_active' => false]);
    HouseAd::factory()->create(['slots' => [AdSlot::HomeFeature], 'ends_on' => '2027-03-09']);
    HouseAd::factory()->create(['slots' => [AdSlot::HomeFeature], 'starts_on' => '2027-03-11']);
    HouseAd::factory()->create(['slots' => [AdSlot::AreaSponsor]]);
    $repo = app(HouseAdRepository::class);

    expect($repo->pick(AdSlot::HomeFeature, [], $day)->id)->toBe($b->id)           // 69 % 2 = 1
        ->and($repo->pick(AdSlot::ConditionsSponsor, [], $day))->toBeNull();
});

it('rotates the running ads of a slot from one day to the next', function (): void {
    $day = CarbonImmutable::parse('2027-03-10', 'America/Chicago');   // day of year 69
    [$a, $b] = HouseAd::factory()->count(2)->create(['slots' => [AdSlot::HomeFeature]]);
    $repo = app(HouseAdRepository::class);

    expect($repo->pick(AdSlot::HomeFeature, [], $day)->id)->toBe($b->id)                // 69 % 2 = 1
        ->and($repo->pick(AdSlot::HomeFeature, [], $day->addDay())->id)->toBe($a->id);  // 70 % 2 = 0
});

it('runs an ad on its first and last day', function (): void {
    $ad = HouseAd::factory()->create(['starts_on' => '2027-03-10', 'ends_on' => '2027-03-12']);
    $repo = app(HouseAdRepository::class);

    expect($repo->pick(AdSlot::HomeFeature, [], CarbonImmutable::parse('2027-03-10', 'America/Chicago'))?->id)->toBe($ad->id)
        ->and($repo->pick(AdSlot::HomeFeature, [], CarbonImmutable::parse('2027-03-12', 'America/Chicago'))?->id)->toBe($ad->id)
        ->and($repo->pick(AdSlot::HomeFeature, [], CarbonImmutable::parse('2027-03-13', 'America/Chicago')))->toBeNull()
        ->and($repo->pick(AdSlot::HomeFeature, [], CarbonImmutable::parse('2027-03-09', 'America/Chicago')))->toBeNull();
});

it('loads the picture with the picked ad', function (): void {
    HouseAd::factory()->create();

    $ad = app(HouseAdRepository::class)->pick(AdSlot::HomeFeature, [], CarbonImmutable::parse('2027-03-10', 'America/Chicago'));

    expect($ad?->relationLoaded('media'))->toBeTrue();
});

it('shows an area-targeted ad only in its areas', function (): void {
    $this->seed(AreaSeeder::class);
    $destin = Area::where('slug', 'destin')->value('id');
    $navarre = Area::where('slug', 'navarre')->value('id');
    $ad = HouseAd::factory()->create(['slots' => [AdSlot::AreaSponsor], 'area_ids' => [$destin]]);
    $day = CarbonImmutable::parse('2027-03-10', 'America/Chicago');

    expect(app(HouseAdRepository::class)->pick(AdSlot::AreaSponsor, [$destin], $day)?->id)->toBe($ad->id)
        ->and(app(HouseAdRepository::class)->pick(AdSlot::AreaSponsor, [$navarre], $day))->toBeNull()
        ->and(app(HouseAdRepository::class)->pick(AdSlot::AreaSponsor, [], $day))->toBeNull();
});

it('shows an ad for every area wherever its slot is', function (): void {
    $this->seed(AreaSeeder::class);
    $navarre = Area::where('slug', 'navarre')->value('id');
    $everywhere = HouseAd::factory()->create(['slots' => [AdSlot::AreaSponsor], 'area_ids' => []]);
    $day = CarbonImmutable::parse('2027-03-10', 'America/Chicago');

    expect(app(HouseAdRepository::class)->pick(AdSlot::AreaSponsor, [$navarre], $day)?->id)->toBe($everywhere->id)
        ->and(app(HouseAdRepository::class)->pick(AdSlot::AreaSponsor, [], $day)?->id)->toBe($everywhere->id);
});

/**
 * @return array<string, mixed>
 */
function houseAdData(array $overrides = []): array
{
    return ['name' => 'Spring', 'headline' => 'Find your beach home', 'body' => 'Local help from a coast native.',
        'button_label' => 'Learn more', 'url' => 'https://example.test', 'media_id' => Media::factory()->create()->id,
        'slots' => [AdSlot::HomeFeature->value], ...$overrides];
}

it('refuses a script link and copy over the limits', function (array $overrides, string $field): void {
    $data = houseAdData($overrides);
    expect(fn () => app(SaveHouseAdAction::class)->execute(null, $data))->toThrow(ValidationException::class)
        ->and(fn () => app(SaveHouseAdAction::class)->execute(null, $data))->toThrowValidationErrorFor($field);
})->with([
    [['url' => 'javascript:alert(1)'], 'url'],
    [['headline' => str_repeat('a', 61)], 'headline'],
    [['body' => str_repeat('a', 141)], 'body'],
    [['button_label' => str_repeat('a', 25)], 'button_label'],
    [['slots' => []], 'slots'],
    [['slots' => ['sidebar']], 'slots.0'],
    [['media_id' => null], 'media_id'],
    [['area_ids' => [999999]], 'area_ids.0'],
    [['starts_on' => '2027-03-10', 'ends_on' => '2027-03-09'], 'ends_on'],
]);

it('says how a link must start', function (): void {
    try {
        app(SaveHouseAdAction::class)->execute(null, houseAdData(['url' => '/newsletter']));
        $this->fail('The site path was accepted.');
    } catch (ValidationException $exception) {
        expect($exception->errors()['url'])->toBe(['The link must start with http:// or https://.']);
    }
});

it('saves an ad, edits it and deletes it, telling the site its content changed', function (): void {
    $this->seed(AreaSeeder::class);
    $destin = Area::where('slug', 'destin')->value('id');
    $navarre = Area::where('slug', 'navarre')->value('id');
    Event::fake([SiteContentChanged::class]);
    $ad = app(SaveHouseAdAction::class)->execute(null, houseAdData([
        'url' => ' https://example.test/spring ', 'area_ids' => [(string) $destin, $navarre], 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-10',
    ]));

    expect($ad->url)->toBe('https://example.test/spring')
        ->and($ad->slots->all())->toBe([AdSlot::HomeFeature])
        ->and($ad->area_ids)->toBe([$destin, $navarre])
        ->and($ad->starts_on?->toDateString())->toBe('2027-03-10')
        ->and($ad->is_active)->toBeTrue();
    Event::assertDispatchedTimes(SiteContentChanged::class, 1);

    app(SaveHouseAdAction::class)->execute($ad, ['is_active' => false]);
    expect($ad->fresh()->is_active)->toBeFalse()->and($ad->fresh()->headline)->toBe('Find your beach home');
    Event::assertDispatchedTimes(SiteContentChanged::class, 2);

    app(DeleteHouseAdAction::class)->execute($ad);
    expect(HouseAd::count())->toBe(0);
    Event::assertDispatchedTimes(SiteContentChanged::class, 3);
});
