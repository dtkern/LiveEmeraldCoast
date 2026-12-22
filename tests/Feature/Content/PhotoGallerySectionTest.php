<?php

declare(strict_types=1);

use App\Data\PageContext;
use App\Models\Beach;
use App\Models\GalleryPhoto;
use App\Models\Town;
use Database\Seeders\AreaSeeder;
use Database\Seeders\BeachSeeder;

beforeEach(fn () => $this->seed([AreaSeeder::class, BeachSeeder::class]));

it('shows the approved photos of the page\'s beach, newest first, with credits', function (): void {
    $beach = Beach::where('slug', 'navarre-beach')->first();
    GalleryPhoto::factory()->onBeach('navarre-beach')->create(['caption' => 'Older one', 'reviewed_at' => now()->subDay()]);
    GalleryPhoto::factory()->onBeach('navarre-beach')->create(['caption' => 'Newer one', 'reviewed_at' => now()]);
    GalleryPhoto::factory()->onBeach('navarre-beach')->pending()->create(['caption' => 'Waiting one']);
    GalleryPhoto::factory()->onTown($beach->town->slug)->create(['caption' => 'Town one']);
    $html = renderLiveSection('photo_gallery', 'grid', [], PageContext::forRequest($beach));
    expect($html)->toContain('Photos of Navarre Beach')->toMatch('/Newer one.*Older one/s')->not->toContain('Waiting one')->not->toContain('Town one')
        ->and(substr_count($html, '<figure'))->toBe(2)->and($html)->toContain('Photo: ')
        ->toContain('Share your photos of Navarre Beach')->toContain(e(route('filament.account.resources.photos.upload', ['place' => "beach:{$beach->id}"])));
});

it('shows up to twelve photos under the owner\'s heading', function (): void {
    GalleryPhoto::factory()->onTown('destin')->count(13)->create();
    $html = renderLiveSection('photo_gallery', 'grid', ['heading' => 'Around the harbor'], PageContext::forRequest(Town::where('slug', 'destin')->first()));
    expect($html)->toContain('Around the harbor')->and(substr_count($html, '<figure'))->toBe(12);
});

it('invites the first photo', function (): void {
    $destin = Town::where('slug', 'destin')->first();
    $this->get('/towns/destin')->assertSee('No photos yet. Be the first to share one.')
        ->assertSee(route('filament.account.resources.photos.upload', ['place' => "town:{$destin->id}"]), false);
    expect(renderLiveSection('photo_gallery', 'grid', [], new PageContext(null, null)))->toContain('No photos yet. Be the first to share one.');
});
