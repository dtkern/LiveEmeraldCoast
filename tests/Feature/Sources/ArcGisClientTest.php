<?php

declare(strict_types=1);

use App\Exceptions\SourceException;
use App\Services\Sources\ArcGisClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('pages an ArcGIS layer until the transfer limit is no longer exceeded', function (): void {
    Http::fake([
        'example.test/*' => Http::sequence()
            ->push(['features' => [['attributes' => ['A' => 1], 'geometry' => ['x' => -86.5, 'y' => 30.4]]], 'exceededTransferLimit' => true])
            ->push(['features' => [['attributes' => ['A' => 2]]]]),
    ]);

    $features = app(ArcGisClient::class)->query('https://example.test/FeatureServer/0', ['where' => '1=1']);

    expect($features)->toHaveCount(2)
        ->and($features[0])->toBe(['attributes' => ['A' => 1], 'geometry' => ['x' => -86.5, 'y' => 30.4]])
        ->and($features[1])->toBe(['attributes' => ['A' => 2], 'geometry' => null]);
    Http::assertSent(fn (Request $r): bool => str_contains($r->url(), '/FeatureServer/0/query') && str_contains($r->url(), 'f=json') && str_contains($r->url(), 'outSR=4326') && str_contains($r->url(), 'resultOffset=1'));
});

it('refuses an ArcGIS error body', function (): void {
    Http::fake(['example.test/*' => Http::response(['error' => ['code' => 400, 'message' => 'Invalid query']])]);

    app(ArcGisClient::class)->query('https://example.test/FeatureServer/0', ['where' => '1=1']);
})->throws(SourceException::class, 'ArcGIS error 400: Invalid query');

it('refuses a body that is not JSON', function (): void {
    Http::fake(['example.test/*' => Http::response('<html>Maintenance</html>')]);

    app(ArcGisClient::class)->query('https://example.test/FeatureServer/0', []);
})->throws(SourceException::class, 'ArcGIS answered something other than JSON');
