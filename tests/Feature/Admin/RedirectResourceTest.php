<?php

declare(strict_types=1);

use App\Filament\Admin\Resources\Redirects\Pages\EditRedirect;
use App\Filament\Admin\Resources\Redirects\Pages\ListRedirects;
use App\Filament\Admin\Resources\Redirects\RedirectResource;
use App\Models\Redirect;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->owner()->create());
});

it('lists redirects with their uses', function (): void {
    $redirect = Redirect::factory()->create(['from_path' => '/old', 'hits' => 7]);

    $this->get(RedirectResource::getUrl('index'))->assertOk()->assertSee('/old');
    Livewire::test(ListRedirects::class)->assertCanSeeTableRecords([$redirect])->assertTableColumnStateSet('hits', 7, $redirect);
});

it('edits a redirect and shows its errors on the form', function (): void {
    $redirect = Redirect::factory()->create(['from_path' => '/old', 'to_url' => '/new']);

    Livewire::test(EditRedirect::class, ['record' => $redirect->getRouteKey()])
        ->fillForm(['to_url' => '/newer', 'status_code' => 302])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($redirect->refresh()->to_url)->toBe('/newer')->and($redirect->status_code)->toBe(302);

    Livewire::test(EditRedirect::class, ['record' => $redirect->getRouteKey()])
        ->fillForm(['to_url' => '/old'])
        ->call('save')
        ->assertHasFormErrors(['to_url']);
});

it('deletes a redirect', function (): void {
    $redirect = Redirect::factory()->create();

    Livewire::test(EditRedirect::class, ['record' => $redirect->getRouteKey()])->callAction('delete')->assertRedirect(RedirectResource::getUrl('index'));

    expect(Redirect::count())->toBe(0);
});
