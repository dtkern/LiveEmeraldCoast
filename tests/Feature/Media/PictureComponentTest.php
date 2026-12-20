<?php

declare(strict_types=1);

use App\Enums\MediaSource;
use App\Models\Media;
use Illuminate\Support\Facades\Blade;

it('renders srcset and the credit line for credited non-owner media', function (): void {
    $media = Media::factory()->create(['source' => MediaSource::Wikimedia, 'credit' => 'Jane Doe', 'license' => 'CC BY-SA 4.0', 'credit_url' => 'https://commons.wikimedia.org/x']);
    $html = Blade::render('<x-site.picture :media="$m" sizes="100vw" />', ['m' => $media]);

    expect($html)->toContain('srcset=')->toContain('Jane Doe')->toContain('CC BY-SA 4.0')
        ->toContain('href="https://commons.wikimedia.org/x"')
        ->toContain('loading="lazy"')->toContain('sizes="100vw"')
        ->toContain('width="'.$media->width.'"');
});

it('loads eagerly with high priority and shows no credit for owner uploads', function (): void {
    $media = Media::factory()->create(['source' => MediaSource::OwnerUpload, 'credit' => 'Me', 'alt' => 'Beach']);
    $html = Blade::render('<x-site.picture :media="$m" sizes="50vw" :eager="true" class="hero" />', ['m' => $media]);

    expect($html)->toContain('loading="eager"')->toContain('fetchpriority="high"')
        ->toContain('alt="Beach"')->toContain('class="hero"')
        ->not->toContain('<small');
});

it('picks the smallest variant at least as wide as asked', function (): void {
    $media = Media::factory()->create();

    expect($media->url(500))->toEndWith(str_replace('.webp', '-960.webp', basename($media->path)))
        ->and($media->url(2000))->toEndWith(basename($media->path))
        ->and($media->url())->toEndWith(basename($media->path))
        ->and($media->srcset())->toContain('480w')->toContain($media->width.'w');
});
