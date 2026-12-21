<?php

declare(strict_types=1);

use App\Actions\Beach\AssignAccessPointsAction;
use App\Actions\Beach\MergeBeachesAction;
use App\Models\Beach;
use App\Models\BeachAccessPoint;
use App\Models\Redirect;
use Illuminate\Validation\ValidationException;

it('merges a beach into another with a redirect', function (): void {
    [$from, $into] = Beach::factory()->count(2)->create();
    BeachAccessPoint::factory()->count(2)->for($from)->create();

    app(MergeBeachesAction::class)->execute($from, $into);

    expect($into->accessPoints()->count())->toBe(2)
        ->and($from->fresh())->is_visible->toBeFalse()->merged_into_id->toBe($into->id)
        ->and(Redirect::where('from_path', '/beaches/'.$from->slug)->value('to_url'))->toBe('/beaches/'.$into->slug);
});

it('keeps merged points on their new beach when points are reassigned', function (): void {
    $from = Beach::factory()->create(['latitude' => 30.39, 'longitude' => -86.50]);
    $into = Beach::factory()->create(['latitude' => 30.30, 'longitude' => -87.40]);
    $point = BeachAccessPoint::factory()->for($from)->create(['latitude' => 30.39, 'longitude' => -86.50]);

    app(MergeBeachesAction::class)->execute($from, $into);
    app(AssignAccessPointsAction::class)->execute();

    expect($point->fresh()->beach_id)->toBe($into->id);
});

it('points earlier merges at the new beach', function (): void {
    [$first, $second, $third] = Beach::factory()->count(3)->create();
    app(MergeBeachesAction::class)->execute($first, $second);

    app(MergeBeachesAction::class)->execute($second, $third);

    expect(Redirect::where('from_path', '/beaches/'.$first->slug)->value('to_url'))->toBe('/beaches/'.$third->slug)
        ->and($first->fresh()->merged_into_id)->toBe($third->id);
});

it('refuses to merge a beach into itself', function (): void {
    $beach = Beach::factory()->create();

    app(MergeBeachesAction::class)->execute($beach, $beach);
})->throws(ValidationException::class, "A beach can't be merged into itself.");

it('refuses to merge into a hidden beach', function (): void {
    app(MergeBeachesAction::class)->execute(Beach::factory()->create(), Beach::factory()->hidden()->create());
})->throws(ValidationException::class, 'Merge into a beach that is shown on the site.');
