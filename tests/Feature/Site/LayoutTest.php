<?php

declare(strict_types=1);

use App\Actions\Setting\SaveSettingsAction;
use App\Contracts\ConditionsProvider;
use App\Data\ConditionsItem;
use App\Data\ConditionsSnapshot;
use App\Models\Beach;
use App\Models\Town;
use Carbon\CarbonImmutable;
use Database\Seeders\AreaSeeder;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    Route::middleware('web')->get('/_test/layout', fn (): string => Blade::render(
        '<x-site::app title="Layout test"><x-slot:hero><div>Hero here</div></x-slot:hero><p>Body here</p></x-site::app>'
    ));
    Route::middleware('web')->get('/_test/plain', fn (): string => Blade::render('<x-site::app title="Plain"><p>Body here</p></x-site::app>'));
});

it('renders the layout with header, town picker, footer areas and no conditions strip', function (): void {
    $this->seed(AreaSeeder::class);

    $this->get('/_test/layout')
        ->assertOk()
        ->assertSee('LiveEmeraldCoast')->assertSee('Destin')->assertSee('Gulf Breeze')
        ->assertSee('<title>Layout test</title>', false)
        ->assertSee('Hero here')->assertSee('Body here')
        ->assertSee('data-header="over-hero"', false)
        ->assertSee('Miramar Beach / Destin')
        ->assertSee('© '.now()->year.' LiveEmeraldCoast')
        ->assertDontSee('data-conditions-strip', false);
});

it('uses the solid header without a hero', function (): void {
    $this->get('/_test/plain')->assertOk()->assertSee('data-header="solid"', false)->assertSee('Body here');
});

it('lists the social profiles that are set', function (): void {
    app(SaveSettingsAction::class)->execute(['social.instagram' => 'https://www.instagram.com/liveemeraldcoast']);

    $this->get('/_test/plain')->assertSee('https://www.instagram.com/liveemeraldcoast')->assertDontSee('facebook.com');
});

it('shows the conditions strip when the provider has a snapshot', function (): void {
    $this->seed(AreaSeeder::class);
    app()->instance(ConditionsProvider::class, new class implements ConditionsProvider
    {
        public function forTown(Town $town): ?ConditionsSnapshot
        {
            return $this->forBeach(Beach::factory()->make(['name' => $town->name.' Beach']));
        }

        public function forBeach(Beach $beach): ?ConditionsSnapshot
        {
            return new ConditionsSnapshot($beach->name, [
                new ConditionsItem('Air', '81°'),
                new ConditionsItem('Flag', 'Green', 'good'),
            ], CarbonImmutable::now());
        }
    });

    $this->get('/_test/layout')->assertSee('data-conditions-strip', false)->assertSee('Conditions at Destin Beach')->assertSee('81°')->assertSee('Green');
});

it('marks the chosen town in the picker', function (): void {
    $this->seed(AreaSeeder::class);

    $this->withCookie('lec_town', 'pensacola')->get('/_test/layout')
        ->assertSee('data-current-town="pensacola"', false);
});
