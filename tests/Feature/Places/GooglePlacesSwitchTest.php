<?php

declare(strict_types=1);

use App\Actions\Setting\SaveSettingsAction;
use App\Filament\Admin\Resources\Places\Pages\EditPlace;
use App\Models\Place;
use App\Models\User;
use App\Services\Budget\MonthlyBudget;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function (): void {
    config(['lec.places.google.key' => 'test-google-key']);
    $this->place = Place::factory()->create(['name' => 'Harbor Grill', 'google_place_id' => 'ChIJ-harbor-grill']);
});

function fakeGoogle(int $status = 200): void
{
    Http::fake(['https://places.googleapis.com/*' => Http::response($status === 200 ? [
        'currentOpeningHours' => ['openNow' => true],
        'rating' => 4.6,
        'userRatingCount' => 1287,
        'googleMapsUri' => 'https://maps.google.com/?cid=123',
    ] : ['error' => ['code' => $status]], $status)]);
}

function switchGoogleOn(int $cap): void
{
    app(SaveSettingsAction::class)->execute(['google_places.on' => true, 'google_places.monthly_cap' => $cap]);
}

it('is off by default: no call is sent, even with a place id', function (): void {
    fakeGoogle();

    $this->get("/places/{$this->place->slug}")->assertOk()->assertDontSee('Information from Google');

    Http::assertNothingSent();
});

it('shows Google\'s hours and rating until the monthly cap is reached', function (): void {
    fakeGoogle();
    switchGoogleOn(2);

    foreach ([1, 2] as $view) {
        $this->get("/places/{$this->place->slug}")->assertOk()
            ->assertSee('Open now')
            ->assertSee('★ 4.6 (1,287) on Google')
            ->assertSee('href="https://maps.google.com/?cid=123"', false)
            ->assertSee('Information from Google');
    }

    $this->get("/places/{$this->place->slug}")->assertOk()->assertDontSee('Information from Google');

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://places.googleapis.com/v1/places/ChIJ-harbor-grill'
        && $request->header('X-Goog-Api-Key') === ['test-google-key']
        && $request->header('X-Goog-FieldMask') === ['currentOpeningHours.openNow,rating,userRatingCount,googleMapsUri']);
});

it('shows "Closed now" when Google says so', function (): void {
    Http::fake(['https://places.googleapis.com/*' => Http::response(['currentOpeningHours' => ['openNow' => false], 'googleMapsUri' => 'https://maps.google.com/?cid=1'])]);
    switchGoogleOn(5);

    $this->get("/places/{$this->place->slug}")->assertSee('Closed now')->assertDontSee('on Google')->assertSee('Information from Google');
});

it('renders the page without the enrichment when Google answers with an error', function (): void {
    fakeGoogle(500);
    switchGoogleOn(5);

    $this->get("/places/{$this->place->slug}")->assertOk()->assertSee('Harbor Grill')->assertDontSee('Information from Google');
});

it('stays off without a key or a place id, and never runs on lists', function (): void {
    fakeGoogle();
    switchGoogleOn(5);
    $plain = Place::factory()->create(['google_place_id' => null]);

    $this->get("/places/{$plain->slug}")->assertOk();
    $this->get('/eat?area=all')->assertOk();
    config(['lec.places.google.key' => null]);
    $this->get("/places/{$this->place->slug}")->assertOk()->assertDontSee('Information from Google');

    Http::assertNothingSent();
});

it('stores nothing from Google', function (): void {
    fakeGoogle();
    switchGoogleOn(5);
    $before = $this->place->fresh()->toArray();
    $settings = DB::table('settings')->count();

    $this->get("/places/{$this->place->slug}")->assertSee('Information from Google');

    expect($this->place->fresh()->toArray())->toBe($before)
        ->and(DB::table('settings')->count())->toBe($settings)
        ->and(DB::table('places')->count())->toBe(1);
});

it('counts the budget per month in coast time', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-31 23:30', 'America/Chicago'));
    $budget = app(MonthlyBudget::class);

    expect($budget->take('test', 1))->toBeTrue()
        ->and($budget->take('test', 1))->toBeFalse()
        ->and($budget->used('test'))->toBe(1);

    $this->travelTo(CarbonImmutable::parse('2027-02-01 00:30', 'America/Chicago'));
    expect($budget->take('test', 1))->toBeTrue()
        ->and($budget->take('other', 0))->toBeFalse();
});

it('shows the switch on Data feeds and the place id field on the place form', function (): void {
    $this->actingAs(User::factory()->owner()->create());

    $this->get('/admin/data-feeds')->assertOk()->assertSee('Google Places: off');
    $this->get('/admin/site-settings')->assertOk()->assertSee('Google Places');

    switchGoogleOn(100);
    app(MonthlyBudget::class)->take('google_places', 100);
    $this->get('/admin/data-feeds')->assertSee('Google Places: on, 1 of 100 calls this month');

    Livewire::test(EditPlace::class, ['record' => $this->place->getRouteKey()])
        ->assertFormFieldExists('google_place_id')
        ->assertSee('Only the place ID is stored, as Google\'s terms require.')
        ->fillForm(['google_place_id' => 'ChIJN1t_tDeuEmsRUsoyG83frY4'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->place->fresh()->google_place_id)->toBe('ChIJN1t_tDeuEmsRUsoyG83frY4');
    Livewire::test(EditPlace::class, ['record' => $this->place->getRouteKey()])
        ->fillForm(['google_place_id' => 'https://maps.google.com/?cid=1'])
        ->call('save')
        ->assertHasFormErrors(['google_place_id']);
});
