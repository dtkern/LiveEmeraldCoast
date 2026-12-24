<?php

declare(strict_types=1);

use App\Enums\AdSlot;
use App\Events\SiteContentChanged;
use App\Filament\Admin\Resources\HouseAds\HouseAdResource;
use App\Filament\Admin\Resources\HouseAds\Pages\CreateHouseAd;
use App\Filament\Admin\Resources\HouseAds\Pages\EditHouseAd;
use App\Filament\Admin\Resources\HouseAds\Pages\ListHouseAds;
use App\Models\Area;
use App\Models\HouseAd;
use App\Models\Media;
use App\Models\User;
use Database\Seeders\AreaSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

it('creates an own ad and lists it for every area, always', function (): void {
    $this->actingAs(User::factory()->owner()->create());
    $media = Media::factory()->create();

    Livewire::test(CreateHouseAd::class)
        ->fillForm([
            'name' => 'Spring promo',
            'headline' => 'Find your beach home',
            'body' => 'Local help from a coast native.',
            'button_label' => 'Learn more',
            'url' => 'https://example.test/spring',
            'media_id' => [(string) $media->id],
            'slots' => [AdSlot::HomeFeature->value, AdSlot::AreaSponsor->value],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $ad = HouseAd::firstOrFail();
    expect($ad->media_id)->toBe($media->id)->and($ad->headline)->toBe('Find your beach home');

    $this->get(HouseAdResource::getUrl('index'))->assertOk()
        ->assertSee('Own ads')->assertSee('Spring promo')->assertSee('Home page feature')->assertSee('Area page sponsor')
        ->assertSee('All areas')->assertSee('Always');
});

it('shows when an ad runs', function (?string $starts, ?string $ends, string $runs): void {
    $this->actingAs(User::factory()->owner()->create());
    $ad = HouseAd::factory()->create(['starts_on' => $starts, 'ends_on' => $ends]);

    Livewire::test(ListHouseAds::class)->assertTableColumnStateSet('runs', $runs, $ad);
})->with([
    [null, null, 'Always'],
    ['2027-01-05', null, 'From Jan 5'],
    [null, '2027-02-01', 'Until Feb 1'],
    ['2027-01-05', '2027-02-01', 'Jan 5 – Feb 1'],
]);

it('names the areas an ad is limited to', function (): void {
    $this->actingAs(User::factory()->owner()->create());
    $this->seed(AreaSeeder::class);
    $destin = Area::where('slug', 'destin')->firstOrFail();
    $ad = HouseAd::factory()->create(['area_ids' => [$destin->id]]);

    Livewire::test(ListHouseAds::class)->assertTableColumnStateSet('areas', $destin->name, $ad);
});

it('turns an ad off from the list through the Action', function (): void {
    $this->actingAs(User::factory()->owner()->create());
    $ad = HouseAd::factory()->create();
    Event::fake([SiteContentChanged::class]);

    Livewire::test(ListHouseAds::class)->call('updateTableColumnState', 'is_active', (string) $ad->getKey(), false);

    expect($ad->fresh()->is_active)->toBeFalse();
    Event::assertDispatched(SiteContentChanged::class);
});

it('edits an ad, shows its errors and deletes it', function (): void {
    $this->actingAs(User::factory()->owner()->create());
    $ad = HouseAd::factory()->create();

    Livewire::test(EditHouseAd::class, ['record' => $ad->getRouteKey()])
        ->fillForm(['headline' => 'A new headline'])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($ad->fresh()->headline)->toBe('A new headline');

    Livewire::test(EditHouseAd::class, ['record' => $ad->getRouteKey()])
        ->fillForm(['url' => 'javascript:alert(1)'])
        ->call('save')
        ->assertHasFormErrors(['url']);

    Livewire::test(EditHouseAd::class, ['record' => $ad->getRouteKey()])->callAction('delete')->assertRedirect(HouseAdResource::getUrl('index'));
    expect(HouseAd::count())->toBe(0);
});

it('keeps members out of the own ads', function (): void {
    $this->actingAs(User::factory()->create())->get('/admin/house-ads')->assertForbidden();
});

it('previews the card from the form as visitors see it', function (): void {
    $this->actingAs(User::factory()->owner()->create());
    $media = Media::factory()->create();

    Livewire::test(CreateHouseAd::class)
        ->assertSee('Add a photo, a headline and a button label to see the card.')
        ->fillForm([
            'headline' => 'Find your beach home',
            'body' => 'Local help from a coast native.',
            'button_label' => 'Learn more',
            'url' => 'https://example.test/spring',
            'media_id' => [(string) $media->id],
        ])
        ->assertSee('data-sponsored-card=&quot;band&quot;', false)
        ->assertSee('Find your beach home')
        ->assertSee($media->url(960), false);
});

it('names the photo of each ad in the list, so its row link has a text', function (): void {
    $this->actingAs(User::factory()->owner()->create());
    HouseAd::factory()->create(['name' => 'Spring promo']);

    $this->get(HouseAdResource::getUrl('index'))->assertOk()->assertSee('alt="Photo of Spring promo"', false);
});

it("shows the Action's errors on the new ad form", function (): void {
    $this->actingAs(User::factory()->owner()->create());

    Livewire::test(CreateHouseAd::class)
        ->fillForm([
            'name' => 'Spring promo',
            'headline' => 'Find your beach home',
            'body' => 'Local help from a coast native.',
            'button_label' => 'Learn more',
            'url' => 'javascript:alert(1)',
            'media_id' => [(string) Media::factory()->create()->id],
            'slots' => [AdSlot::HomeFeature->value],
        ])
        ->call('create')
        ->assertHasFormErrors(['url']);

    expect(HouseAd::count())->toBe(0);
});

it('previews the card with a photo still being uploaded', function (): void {
    $this->actingAs(User::factory()->owner()->create());

    Livewire::test(CreateHouseAd::class)
        ->fillForm([
            'headline' => 'Find your beach home',
            'button_label' => 'Learn more',
            'media_id' => [UploadedFile::fake()->image('photo.png', 1200, 800)],
        ])
        ->assertSee('data-sponsored-card=&quot;band&quot;', false)
        ->assertSee('/preview-file/', false)
        ->assertDontSee('Add a photo, a headline and a button label to see the card.');
});

it('shows which category pages an own ad targets', function (): void {
    $this->actingAs(User::factory()->owner()->create());
    $targeted = HouseAd::factory()->create(['slots' => [AdSlot::CategorySponsor], 'categories' => ['eat', 'stay']]);
    $everywhere = HouseAd::factory()->create(['slots' => [AdSlot::CategorySponsor], 'categories' => null]);

    Livewire::test(ListHouseAds::class)
        ->assertTableColumnStateSet('categories', 'Eat, Stay', $targeted)
        ->assertTableColumnStateSet('categories', 'All', $everywhere);
});
