<?php

declare(strict_types=1);

use App\Actions\Setting\SaveSettingsAction;

it('lets crawlers in, except the dashboard and previews, and names the sitemap', function (): void {
    $this->get('/robots.txt')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertContent("User-agent: *\nDisallow: /admin\nDisallow: /preview\n\nSitemap: ".url('/sitemap.xml')."\n");
});

it('keeps every crawler out when the whole site is hidden from search', function (): void {
    app(SaveSettingsAction::class)->execute(['seo.noindex_all' => true]);

    $this->get('/robots.txt')->assertContent("User-agent: *\nDisallow: /\n\nSitemap: ".url('/sitemap.xml')."\n");
});
