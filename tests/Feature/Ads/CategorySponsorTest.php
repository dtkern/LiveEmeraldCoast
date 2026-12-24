<?php

declare(strict_types=1);

use App\Actions\HouseAd\SaveHouseAdAction;
use App\Data\PageContext;
use App\Enums\ActivityCategory;
use App\Enums\AdSlot;
use App\Filament\Admin\Resources\HouseAds\Pages\CreateHouseAd;
use App\Models\Area;
use App\Models\HouseAd;
use App\Models\Media;
use App\Models\User;
use App\Services\Ads\SponsoredCards;
use App\Support\AdCategories;
use Carbon\CarbonImmutable;
use Database\Seeders\AreaSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(AreaSeeder::class);
    $this->media = Media::factory()->create();
});

/**
 * @param  array<string, mixed>  $attributes
 */
function categoryAd(array $attributes): HouseAd
{
    return HouseAd::factory()->create([
        'slots' => [AdSlot::CategorySponsor],
        'categories' => null,
        'area_ids' => null,
        ...$attributes,
    ]);
}

it('shows the category sponsor of Eat on the Eat list only', function (): void {
    categoryAd(['headline' => 'Eat sponsor', 'categories' => ['eat'], 'media_id' => $this->media->id]);

    $this->get('/eat')->assertOk()
        ->assertSee('Eat sponsor')
        ->assertSee('Sponsored')
        ->assertSee('rel="nofollow sponsored noopener"', false);
    $this->get('/stay')->assertOk()->assertDontSee('Eat sponsor');
});

it('shows an ad without categories on every category page', function (): void {
    categoryAd(['headline' => 'Everywhere sponsor', 'media_id' => $this->media->id]);

    $this->get('/eat')->assertOk()->assertSee('Everywhere sponsor');
    $this->get('/stay')->assertOk()->assertSee('Everywhere sponsor');
    $this->get('/things-to-do')->assertOk()->assertSee('Everywhere sponsor');
});

it('shows a fishing sponsor on the fishing chip only, and a things-to-do sponsor under every chip', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00', 'America/Chicago'));
    $fishing = categoryAd(['headline' => 'Fishing sponsor', 'categories' => ['fishing'], 'media_id' => $this->media->id]);
    $do = categoryAd(['headline' => 'Things sponsor', 'categories' => ['do'], 'media_id' => $this->media->id]);

    $html = $this->get('/things-to-do?category=fishing')->assertOk()->getContent();
    expect(str_contains($html, 'Fishing sponsor') || str_contains($html, 'Things sponsor'))->toBeTrue();

    $do->update(['is_active' => false]);
    $this->get('/things-to-do')->assertOk()->assertDontSee('Fishing sponsor');
    $this->get('/things-to-do?category=fishing')->assertOk()->assertSee('Fishing sponsor');

    $do->update(['is_active' => true]);
    $fishing->update(['is_active' => false]);
    $this->get('/things-to-do?category=dolphins')->assertOk()->assertSee('Things sponsor');
});

it('keeps an area\'s category sponsor in its area', function (): void {
    $destin = Area::query()->where('slug', 'destin')->firstOrFail();
    categoryAd(['headline' => 'Destin eat sponsor', 'categories' => ['eat'], 'area_ids' => [$destin->id], 'media_id' => $this->media->id]);

    $this->get('/eat?area=destin')->assertOk()->assertSee('Destin eat sponsor');
    $this->get('/eat?area=pensacola')->assertOk()->assertDontSee('Destin eat sponsor');
});

it('never shows an ad that is off or out of its dates', function (): void {
    categoryAd(['headline' => 'Off sponsor', 'categories' => ['eat'], 'is_active' => false, 'media_id' => $this->media->id]);
    categoryAd(['headline' => 'Ended sponsor', 'categories' => ['eat'], 'ends_on' => now('America/Chicago')->subDay()->toDateString(), 'media_id' => $this->media->id]);

    $this->get('/eat')->assertOk()->assertDontSee('Off sponsor')->assertDontSee('Ended sponsor');
});

it('keeps showing a category ad in its other slots', function (): void {
    $ad = categoryAd(['headline' => 'Two slots', 'slots' => [AdSlot::HomeFeature, AdSlot::CategorySponsor], 'categories' => ['fishing'], 'media_id' => $this->media->id]);

    expect(app(SponsoredCards::class)->for(AdSlot::HomeFeature, new PageContext(null, null))?->id)->toBe($ad->id);
});

it('shows nothing on a category page without an ad', function (): void {
    $this->get('/eat')->assertOk()->assertDontSee('Sponsored')->assertDontSee('data-sponsored-card', false);
});

it('saves categories and refuses unknown ones', function (): void {
    $data = [
        'name' => 'Category ad',
        'headline' => 'A headline',
        'body' => 'A body.',
        'button_label' => 'Go',
        'url' => 'https://example.test/ad',
        'media_id' => $this->media->id,
        'slots' => ['category_sponsor'],
    ];
    $save = app(SaveHouseAdAction::class);

    expect($save->execute(null, [...$data, 'categories' => ['eat', 'eat', 'fishing']])->fresh()->categories)->toBe(['eat', 'fishing'])
        ->and($save->execute(null, $data)->fresh()->categories)->toBe([]);

    try {
        $save->execute(null, [...$data, 'categories' => ['golf']]);
        $this->fail('An unknown category was saved.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('categories.0')
            ->and($exception->errors()['categories.0'])->toBe(['Pick categories from the list.']);
    }
});

it('asks for categories only for the category sponsor slot', function (): void {
    $this->actingAs(User::factory()->owner()->create());

    Livewire::test(CreateHouseAd::class)
        ->assertFormFieldIsHidden('categories')
        ->fillForm(['slots' => ['category_sponsor']])
        ->assertFormFieldIsVisible('categories');
});

it('lists the category keys of places and activities', function (): void {
    expect(AdCategories::keys())->toBe(['eat', 'stay', 'do', ...array_map(fn (ActivityCategory $category): string => $category->value, ActivityCategory::cases())])
        ->and(AdCategories::options()['fishing'])->toBe('Things to do: Fishing trips')
        ->and(AdCategories::options()['do'])->toBe('Things to do');
});
