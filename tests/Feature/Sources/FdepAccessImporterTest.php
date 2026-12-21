<?php

declare(strict_types=1);

use App\Actions\BeachAccessPoint\SaveAccessPointAction;
use App\Actions\BeachAccessPoint\UnlockAccessPointAction;
use App\Actions\ImportRun\RunImportAction;
use App\Enums\County;
use App\Enums\ImportRunStatus;
use App\Enums\ImportSource;
use App\Models\Beach;
use App\Models\BeachAccessPoint;
use App\Services\Sources\Access\FdepAccessImporter;
use Database\Seeders\AreaSeeder;
use Database\Seeders\BeachSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => $this->seed([AreaSeeder::class, BeachSeeder::class]));

it('imports DEP accesses with unknown amenities left unknown', function (): void {
    Http::fake(['ca.dep.state.fl.us/*' => Http::response(fixtureBody('fdep/beach-access.json'))]);

    $run = app(RunImportAction::class)->execute(ImportSource::FdepAccess);
    $michigan = BeachAccessPoint::where('external_id', '34SR008000')->first();

    expect($run->status)->toBe(ImportRunStatus::Succeeded)->and($run->created)->toBe(8)
        ->and($michigan)->has_parking->toBeTrue()->parking_spaces->toBe(36)->has_restrooms->toBeFalse()->has_showers->toBeNull()
        ->and($michigan->beach->slug)->toBe('navarre-beach')
        ->and(BeachAccessPoint::where('external_id', '35ES052000-1882')->value('name'))->toBe('Perdido Key Public Beach Access #4')
        ->and(BeachAccessPoint::where('external_id', '35ES037000')->value('is_visible'))->toBeFalse();   // Quietwater Beach, hidden by default
    Http::assertSent(fn (Request $r): bool => str_contains(urldecode($r->url()), "COUNTY IN ('Bay','Walton','Okaloosa','Santa Rosa','Escambia')"));
});

it('keeps owner edits and hides what the source stopped returning', function (): void {
    $without = fixtureWithout('fdep/beach-access.json', 'STATE_ID', '31BA066000');
    Http::fake(['ca.dep.state.fl.us/*' => Http::sequence()->push(fixtureBody('fdep/beach-access.json'))->push($without)->push($without)]);

    app(RunImportAction::class)->execute(ImportSource::FdepAccess);
    $point = BeachAccessPoint::where('external_id', '34SR008000')->first();
    app(SaveAccessPointAction::class)->execute($point, ['name' => 'Michigan Street (Navarre)', 'beach_id' => Beach::where('slug', 'opal-beach')->value('id'), 'is_visible' => false]);
    $run = app(RunImportAction::class)->execute(ImportSource::FdepAccess);

    expect($point->fresh())->name->toBe('Michigan Street (Navarre)')->beach->slug->toBe('opal-beach')->is_visible->toBeFalse()
        ->and(BeachAccessPoint::where('external_id', '31BA066000')->value('missing_since'))->not->toBeNull()
        ->and($run->hidden)->toBe(1);

    app(UnlockAccessPointAction::class)->execute($point->fresh());
    app(RunImportAction::class)->execute(ImportSource::FdepAccess);

    expect($point->fresh())->name->toBe('Michigan Street')->beach->slug->toBe('navarre-beach')->is_visible->toBeFalse();
});

it('maps a record without an access name or coordinates', function (): void {
    $attributes = ['STATE_ID' => '31BA001000', 'OBJECTID' => 1, 'ACCESS_NAME' => ' ', 'BEACH_OR_CITY_NAME' => 'Mexico Beach', 'COUNTY' => 'Bay',
        'Y_LATITUDE' => 29.94, 'X_LONGITUDE' => -85.41, 'REGULAR_PARKING' => 'YES ', 'NUMBER_OF_SPACES' => 0, 'PETS_ALLOWED' => 'no'];

    $data = FdepAccessImporter::map($attributes, null);

    expect($data)->name->toBe('Mexico Beach')->county->toBe(County::Bay)->latitude->toBe(29.94)
        ->hasParking->toBeTrue()->parkingSpaces->toBeNull()->allowsDogs->toBeFalse()
        ->and(FdepAccessImporter::map(['STATE_ID' => 'X', 'COUNTY' => 'Bay', 'ACCESS_NAME' => 'Nowhere'], null))->toBeNull();
});

it('warns about the records it skips', function (): void {
    $body = json_decode(fixtureBody('fdep/beach-access.json'), true);
    $body['features'][] = ['attributes' => ['OBJECTID' => 9999, 'STATE_ID' => '31BA999000', 'COUNTY' => 'Bay', 'ACCESS_NAME' => 'Ghost']];
    $body['features'][] = ['attributes' => ['OBJECTID' => 9998, 'STATE_ID' => '30GU001000', 'COUNTY' => 'Gulf', 'ACCESS_NAME' => 'Elsewhere'], 'geometry' => ['x' => -85.3, 'y' => 29.8]];
    Http::fake(['ca.dep.state.fl.us/*' => Http::response($body)]);

    $run = app(RunImportAction::class)->execute(ImportSource::FdepAccess);

    expect($run->created)->toBe(8)->and($run->warnings)->toBe(['Skipped 31BA999000: no coordinates']);
});
