<?php

declare(strict_types=1);

use App\Enums\PageKind;
use App\Models\Media;
use App\Models\Page;
use App\Models\Post;
use App\Models\Town;
use App\Models\User;
use App\Services\Content\SectionRegistry;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('public');
});

it('seeds the browser suite content, the same way every time', function (): void {
    $this->artisan('lec:browser:seed')->assertSuccessful();
    Page::query()->where('slug', 'e2e-admin-page')->update(['title' => 'Changed by a test', 'status' => 'published']);
    $this->artisan('lec:browser:seed')->assertSuccessful();

    $owner = User::query()->where('email', 'owner@e2e.test')->sole();
    $home = Page::query()->where('kind', PageKind::Home)->sole();
    $expected = [];

    foreach (app(SectionRegistry::class)->all() as $definition) {
        foreach ($definition->variants as $variant) {
            $expected[] = $definition->type.'.'.$variant;
        }
    }

    expect($owner->is_owner)->toBeTrue()
        ->and(Hash::check('e2e-password-123', $owner->password))->toBeTrue()
        ->and($home->isPublished())->toBeTrue()
        ->and(array_map(fn (array $section): string => $section['type'].'.'.$section['variant'], $home->sections))->toBe($expected)
        ->and(Page::query()->where('slug', 'e2e-page')->sole()->isPublished())->toBeTrue()
        ->and(Page::query()->where('slug', 'e2e-admin-page')->sole()->title)->toBe('E2E admin page')
        ->and(Page::query()->where('slug', 'e2e-admin-page')->sole()->isPublished())->toBeFalse()
        ->and(Page::query()->where('kind', PageKind::Intro)->sole()->subject->is(Town::where('slug', 'destin')->sole()))->toBeTrue()
        ->and(Post::query()->where('slug', 'e2e-post')->sole()->isLive())->toBeTrue()
        ->and(Post::query()->where('slug', 'e2e-post')->sole()->cover_media_id)->not->toBeNull()
        ->and(User::count())->toBe(1)
        ->and(Page::count())->toBe(4)
        ->and(Post::count())->toBe(1)
        ->and(Media::count())->toBe(2);

    $this->get('/')->assertOk()->assertSee('E2E');
    $this->get('/e2e-page')->assertOk();
    $this->get('/blog/e2e-post')->assertOk();
    $this->get('/towns/destin')->assertOk()->assertSee('E2E intro for Destin');
});

it('refuses to run in production', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    $this->artisan('lec:browser:seed')->expectsOutputToContain('never in production')->assertFailed();

    expect(User::count())->toBe(0)->and(Page::count())->toBe(0);
});
