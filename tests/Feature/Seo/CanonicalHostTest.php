<?php

declare(strict_types=1);

use App\Http\Middleware\CanonicalHost;
use Illuminate\Http\Request;

beforeEach(function (): void {
    config(['app.url' => 'http://liveemeraldcoast.test']);
});

it('sends www to the bare host without the trailing slash', function (): void {
    $this->get('http://www.liveemeraldcoast.test/blog/?page=2')
        ->assertStatus(301)
        ->assertRedirect('http://liveemeraldcoast.test/blog?page=2');
});

it('drops a trailing slash on the canonical host', function (): void {
    // The test client trims a trailing slash itself, so the middleware gets a hand-made request.
    $response = app(CanonicalHost::class)->handle(Request::create('http://liveemeraldcoast.test/areas/'), fn () => response('next'));

    expect($response->getStatusCode())->toBe(301)
        ->and($response->headers->get('Location'))->toBe('http://liveemeraldcoast.test/areas');

    $this->get('http://liveemeraldcoast.test/areas/?sort=name')->assertStatus(301)->assertRedirect('http://liveemeraldcoast.test/areas?sort=name');
});

it('passes canonical requests and writes through', function (): void {
    $next = fn () => response('next');

    expect(app(CanonicalHost::class)->handle(Request::create('http://liveemeraldcoast.test/areas'), $next)->getContent())->toBe('next')
        ->and(app(CanonicalHost::class)->handle(Request::create('http://www.liveemeraldcoast.test/town', 'POST'), $next)->getContent())->toBe('next');
});

it('sends the www home page to the bare host and leaves other hosts alone', function (): void {
    $this->get('http://www.liveemeraldcoast.test/')->assertStatus(301)->assertRedirect('http://liveemeraldcoast.test/');
    $this->get('http://webserver/areas')->assertOk();
});

it('sends the dashboard on www to the bare host too, so previews keep their signature', function (): void {
    $this->get('http://www.liveemeraldcoast.test/admin/login')->assertStatus(301)->assertRedirect('http://liveemeraldcoast.test/admin/login');
});
