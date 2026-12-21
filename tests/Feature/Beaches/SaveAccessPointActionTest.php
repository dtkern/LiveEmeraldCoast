<?php

declare(strict_types=1);

use App\Actions\BeachAccessPoint\SaveAccessPointAction;
use App\Actions\BeachAccessPoint\UnlockAccessPointAction;
use App\Enums\AccessPointSource;
use App\Enums\County;
use App\Models\Beach;
use App\Models\BeachAccessPoint;
use Illuminate\Validation\ValidationException;

it('locks the fields the owner changes on an imported point', function (): void {
    $point = BeachAccessPoint::factory()->fdep('34SR008000')->create(['name' => 'Michigan Street', 'has_restrooms' => null]);

    app(SaveAccessPointAction::class)->execute($point, ['name' => 'Michigan Street access', 'has_restrooms' => true] + $point->only(['beach_id', 'is_visible']));

    expect($point->fresh()->locked_fields)->toEqualCanonicalizing(['name', 'has_restrooms']);
});

it('changes only the keys it is given', function (): void {
    $point = BeachAccessPoint::factory()->walton('abc')->create(['name' => 'Access 18', 'has_parking' => true, 'address' => '1 Gulf Dr']);

    app(SaveAccessPointAction::class)->execute($point, ['is_visible' => false]);

    expect($point->fresh())
        ->name->toBe('Access 18')
        ->has_parking->toBeTrue()
        ->address->toBe('1 Gulf Dr')
        ->is_visible->toBeFalse()
        ->locked_fields->toBeEmpty();
});

it('creates an owner point and assigns it to the beach around it', function (): void {
    $beach = Beach::factory()->create(['latitude' => 30.39, 'longitude' => -86.50]);

    $point = app(SaveAccessPointAction::class)->execute(null, [
        'name' => 'Harbor walk steps', 'county' => County::Okaloosa->value, 'latitude' => 30.3901, 'longitude' => -86.5001, 'has_parking' => false,
    ]);

    expect($point)
        ->source->toBe(AccessPointSource::Owner)
        ->external_id->toBeNull()
        ->beach_id->toBe($beach->id)
        ->has_parking->toBeFalse()
        ->has_restrooms->toBeNull()
        ->is_visible->toBeTrue();
});

it('keeps the beach the owner picks for a new point', function (): void {
    $beach = Beach::factory()->create(['latitude' => 30.30, 'longitude' => -87.40]);

    $point = app(SaveAccessPointAction::class)->execute(null, [
        'name' => 'Far away', 'county' => County::Escambia->value, 'latitude' => 30.39, 'longitude' => -86.50, 'beach_id' => $beach->id,
    ]);

    expect($point->beach_id)->toBe($beach->id)->and($point->locked_fields)->toBe(['beach_id']);
});

it('refuses a new point without a name or coordinates', function (): void {
    app(SaveAccessPointAction::class)->execute(null, ['county' => County::Bay->value]);
})->throws(ValidationException::class);

it('refuses a beach that does not exist', function (): void {
    $point = BeachAccessPoint::factory()->create();

    app(SaveAccessPointAction::class)->execute($point, ['beach_id' => 999999]);
})->throws(ValidationException::class);

it('lets the import update a point again', function (): void {
    $point = BeachAccessPoint::factory()->fdep('X1')->locked(['name', 'beach_id'])->create();

    expect(app(UnlockAccessPointAction::class)->execute($point)->fresh()->locked_fields)->toBeEmpty();
});
