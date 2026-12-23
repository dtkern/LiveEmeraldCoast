<?php

declare(strict_types=1);

use App\Actions\Setting\SaveSettingsAction;
use App\Enums\ActivityCategory;
use App\Enums\MediaSource;
use App\Enums\PlaceKind;
use App\Filament\Admin\Pages\SiteSettings;
use App\Models\Activity;
use App\Models\Beach;
use App\Models\Media;
use App\Models\Place;
use App\Models\Town;
use App\Models\User;
use App\Services\Pictures\PictureResolver;
use App\Services\Settings\Settings;
use Database\Seeders\AreaSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(fn () => $this->seed(AreaSeeder::class));

function resolverPlace(array $attributes = []): Place
{
    $town = Town::where('slug', 'destin')->first();

    return Place::factory()->kind(PlaceKind::Restaurant)->create(['name' => 'Harbor Grill', 'town_id' => $town->id, 'latitude' => $town->latitude, 'longitude' => $town->longitude, ...$attributes]);
}

function stockPicture(string $category): Media
{
    $media = Media::factory()->create(['source' => MediaSource::Stock, 'credit' => 'Stock Co.']);
    app(SaveSettingsAction::class)->execute(["pictures.category.{$category}" => $media->id]);

    return $media;
}

it('takes the owner\'s picture first', function (): void {
    stockPicture('eat');
    $owner = Media::factory()->create(['source' => MediaSource::OwnerUpload]);

    $picture = app(PictureResolver::class)->for(resolverPlace(['main_media_id' => $owner->id]));

    expect($picture->media->is($owner))->toBeTrue()
        ->and($picture->url)->toBeNull()
        ->and($picture->credit)->toBeNull();
});

it('takes a town\'s or beach\'s approved member photo', function (): void {
    $member = Media::factory()->create(['source' => MediaSource::Member, 'credit' => 'Sam P.']);
    $town = Town::where('slug', 'destin')->first();
    $town->update(['main_media_id' => $member->id]);
    $beach = Beach::factory()->create(['town_id' => $town->id, 'main_media_id' => $member->id]);

    expect(app(PictureResolver::class)->for($town)->media->is($member))->toBeTrue()
        ->and(app(PictureResolver::class)->for($beach)->credit)->toBe('Sam P.');
});

it('takes the partner\'s picture of an activity with the partner\'s credit', function (): void {
    stockPicture(ActivityCategory::Dolphins->value);
    $activity = Activity::factory()->create(['category' => ActivityCategory::Dolphins, 'image_url' => 'https://media.tacdn.com/media/attractions-splice-spp-674x446/0a/cruise.jpg']);

    $picture = app(PictureResolver::class)->for($activity);

    expect($picture->media)->toBeNull()
        ->and($picture->url)->toBe('https://media.tacdn.com/media/attractions-splice-spp-674x446/0a/cruise.jpg')
        ->and($picture->credit)->toBe('Viator')
        ->and($picture->creditUrl)->toBeNull();
});

it('takes a Wikimedia picture with its credit and file page', function (): void {
    stockPicture('eat');
    $wikimedia = Media::factory()->create([
        'source' => MediaSource::Wikimedia,
        'license' => 'CC BY-SA 2.0',
        'credit' => 'Greg Goebel, CC BY-SA 2.0, via Wikimedia Commons',
        'credit_url' => 'https://commons.wikimedia.org/wiki/File:MOAB_glide_bomb.jpg',
    ]);

    $picture = app(PictureResolver::class)->for(resolverPlace(['main_media_id' => $wikimedia->id]));

    expect($picture->media->is($wikimedia))->toBeTrue()
        ->and($picture->credit)->toBe('Greg Goebel, CC BY-SA 2.0, via Wikimedia Commons')
        ->and($picture->creditUrl)->toBe('https://commons.wikimedia.org/wiki/File:MOAB_glide_bomb.jpg');
});

