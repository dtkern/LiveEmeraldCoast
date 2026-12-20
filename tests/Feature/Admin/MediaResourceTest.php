<?php

declare(strict_types=1);

use App\Enums\MediaSource;
use App\Filament\Admin\Pages\SiteSettings;
use App\Filament\Admin\Resources\Media\MediaResource;
use App\Filament\Admin\Resources\Media\Pages\CreateMedia;
use App\Filament\Admin\Resources\Media\Pages\EditMedia;
use App\Filament\Admin\Resources\Media\Pages\ListMedia;
use App\Models\Media;
use App\Models\User;
use App\Services\Settings\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('public');
    $this->actingAs(User::factory()->owner()->create());
});

it('lists the media library', function (): void {
    $media = Media::factory()->count(2)->create();

    $this->get(MediaResource::getUrl('index'))->assertOk();
    Livewire::test(ListMedia::class)->assertCanSeeTableRecords($media);
});

it('uploads a photo through the uploader', function (): void {
    Livewire::test(CreateMedia::class)
        ->fillForm([
            'upload' => UploadedFile::fake()->createWithContent('beach.jpg', file_get_contents(fixture('images/landscape.jpg'))),
            'alt' => 'Beach',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $media = Media::sole();
    expect($media->source)->toBe(MediaSource::OwnerUpload)
        ->and($media->alt)->toBe('Beach')
        ->and(Storage::disk('public')->exists($media->path))->toBeTrue();
});

it('refuses a HEIC upload with the type message', function (): void {
    Livewire::test(CreateMedia::class)
        ->fillForm(['upload' => UploadedFile::fake()->createWithContent('photo.jpg', file_get_contents(fixture('images/photo.heic')))])
        ->call('create')
        ->assertHasFormErrors(['upload']);

    expect(Media::count())->toBe(0);
});

it('edits alt text and credits', function (): void {
    $media = Media::factory()->create();

    Livewire::test(EditMedia::class, ['record' => $media->getRouteKey()])
        ->fillForm(['alt' => 'Pier', 'credit' => 'John Roe', 'license' => 'CC BY 4.0', 'credit_url' => 'https://example.com/p', 'source' => MediaSource::Stock->value])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($media->refresh())->alt->toBe('Pier')->credit->toBe('John Roe')->source->toBe(MediaSource::Stock);
});

it('picks the default share image with the media picker', function (): void {
    Livewire::test(SiteSettings::class)
        ->fillForm(['seo.default_og_media_id' => UploadedFile::fake()->createWithContent('share.png', file_get_contents(fixture('images/transparent.png')))])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Settings::class)->get('seo.default_og_media_id'))->toBe(Media::sole()->id);

    Livewire::test(SiteSettings::class)->assertOk();
});

it('shows a bad credit link on the media form', function (): void {
    $media = Media::factory()->create();

    Livewire::test(EditMedia::class, ['record' => $media->getRouteKey()])
        ->fillForm(['credit_url' => 'not a link'])
        ->call('save')
        ->assertHasFormErrors(['credit_url']);
});
