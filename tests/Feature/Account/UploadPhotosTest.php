<?php

declare(strict_types=1);

use App\Actions\GalleryPhoto\SubmitPhotosAction;
use App\Enums\MediaSource;
use App\Enums\PhotoSubject;
use App\Enums\ReviewStatus;
use App\Filament\Account\Pages\Home;
use App\Filament\Account\Resources\Photos\Pages\UploadPhotos;
use App\Models\Beach;
use App\Models\GalleryPhoto;
use App\Models\Town;
use App\Models\User;
use Database\Seeders\AreaSeeder;
use Database\Seeders\BeachSeeder;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->seed([AreaSeeder::class, BeachSeeder::class]);
    Filament::setCurrentPanel(Filament::getPanel('account'));
});

function photoBytes(): string
{
    return (string) file_get_contents(fixture('images/landscape.jpg'));
}

function photoErrorsOf(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    return [];
}

it('queues a member\'s photos for a beach with their credit', function (): void {
    $member = User::factory()->create(['name' => 'Sandy Toes']);
    $beach = Beach::where('slug', 'navarre-beach')->first();
    $this->actingAs($member);
    Livewire::test(UploadPhotos::class, ['place' => "beach:{$beach->id}"])
        ->assertSchemaStateSet(['place' => "beach:{$beach->id}"])
        ->fillForm(['photos' => [UploadedFile::fake()->image('a.jpg', 1200, 800), UploadedFile::fake()->image('b.png', 800, 600)], 'caption' => 'Sunset at the pier', 'rights' => true])
        ->call('submit')->assertHasNoFormErrors()->assertNotified('Thanks! Your photos will appear once they\'re reviewed.');
    expect(GalleryPhoto::where('review_status', ReviewStatus::Pending)->count())->toBe(2)
        ->and(GalleryPhoto::first())->subject_type->toBe('beach')->subject_id->toBe($beach->id)->rights_confirmed_at->not->toBeNull()
        ->and(GalleryPhoto::first()->media)->source->toBe(MediaSource::Member)->credit->toBe('Sandy Toes')->alt->toBe('Sunset at the pier')
        ->and(Storage::disk('local')->allFiles())->toBe([]);
    $this->get('/beaches/navarre-beach')->assertDontSee('Sunset at the pier');
});

it('requires the rights confirmation and a place', function (): void {
    $this->actingAs(User::factory()->create());
    Livewire::test(UploadPhotos::class)
        ->fillForm(['photos' => [UploadedFile::fake()->image('a.jpg', 1200, 800)], 'rights' => false])
        ->call('submit')->assertHasFormErrors(['rights', 'place']);
    $member = User::factory()->create();
    $town = Town::where('slug', 'destin')->value('id');
    expect(photoErrorsOf(fn () => app(SubmitPhotosAction::class)->execute($member, PhotoSubject::Town, $town, [photoBytes()], null, false)))
        ->toBe(['rights' => ['Please confirm the photos are yours.']]);
    expect(GalleryPhoto::count())->toBe(0);
});

it('refuses a HEIC file', function (): void {
    $this->actingAs(User::factory()->create());
    Livewire::test(UploadPhotos::class, ['place' => 'town:'.Town::where('slug', 'destin')->value('id')])
        ->fillForm(['photos' => [UploadedFile::fake()->create('a.heic', 100, 'image/heic')], 'rights' => true])
        ->call('submit')->assertHasFormErrors(['photos']);
});

it('lets a trusted member\'s photos go live at once, captioned by the place', function (): void {
    $member = User::factory()->trusted()->create(['name' => 'Sandy Toes']);
    $this->actingAs($member);
    Livewire::test(UploadPhotos::class, ['place' => 'town:'.Town::where('slug', 'destin')->value('id')])
        ->fillForm(['photos' => [UploadedFile::fake()->image('a.jpg', 1200, 800)], 'rights' => true])
        ->call('submit')->assertHasNoFormErrors()->assertNotified('Your photos are live.');
    expect(GalleryPhoto::sole())->review_status->toBe(ReviewStatus::Approved)->reviewed_at->not->toBeNull()
        ->and(GalleryPhoto::sole()->media->alt)->toBe('Destin, photo by Sandy Toes');
});

it('refuses too many photos, a hidden place and a long caption', function (): void {
    $member = User::factory()->create();
    $town = Town::where('slug', 'destin')->first();
    $hidden = Town::factory()->create(['is_visible' => false]);
    $submit = fn (PhotoSubject $subject, int $id, array $photos, ?string $caption = null) => fn () => app(SubmitPhotosAction::class)->execute($member, $subject, $id, $photos, $caption, true);
    expect(photoErrorsOf($submit(PhotoSubject::Town, $town->id, array_fill(0, 11, photoBytes()))))->toBe(['photos' => ['Choose up to 10 photos at a time.']])
        ->and(photoErrorsOf($submit(PhotoSubject::Town, $town->id, [])))->toBe(['photos' => ['Choose up to 10 photos at a time.']])
        ->and(photoErrorsOf($submit(PhotoSubject::Town, $hidden->id, [photoBytes()])))->toHaveKey('place')
        ->and(photoErrorsOf($submit(PhotoSubject::Beach, 999999, [photoBytes()])))->toHaveKey('place')
        ->and(photoErrorsOf($submit(PhotoSubject::Town, $town->id, [photoBytes()], str_repeat('a', 201))))->toHaveKey('caption');
    expect(GalleryPhoto::count())->toBe(0);
});

it('limits a member to thirty photos a day', function (): void {
    $member = User::factory()->create();
    $town = Town::where('slug', 'destin')->first();
    GalleryPhoto::factory()->for($member)->count(29)->create(['created_at' => now()->subHours(3)]);
    expect(photoErrorsOf(fn () => app(SubmitPhotosAction::class)->execute($member, PhotoSubject::Town, $town->id, [photoBytes(), photoBytes()], null, true)))
        ->toBe(['photos' => ['You can share up to 30 photos a day. Please try again tomorrow.']]);
    expect(app(SubmitPhotosAction::class)->execute($member, PhotoSubject::Town, $town->id, [photoBytes()], null, true))->toHaveCount(1);
});

it('offers the photo upload from the account home', function (): void {
    $this->actingAs(User::factory()->create());
    Livewire::test(Home::class)->assertSee('Share photos')->assertSee(route('filament.account.resources.photos.upload'));
    $this->get('/account/photos/upload?place=town:'.Town::where('slug', 'destin')->value('id'))->assertOk()->assertSee('These photos are mine');
});

it('refuses a file path typed into the upload state, and leaves that file alone', function (): void {
    Storage::disk('local')->put('member-uploads/victim.jpg', photoBytes());
    Storage::disk('local')->put('secret/other.txt', 'private');
    $beach = Beach::where('slug', 'navarre-beach')->first();
    $this->actingAs(User::factory()->create(['name' => 'Mallory']));

    Livewire::test(UploadPhotos::class, ['place' => "beach:{$beach->id}"])
        ->set('data.photos', ['a' => 'member-uploads/victim.jpg', 'b' => 'secret/other.txt'])
        ->fillForm(['rights' => true])
        ->call('submit')->assertHasFormErrors(['photos']);

    expect(GalleryPhoto::count())->toBe(0)
        ->and(Storage::disk('local')->exists('member-uploads/victim.jpg'))->toBeTrue()
        ->and(Storage::disk('local')->exists('secret/other.txt'))->toBeTrue();
});
