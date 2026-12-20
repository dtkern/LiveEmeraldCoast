<?php

declare(strict_types=1);

use App\Support\SitePath;

it('normalizes a path', function (string $path, string $expected): void {
    expect(SitePath::normalize($path))->toBe($expected);
})->with([
    ['/Old-Page/', '/old-page'],
    ['old//page?x=1#top', '/old/page'],
    ['/', '/'],
    ['', '/'],
]);

it('finds the site path of a target', function (): void {
    config(['app.url' => 'https://liveemeraldcoast.com']);

    expect(SitePath::ofTarget('/New/'))->toBe('/new')
        ->and(SitePath::ofTarget('https://www.liveemeraldcoast.com/Blog/'))->toBe('/blog')
        ->and(SitePath::ofTarget('https://partner.example/offer'))->toBeNull()
        ->and(SitePath::ofTarget('//evil.example/x'))->toBeNull();
});
