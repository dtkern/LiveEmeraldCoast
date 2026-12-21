<?php

declare(strict_types=1);

use App\Actions\Beach\AssignAccessPointsAction;
use App\Models\Beach;
use App\Models\BeachAccessPoint;
use App\Repositories\BeachRepository;
use App\Services\Beaches\BeachAssigner;
use Database\Seeders\AreaSeeder;
use Database\Seeders\BeachSeeder;

it('keeps street ends next to a state park out of the park', function (): void {
    $this->seed([AreaSeeder::class, BeachSeeder::class]);
    $beaches = app(BeachRepository::class)->assignable();
    // 0.74 mi from St. Andrews State Park (radius 1.0, keywords) and 1.70 mi from Thomas Drive Beaches (radius 2.2, no keywords)
    $at = ['latitude' => 30.1350, 'longitude' => -85.7480];
    $assigner = app(BeachAssigner::class);

    expect($assigner->beachFor(BeachAccessPoint::factory()->make(['name' => 'Biltmore Beach street end'] + $at), $beaches)->slug)->toBe('thomas-drive-beach')
        ->and($assigner->beachFor(BeachAccessPoint::factory()->make(['name' => 'East Beach', 'area_name' => 'St. Andrews State Park'] + $at), $beaches)->slug)->toBe('st-andrews-state-park')
        ->and($assigner->beachFor(BeachAccessPoint::factory()->make(['name' => 'Offshore', 'latitude' => 29.5, 'longitude' => -86.0]), $beaches))->toBeNull();
});

it('matches keywords without regard to case', function (): void {
    $park = Beach::factory()->create(['latitude' => 30.39, 'longitude' => -86.50, 'assign_keywords' => ['Deer Lake']]);

    $point = BeachAccessPoint::factory()->make(['name' => 'DEER LAKE STATE PARK', 'latitude' => 30.39, 'longitude' => -86.501]);

    expect(app(BeachAssigner::class)->beachFor($point, collect([$park]))?->id)->toBe($park->id);
});

it('reassigns every point whose beach is not locked and counts the moves', function (): void {
    $near = Beach::factory()->create(['latitude' => 30.39, 'longitude' => -86.50, 'assign_radius_miles' => 1.0]);
    $other = Beach::factory()->create(['latitude' => 30.30, 'longitude' => -87.40]);
    $moves = BeachAccessPoint::factory()->for($other)->create(['latitude' => 30.39, 'longitude' => -86.505]);
    $stays = BeachAccessPoint::factory()->for($near)->create(['latitude' => 30.39, 'longitude' => -86.505]);
    $locked = BeachAccessPoint::factory()->for($other)->locked(['beach_id'])->create(['latitude' => 30.39, 'longitude' => -86.505]);
    $lost = BeachAccessPoint::factory()->for($near)->create(['latitude' => 29.5, 'longitude' => -86.0]);

    expect(app(AssignAccessPointsAction::class)->execute())->toBe(2)
        ->and($moves->fresh()->beach_id)->toBe($near->id)
        ->and($stays->fresh()->beach_id)->toBe($near->id)
        ->and($locked->fresh()->beach_id)->toBe($other->id)
        ->and($lost->fresh()->beach_id)->toBeNull()
        ->and(app(AssignAccessPointsAction::class)->execute())->toBe(0);
});

it('leaves hidden and merged beaches out of assignment', function (): void {
    Beach::factory()->hidden()->create(['latitude' => 30.39, 'longitude' => -86.50]);
    $point = BeachAccessPoint::factory()->create(['latitude' => 30.39, 'longitude' => -86.50]);

    app(AssignAccessPointsAction::class)->execute();

    expect($point->fresh()->beach_id)->toBeNull();
});
