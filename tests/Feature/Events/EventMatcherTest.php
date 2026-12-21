<?php

declare(strict_types=1);

use App\Models\Town;
use App\Services\Events\EventMatcher;

dataset('pairs', [
    'subtitle added' => ['MYSTIC PIZZA The Musical', '19:00', 'Mystic Pizza: The Musical (Touring Production)', '19:00', true],
    'year in one title' => ['30A Songwriters Festival', 'all-day', '30A Songwriters Festival 2027', 'all-day', true],
    'two shows the same day' => ['The Magic School Bus – Lost in the Solar System', '09:45', 'The Magic School Bus – Lost in the Solar System', '11:30', false],
    'different events' => ['Blue Angels Homecoming Air Show', '10:00', 'Blue Angels Practice', '10:00', false],
    'start an hour apart' => ['Jazz Night', '19:00', 'Jazz Night', '20:00', true],
    'one all day, one timed' => ['Seafood Festival', 'all-day', 'Seafood Festival', '10:00', true],
    'short title inside a long one' => ['Gulf Coast Jam', '18:00', 'Gulf Coast Jam with Friends and Many Guests Tonight', '18:00', true],
    'one shared word' => ['Concert', '18:00', 'Concert in the Park Downtown', '18:00', false],
]);

it('tells the same event from a different one', function (string $titleA, string $timeA, string $titleB, string $timeB, bool $same): void {
    $town = Town::factory()->make(['id' => 1, 'latitude' => 30.3935, 'longitude' => -86.4958]);
    $a = eventAt($titleA, '2027-01-10', $timeA, $town);
    $b = eventAt($titleB, '2027-01-10', $timeB, $town);
    expect(app(EventMatcher::class)->isSameEvent($a, $b))->toBe($same)
        ->and(app(EventMatcher::class)->isSameEvent($b, $a))->toBe($same);
})->with('pairs');

it('never matches events in towns miles apart', function (): void {
    $mexicoBeach = Town::factory()->make(['id' => 1, 'latitude' => 29.9480, 'longitude' => -85.4199]);
    $destin = Town::factory()->make(['id' => 2, 'latitude' => 30.3935, 'longitude' => -86.4958]);
    expect(app(EventMatcher::class)->isSameEvent(
        eventAt('Farmers Market', '2027-01-09', '08:00', $mexicoBeach),
        eventAt('Farmers Market', '2027-01-09', '08:00', $destin),
    ))->toBeFalse();
});

it('matches events in two towns when their places are under a mile apart', function (): void {
    $a = Town::factory()->make(['id' => 1, 'latitude' => 30.3935, 'longitude' => -86.4958]);
    $b = Town::factory()->make(['id' => 2, 'latitude' => 30.4000, 'longitude' => -86.4958]);
    expect(app(EventMatcher::class)->isSameEvent(eventAt('Boat Parade', '2027-01-09', '18:00', $a), eventAt('Boat Parade', '2027-01-09', '18:00', $b)))->toBeTrue();
});

it('never matches events on different coast dates', function (): void {
    $town = Town::factory()->make(['id' => 1, 'latitude' => 30.3935, 'longitude' => -86.4958]);
    // 11:30 PM and 12:15 AM: 45 minutes apart, but two coast dates.
    expect(app(EventMatcher::class)->isSameEvent(eventAt('Late Show', '2027-01-09', '23:30', $town), eventAt('Late Show', '2027-01-10', '00:15', $town)))->toBeFalse();
});

it('reduces a title to its telling words', function (): void {
    expect(EventMatcher::tokens('The Beach Boys &amp; Friends LIVE at the Saenger – 2027 Tour, ft. Café Ensemble'))
        ->toBe(['beach', 'boys', 'cafe', 'ensemble', 'friends', 'saenger', 'tour']);
});
