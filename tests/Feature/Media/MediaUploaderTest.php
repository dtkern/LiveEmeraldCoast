<?php

declare(strict_types=1);

use App\Enums\MediaSource;
use App\Models\Media;
use App\Services\Media\MediaUploader;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Storage::fake('public');
});

it('stores a JPEG as upright WebP with variants', function (): void {
    $media = app(MediaUploader::class)->store(file_get_contents(fixture('images/rotated-exif-6.jpg')), MediaSource::OwnerUpload);

    expect($media->width)->toBeLessThan($media->height)            // the fixture is landscape pixels rotated by EXIF 6
        ->and($media->width)->toBe(800)->and($media->height)->toBe(1200)
        ->and(Storage::disk('public')->exists($media->path))->toBeTrue()
        ->and($media->path)->toMatch('#^media/\d{4}/\d{2}/[0-9a-f-]{36}\.webp$#')
        ->and(array_keys($media->variants))->each->toBeIn([480, 960, 1600]);

    foreach ($media->variants as $path) {
        expect(Storage::disk('public')->exists($path))->toBeTrue();
    }
});

it('writes only variants narrower than the original and keeps credits', function (): void {
    $media = app(MediaUploader::class)->store(
        file_get_contents(fixture('images/landscape.jpg')),
        MediaSource::Wikimedia,
        alt: 'Destin harbor at sunset',
        credit: 'Jane Doe',
        license: 'CC BY-SA 4.0',
        creditUrl: 'https://commons.wikimedia.org/wiki/File:X.jpg',
    );

    expect($media->width)->toBe(2000)
        ->and(array_keys($media->variants))->toBe([480, 960, 1600])
        ->and($media->source)->toBe(MediaSource::Wikimedia)
        ->and($media->alt)->toBe('Destin harbor at sunset')
        ->and($media->credit)->toBe('Jane Doe')
        ->and($media->requiresCredit())->toBeTrue();

    $small = app(MediaUploader::class)->store(file_get_contents(fixture('images/transparent.png')), MediaSource::OwnerUpload);

    expect(array_keys($small->variants))->toBe([480])
        ->and($small->requiresCredit())->toBeFalse();
});

it('scales the original down to 2400 on its longest side', function (): void {
    $image = imagecreatetruecolor(3000, 1500);
    ob_start();
    imagejpeg($image);
    $media = app(MediaUploader::class)->store((string) ob_get_clean(), MediaSource::OwnerUpload);

    expect($media->width)->toBe(2400)->and($media->height)->toBe(1200);
});

it('refuses HEIC with the type message', function (): void {
    app(MediaUploader::class)->store(file_get_contents(fixture('images/photo.heic')), MediaSource::OwnerUpload);
})->throws(ValidationException::class, 'The image must be a JPG, PNG or WebP file.');

it('refuses files over 12 MB', function (): void {
    app(MediaUploader::class)->store(str_repeat('a', 12 * 1024 * 1024 + 1), MediaSource::OwnerUpload);
})->throws(ValidationException::class, 'The image may not be larger than 12 MB.');

it('reports the error under the given field and stores nothing', function (): void {
    try {
        app(MediaUploader::class)->store('not an image', MediaSource::OwnerUpload, field: 'data.cover');
        $this->fail('No exception');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('data.cover');
    }

    expect(Media::count())->toBe(0)->and(Storage::disk('public')->allFiles())->toBe([]);
});
