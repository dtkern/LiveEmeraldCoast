<?php

declare(strict_types=1);

use App\Actions\Area\SaveAreaAction;
use App\Actions\Town\SaveTownAction;
use App\Enums\County;
use App\Filament\Admin\Resources\Areas\Pages\CreateArea;
use App\Filament\Admin\Resources\Areas\Pages\EditArea;
use App\Filament\Admin\Resources\Areas\Pages\ListAreas;
use App\Filament\Admin\Resources\Towns\Pages\CreateTown;
use App\Filament\Admin\Resources\Towns\Pages\EditTown;
use App\Filament\Admin\Resources\Towns\Pages\ListTowns;
use App\Models\Area;
use App\Models\Town;
use App\Models\User;
use App\Repositories\AreaRepository;
use Database\Seeders\AreaSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(AreaSeeder::class);
    $this->actingAs(User::factory()->owner()->create());
});

it('renames a town and changes its areas through SaveTownAction', function (): void {
    $town = Town::where('slug', 'holley')->first();
    $pensacola = Area::where('slug', 'pensacola')->first();

    app(SaveTownAction::class)->execute($town, ['name' => 'Holley by the Sea', 'area_ids' => [$pensacola->id]]);

    expect($town->refresh()->name)->toBe('Holley by the Sea')
        ->and($town->areas->pluck('slug')->all())->toBe(['pensacola']);
});

it('hides a hidden town from the ordered areas', function (): void {
    app(SaveTownAction::class)->execute(Town::where('slug', 'pace')->first(), ['is_visible' => false]);

    expect(app(AreaRepository::class)->ordered()->firstWhere('slug', 'pensacola')->towns->pluck('slug')->all())->not->toContain('pace');
});

it('refuses a duplicate or malformed town slug', function (string $slug): void {
    app(SaveTownAction::class)->execute(null, [
        'name' => 'X', 'slug' => $slug, 'county' => County::Bay->value, 'latitude' => 30.1, 'longitude' => -85.6,
    ]);
})->with(['destin', 'Not A Slug'])->throws(ValidationException::class);

it('saves an area with its towns through SaveAreaAction', function (): void {
    $area = app(SaveAreaAction::class)->execute(null, [
        'name' => '30A', 'slug' => 'thirty-a', 'position' => 7,
        'town_ids' => Town::whereIn('slug', ['seaside', 'watercolor'])->pluck('id')->all(),
    ]);

    expect($area->towns->pluck('slug')->sort()->values()->all())->toBe(['seaside', 'watercolor']);
});

it('shows the area and town screens', function (): void {
    Livewire::test(ListAreas::class)->assertCanSeeTableRecords(Area::all());
    Livewire::test(ListTowns::class)->assertCanSeeTableRecords(Town::orderBy('name')->limit(10)->get());

    $town = Town::where('slug', 'navarre')->first();
    Livewire::test(EditTown::class, ['record' => $town->getRouteKey()])
        ->fillForm(['name' => 'Navarre FL'])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($town->refresh()->name)->toBe('Navarre FL')
        ->and($town->areas->pluck('slug')->all())->toBe(['navarre']);

    Livewire::test(CreateTown::class)
        ->fillForm(['name' => 'Rosemary Hills', 'slug' => 'rosemary-hills', 'county' => County::Walton->value, 'latitude' => 30.28, 'longitude' => -86.01, 'area_ids' => [Area::where('slug', 'panama-city')->value('id')]])
        ->call('create')
        ->assertHasNoFormErrors();
    expect(Town::where('slug', 'rosemary-hills')->first()->areas->pluck('slug')->all())->toBe(['panama-city']);

    $area = Area::where('slug', 'navarre')->first();
    Livewire::test(EditArea::class, ['record' => $area->getRouteKey()])
        ->fillForm(['description' => 'Quiet beaches between Destin and Pensacola.'])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($area->refresh()->description)->toBe('Quiet beaches between Destin and Pensacola.')
        ->and($area->towns)->toHaveCount(4);
});

it('shows a slug error on the town form', function (): void {
    Livewire::test(CreateTown::class)
        ->fillForm(['name' => 'Destin', 'slug' => 'destin', 'county' => County::Okaloosa->value, 'latitude' => 30.39, 'longitude' => -86.49])
        ->call('create')
        ->assertHasFormErrors(['slug']);
});

it('creates an area and shows slug errors on the edit forms', function (): void {
    Livewire::test(CreateArea::class)
        ->fillForm(['name' => 'Perdido', 'slug' => 'perdido', 'position' => 7])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Area::where('slug', 'perdido')->exists())->toBeTrue();

    Livewire::test(EditArea::class, ['record' => Area::where('slug', 'navarre')->first()->getRouteKey()])
        ->fillForm(['slug' => 'pensacola'])
        ->call('save')
        ->assertHasFormErrors(['slug']);

    Livewire::test(EditTown::class, ['record' => Town::where('slug', 'navarre')->first()->getRouteKey()])
        ->fillForm(['slug' => 'Not A Slug'])
        ->call('save')
        ->assertHasFormErrors(['slug']);
});
