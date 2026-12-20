<?php

declare(strict_types=1);

use App\Actions\Redirect\SaveRedirectAction;
use App\Filament\Admin\Resources\Redirects\Pages\CreateRedirect;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

it('redirects an old address and counts the hit', function (): void {
    Page::factory()->custom('new-page')->published()->create();
    $redirect = app(SaveRedirectAction::class)->execute(null, ['from_path' => '/Old-Page/', 'to_url' => '/new-page', 'status_code' => 301]);

    expect($redirect->from_path)->toBe('/old-page');

    $this->get('/old-page')->assertStatus(301)->assertRedirect('/new-page');
    $this->get('/OLD-PAGE/')->assertRedirect();

    expect($redirect->refresh()->hits)->toBe(2)->and($redirect->last_hit_at)->not->toBeNull();
});

it('redirects to another site with a 302', function (): void {
    Redirect::factory()->create(['from_path' => '/partner', 'to_url' => 'https://partner.example/offer', 'status_code' => 302]);

    $this->get('/partner')->assertStatus(302)->assertRedirect('https://partner.example/offer');
});

it('never hides a live page', function (): void {
    Page::factory()->custom('our-beaches')->published()->create();
    $redirect = Redirect::factory()->create(['from_path' => '/our-beaches', 'to_url' => '/elsewhere']);

    $this->get('/our-beaches')->assertOk();

    expect($redirect->refresh()->hits)->toBe(0);
});

it('only redirects reads', function (): void {
    Redirect::factory()->create(['from_path' => '/old-form', 'to_url' => '/new-form']);

    $this->post('/old-form')->assertStatus(405);
});

it('refuses a redirect to itself', function (): void {
    app(SaveRedirectAction::class)->execute(null, ['from_path' => '/same', 'to_url' => '/same/', 'status_code' => 301]);
})->throws(ValidationException::class, "A redirect can't point to itself.");

it('refuses a chain', function (): void {
    Redirect::factory()->create(['from_path' => '/b', 'to_url' => '/c']);

    app(SaveRedirectAction::class)->execute(null, ['from_path' => '/a', 'to_url' => '/b', 'status_code' => 301]);
})->throws(ValidationException::class, 'That address already redirects somewhere else. Point to the final address instead.');

it('refuses a loop', function (): void {
    Redirect::factory()->create(['from_path' => '/b', 'to_url' => '/a']);

    app(SaveRedirectAction::class)->execute(null, ['from_path' => '/a', 'to_url' => url('/b'), 'status_code' => 301]);
})->throws(ValidationException::class, 'That address already redirects somewhere else. Point to the final address instead.');

it('refuses a malformed or taken source', function (array $data): void {
    Redirect::factory()->create(['from_path' => '/taken', 'to_url' => '/x']);

    app(SaveRedirectAction::class)->execute(null, [...['to_url' => '/target', 'status_code' => 301], ...$data]);
})->with([
    'no slash' => [['from_path' => 'old']],
    'home' => [['from_path' => '/']],
    'taken' => [['from_path' => '/taken']],
    'sitemap' => [['from_path' => '/sitemap.xml']],
    'dashboard' => [['from_path' => '/admin/pages']],
    'bad status' => [['from_path' => '/ok', 'status_code' => 307]],
    'bad target' => [['from_path' => '/ok', 'to_url' => 'javascript:alert(1)']],
])->throws(ValidationException::class);

it('creates a redirect from the dashboard', function (): void {
    $this->actingAs(User::factory()->owner()->create());

    Livewire::test(CreateRedirect::class)
        ->fillForm(['from_path' => '/old', 'to_url' => '/new', 'status_code' => 301])
        ->call('create')
        ->assertHasNoFormErrors();

    Livewire::test(CreateRedirect::class)
        ->fillForm(['from_path' => '/loop', 'to_url' => '/loop', 'status_code' => 301])
        ->call('create')
        ->assertHasFormErrors(['to_url']);

    expect(Redirect::sole()->from_path)->toBe('/old');
});
