<?php

declare(strict_types=1);

use App\Services\Sources\SourceHttp;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('identifies itself with the site and the contact', function (): void {
    config()->set('app.url', 'http://localhost');
    config()->set('lec.sources.contact', 'hello@example.test');
    Http::fake(['example.test/*' => Http::response('ok')]);

    app(SourceHttp::class)->client()->get('https://example.test/x');

    Http::assertSent(fn (Request $r): bool => $r->header('User-Agent')[0] === 'LiveEmeraldCoast/1.0 (+http://localhost; hello@example.test)');
});

it('leaves the contact out when there is none', function (): void {
    config()->set('app.url', 'http://localhost');
    config()->set('lec.sources.contact', null);
    Http::fake(['example.test/*' => Http::response('ok')]);

    app(SourceHttp::class)->client()->get('https://example.test/x');

    Http::assertSent(fn (Request $r): bool => $r->header('User-Agent')[0] === 'LiveEmeraldCoast/1.0 (+http://localhost)');
});

it('retries a server error, then gives up', function (): void {
    Http::fake(['example.test/*' => Http::sequence()->push('down', 503)->push('ok', 200)]);

    expect(app(SourceHttp::class)->client()->get('https://example.test/x')->body())->toBe('ok');
    Http::assertSentCount(2);
});
