<?php

declare(strict_types=1);

use App\Actions\ImportRun\RunImportAction;
use App\Enums\ImportSource;
use App\Models\BeachAccessPoint;
use App\Services\Sources\Access\WaltonAccessImporter;
use Database\Seeders\AreaSeeder;
use Database\Seeders\BeachSeeder;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => $this->seed([AreaSeeder::class, BeachSeeder::class]));

it('imports Walton accesses with their numbers', function (): void {
    Http::fake(['services1.arcgis.com/*' => Http::response(fixtureBody('walton/beach-access.json'))]);

    app(RunImportAction::class)->execute(ImportSource::WaltonAccess);

    expect(BeachAccessPoint::where('external_id', '0d9fbb98-0441-4d4e-8275-b0b596e1e898')->first())
        ->name->toBe('Santa Clara Street')->access_number->toBe('18')->is_regional->toBeTrue()->has_lifeguard->toBeTrue()
        ->beach->slug->toBe('seagrove-beach');
});

it('keeps a name that does not follow the access pattern', function (): void {
    $data = WaltonAccessImporter::map(['GlobalID' => 'g-1', 'NAME' => 'Ed Walline Park', 'TYPE' => 'Neighborhood', 'ADA' => 'NA', 'Parking' => 'N', 'LOCATION' => '7 Gulf Shore Dr'], ['x' => -86.23, 'y' => 30.35]);

    expect($data)->name->toBe('Ed Walline Park')->accessNumber->toBeNull()->isRegional->toBeFalse()->isAda->toBeNull()->hasParking->toBeFalse()
        ->and(WaltonAccessImporter::map(['GlobalID' => 'g-2', 'NAME' => 'Bay Access - 3A: Lakeview'], ['x' => -86.2, 'y' => 30.4]))->accessNumber->toBe('3A')->name->toBe('Lakeview')
        ->and(WaltonAccessImporter::map(['GlobalID' => 'g-3', 'NAME' => 'No geometry'], null))->toBeNull();
});
