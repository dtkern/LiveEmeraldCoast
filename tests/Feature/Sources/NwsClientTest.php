<?php

declare(strict_types=1);

use App\Exceptions\SourceException;
use App\Services\Sources\Nws\NwsClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('reads a point\'s grid, zone and stations with coordinates rounded to 4 decimals', function (): void {
    Http::fake([
        'api.weather.gov/points/30.3935,-86.4958' => Http::response(fixtureBody('nws/points-destin.json')),
        'api.weather.gov/gridpoints/MOB/111,57/stations*' => Http::response(fixtureBody('nws/stations-destin.json')),
    ]);
    $client = app(NwsClient::class);

    $point = $client->point(30.39350001, -86.49579999);

    expect($point)->office->toBe('MOB')->gridX->toBe(111)->gridY->toBe(57)->zone->toBe('FLZ206')
        ->and($client->nearestStation($point))->toBe('KDTS');
    Http::assertSent(fn (Request $r): bool => str_contains($r->url(), '/stations?limit=3'));
});

it('asks for the alerts of several zones at once', function (): void {
    Http::fake(['api.weather.gov/alerts/active*' => Http::response(fixtureBody('nws/alerts-point-destin.json'))]);

    expect(app(NwsClient::class)->activeAlerts(['FLZ108', 'FLZ206']))->toHaveCount(1);
    Http::assertSent(fn (Request $r): bool => urldecode($r->url()) === 'https://api.weather.gov/alerts/active?zone=FLZ108,FLZ206');
});

it('turns an NWS error into a SourceException', function (): void {
    Http::fake(['api.weather.gov/*' => Http::response(['title' => 'Not Found'], 404)]);

    app(NwsClient::class)->latestObservation('KXXX');
})->throws(SourceException::class, 'NWS HTTP 404');