it('falls back to the category\'s stock picture', function (): void {
    $eat = stockPicture('eat');
    $fishing = stockPicture(ActivityCategory::Fishing->value);

    expect(app(PictureResolver::class)->for(resolverPlace())->media->is($eat))->toBeTrue()
        ->and(app(PictureResolver::class)->for(Activity::factory()->create(['category' => ActivityCategory::Fishing, 'image_url' => null]))->media->is($fishing))->toBeTrue()
        ->and(app(PictureResolver::class)->for(resolverPlace(['name' => 'Harbor Hotel', 'kind' => PlaceKind::Hotel, 'category' => 'stay'])))->toBeNull();
});

it('finds nothing when there is no picture at all', function (): void {
    expect(app(PictureResolver::class)->for(resolverPlace()))->toBeNull()
        ->and(app(PictureResolver::class)->for(Town::where('slug', 'destin')->first()))->toBeNull()
        ->and(app(PictureResolver::class)->for(Activity::factory()->create(['image_url' => null])))->toBeNull();
});

it('ignores a stock setting whose picture was deleted', function (): void {
    stockPicture('eat')->delete();

    expect(app(PictureResolver::class)->for(resolverPlace()))->toBeNull();
});

it('shows the stock picture on place cards and the Wikimedia credit on the place page', function (): void {
    stockPicture('eat');
    resolverPlace();
    $wikimedia = Media::factory()->create([
        'source' => MediaSource::Wikimedia,
        'license' => 'CC BY-SA 2.0',
        'credit' => 'Greg Goebel, CC BY-SA 2.0, via Wikimedia Commons',
        'credit_url' => 'https://commons.wikimedia.org/wiki/File:MOAB_glide_bomb.jpg',
    ]);
    $museum = resolverPlace(['name' => 'Air Force Armament Museum', 'kind' => PlaceKind::Museum, 'category' => 'do', 'main_media_id' => $wikimedia->id]);

    $this->get('/eat?area=destin')->assertOk()->assertSee('srcset=', false);

    $this->get("/places/{$museum->slug}")->assertOk()
        ->assertSee('Photo:')
        ->assertSee('<a href="https://commons.wikimedia.org/wiki/File:MOAB_glide_bomb.jpg"', false)
        ->assertSee('Greg Goebel, CC BY-SA 2.0, via Wikimedia Commons')
        ->assertDontSee('· CC BY-SA 2.0', false);
});

it('shows a stock picture on the activity card when the partner has none', function (): void {
    stockPicture(ActivityCategory::Dolphins->value);
    $town = Town::where('slug', 'destin')->first();
    Activity::factory()->create(['title' => 'Sunset Dolphin Cruise', 'category' => ActivityCategory::Dolphins, 'image_url' => null, 'town_id' => $town->id]);

    $this->get('/things-to-do?area=destin')->assertOk()
        ->assertSee('Sunset Dolphin Cruise')->assertSee('srcset=', false);
});

it('lets the owner pick a stock picture per category and refuses a missing one', function (): void {
    $this->actingAs(User::factory()->owner()->create());
    Storage::fake('public');

    $this->get('/admin/site-settings')->assertOk()->assertSee('Category pictures')->assertSee('Dolphin cruises');
    Livewire::test(SiteSettings::class)
        ->fillForm(['pictures.category.stay' => UploadedFile::fake()->createWithContent('stay.jpg', file_get_contents(base_path('tests/Fixtures/images/landscape.jpg')))])
        ->call('save')
        ->assertHasNoFormErrors();

    $stay = Media::sole();
    expect(app(Settings::class)->get('pictures.category.stay'))->toBe($stay->id)
        ->and(app(PictureResolver::class)->for(resolverPlace(['name' => 'Harbor Hotel', 'kind' => PlaceKind::Hotel, 'category' => 'stay']))->media->is($stay))->toBeTrue()
        ->and(fn () => app(SaveSettingsAction::class)->execute(['pictures.category.eat' => 999999]))->toThrow(ValidationException::class);
});

it('takes the claimant\'s photo of a place, credited to them', function (): void {
    stockPicture('eat');
    $member = Media::factory()->create(['source' => MediaSource::Member, 'credit' => 'Pat Harbor']);

    $picture = app(PictureResolver::class)->for(resolverPlace(['main_media_id' => $member->id, 'claimed_by_id' => User::factory()->create()->id]));

    expect($picture->media->is($member))->toBeTrue()->and($picture->credit)->toBe('Pat Harbor');
});
