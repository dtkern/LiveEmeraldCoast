<?php

declare(strict_types=1);

use App\Support\Weekend;
use Carbon\CarbonImmutable;

dataset('weekends', [
    'Thursday 11:30 PM (already Friday in UTC)' => ['2026-12-25 05:30', '2026-12-25 06:00', '2026-12-28 06:00'],
    'Friday noon' => ['2026-12-25 18:00', '2026-12-25 06:00', '2026-12-28 06:00'],
    'Sunday 11:30 PM' => ['2026-12-28 05:30', '2026-12-25 06:00', '2026-12-28 06:00'],
    'Monday 12:30 AM' => ['2026-12-28 06:30', '2027-01-01 06:00', '2027-01-04 06:00'],
    'Wednesday' => ['2026-12-23 18:00', '2026-12-25 06:00', '2026-12-28 06:00'],
    'Across the spring clock change' => ['2027-03-10 18:00', '2027-03-12 06:00', '2027-03-15 05:00'],
]);

it('finds the weekend in coast time', function (string $nowUtc, string $from, string $to): void {
    [$start, $end] = Weekend::around(CarbonImmutable::parse($nowUtc, 'UTC'));
    expect($start->timezone->getName())->toBe('UTC')
        ->and($start->format('Y-m-d H:i'))->toBe($from)->and($end->format('Y-m-d H:i'))->toBe($to);
})->with('weekends');

it('labels the weekend by its three days', function (): void {
    expect(Weekend::label(Weekend::around(CarbonImmutable::parse('2026-12-23 18:00', 'UTC'))))->toBe('Friday, December 25 – Sunday, December 27')
        ->and(Weekend::shortLabel(Weekend::around(CarbonImmutable::parse('2026-12-23 18:00', 'UTC'))))->toBe('Dec 25–27')
        ->and(Weekend::shortLabel(Weekend::around(CarbonImmutable::parse('2027-01-27 18:00', 'UTC'))))->toBe('Jan 29–31')
        ->and(Weekend::shortLabel(Weekend::around(CarbonImmutable::parse('2027-04-28 18:00', 'UTC'))))->toBe('Apr 30–May 2');
});
