<?php

declare(strict_types=1);

use App\Actions\Beach\SaveBeachAction;
use App\Actions\Town\SaveTownAction;
use App\Filament\Admin\Resources\Beaches\Pages\EditBeach;
use App\Filament\Admin\Resources\Towns\Pages\EditTown;
use App\Models\Beach;
use App\Models\Town;
use App\Models\User;
use Database\Seeders\AreaSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(AreaSeeder::class);
    $this->actingAs(User::factory()->owner()->create());
});

it('saves a town\'s and a beach\'s Wikidata id from their forms', function (): void {
    $town = Town::where('slug', 'destin')->first();
    $beach = Beach::factory()->create(['town_id' => $town->id]);

    Livewire::test(EditTown::class, ['record' => $town->getRouteKey()])
        ->assertFormFieldExists('wikidata')
        ->fillForm(['wikidata' => 'Q1018553'])
        ->call('save')
        ->assertHasNoFormErrors();
    Livewire::test(EditBeach::class, ['record' => $beach->getRouteKey()])
        ->fillForm(['wikidata' => 'Q5016360'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($town->refresh()->wikidata)->toBe('Q1018553')
        ->and($beach->refresh()->wikidata)->toBe('Q5016360');
});

it('refuses a Wikidata id that is not a Q number', function (string $wikidata): void {
    $town = Town::where('slug', 'destin')->first();

    expect(fn () => app(SaveTownAction::class)->execute($town, ['wikidata' => $wikidata]))->toThrow(ValidationException::class)
        ->and(fn () => app(SaveBeachAction::class)->execute(Beach::factory()->create(['town_id' => $town->id]), ['wikidata' => $wikidata]))->toThrow(ValidationException::class);
})->with(['Destin', 'Q', 'q12x', 'Q12345678901234567890']);

it('clears a Wikidata id', function (): void {
    $town = Town::where('slug', 'destin')->first();
    $town->update(['wikidata' => 'Q1018553']);

    app(SaveTownAction::class)->execute($town, ['wikidata' => null]);

    expect($town->refresh()->wikidata)->toBeNull();
});
