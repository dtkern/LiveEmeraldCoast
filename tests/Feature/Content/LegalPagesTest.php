<?php

declare(strict_types=1);

use App\Actions\Page\InstallLegalPagesAction;
use App\Actions\Page\SavePageAction;
use App\Actions\Page\UnpublishPageAction;
use App\Actions\Setting\SaveSettingsAction;
use App\Enums\PublishStatus;
use App\Models\Page;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\LegalPagesSeeder;

it('installs the three legal pages once and leaves owner edits alone', function (): void {
    expect(app(InstallLegalPagesAction::class)->execute())->toBe(3);
    $privacy = Page::where('slug', 'privacy')->first();
    app(SavePageAction::class)->execute($privacy, ['title' => 'Our privacy promise']);
    expect(app(InstallLegalPagesAction::class)->execute())->toBe(0)
        ->and($privacy->fresh()->title)->toBe('Our privacy promise');
    $this->get('/privacy')->assertOk()->assertSee('never sold');
    $this->get('/affiliate-disclosure')->assertOk()->assertSee('commission')->assertSee('Sponsored');
});

it('publishes each page with its title and one text section', function (): void {
    app(InstallLegalPagesAction::class)->execute();

    $pages = Page::whereIn('slug', ['privacy', 'terms', 'affiliate-disclosure'])->orderBy('slug')->get();

    expect($pages->pluck('title', 'slug')->all())->toBe([
        'affiliate-disclosure' => 'Affiliate disclosure',
        'privacy' => 'Privacy policy',
        'terms' => 'Terms of use',
    ])
        ->and($pages->every(fn (Page $page): bool => $page->status === PublishStatus::Published))->toBeTrue()
        ->and($pages->map(fn (Page $page): array => array_column($page->sections, 'type'))->unique()->values()->all())->toBe([['rich_text']]);
    $this->get('/terms')->assertOk()->assertSee('Always check the posted flag at the beach.')->assertSee('Florida');
});

it('keeps a page the owner unpublished or rewrote', function (): void {
    app(InstallLegalPagesAction::class)->execute();
    $terms = Page::where('slug', 'terms')->firstOrFail();
    app(UnpublishPageAction::class)->execute($terms);
    $privacy = Page::where('slug', 'privacy')->firstOrFail();
    app(SavePageAction::class)->execute($privacy, ['sections' => [['type' => 'rich_text', 'variant' => 'default', 'data' => ['html' => '<p>Our own words.</p>']]]]);

    expect(app(InstallLegalPagesAction::class)->execute())->toBe(0)
        ->and($terms->fresh()->status)->toBe(PublishStatus::Draft)
        ->and(Page::where('slug', 'terms')->count())->toBe(1);
    $this->get('/privacy')->assertOk()->assertSee('Our own words.')->assertDontSee('never sold');
});

it('links the published legal pages from the footer only', function (): void {
    app(InstallLegalPagesAction::class)->execute();
    app(UnpublishPageAction::class)->execute(Page::where('slug', 'terms')->first());
    $this->get('/')->assertSee('href="'.route('pages.show', 'privacy').'"', false)
        ->assertSee('href="'.route('pages.show', 'affiliate-disclosure').'"', false)
        ->assertDontSee('href="'.route('pages.show', 'terms').'"', false)
        ->assertSee('href="'.route('newsletter.show').'"', false);
});

it('fills in the contact address and the site name', function (): void {
    app(SaveSettingsAction::class)->execute(['site.contact_email' => 'dana@example.test', 'site.name' => 'Coast Guide']);
    app(InstallLegalPagesAction::class)->execute();

    $this->get('/privacy')->assertOk()->assertSee('dana@example.test')->assertSee('Coast Guide')
        ->assertDontSee('{contact_email}')->assertDontSee('{site_name}');
});

it('falls back to the mail sender address when no contact address is set', function (): void {
    config(['mail.from.address' => 'hello@example.test']);
    app(InstallLegalPagesAction::class)->execute();

    $this->get('/privacy')->assertOk()->assertSee('hello@example.test');
});

it('installs the legal pages from the seeders, once', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(LegalPagesSeeder::class);

    expect(Page::whereIn('slug', ['privacy', 'terms', 'affiliate-disclosure'])->count())->toBe(3);
});

it('tells readers the newsletter counts opens and clicks', function (): void {
    app(InstallLegalPagesAction::class)->execute();

    $this->get('/privacy')->assertOk()
        ->assertSee('Our newsletter counts opens with a small image and counts clicks on its links, to learn what readers find useful. You can unsubscribe from any issue with one click.');
});
