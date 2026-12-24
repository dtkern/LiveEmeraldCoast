<?php

declare(strict_types=1);

use App\Services\Newsletter\NewsletterWeek;
use Carbon\CarbonImmutable;

/**
 * A moment as Central wall time, for reading the assertions.
 */
function central(CarbonImmutable $moment): string
{
    return $moment->setTimezone('America/Chicago')->format('Y-m-d H:i D');
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-06 15:00', 'America/Chicago'));   // a Wednesday
});

it('takes the coming Thursday as the week', function (): void {
    $week = NewsletterWeek::upcoming(CarbonImmutable::now());

    expect($week->sendsOn()->toDateString())->toBe('2027-01-07')
        ->and(central($week->buildAt('12:00')))->toBe('2027-01-06 12:00 Wed')
        ->and(central($week->sendAt('06:00')))->toBe('2027-01-07 06:00 Thu')
        ->and(central($week->catchUpUntil()))->toBe('2027-01-07 12:00 Thu');
});

it('keeps Thursday as its own week all day, and moves on on Friday', function (): void {
    expect(NewsletterWeek::upcoming(CarbonImmutable::parse('2027-01-07 23:30', 'America/Chicago'))->sendsOn()->toDateString())->toBe('2027-01-07')
        ->and(NewsletterWeek::upcoming(CarbonImmutable::parse('2027-01-08 00:10', 'America/Chicago'))->sendsOn()->toDateString())->toBe('2027-01-14')
        ->and(NewsletterWeek::upcoming(CarbonImmutable::parse('2027-01-08 05:30', 'UTC'))->sendsOn()->toDateString())->toBe('2027-01-07');   // still Thursday evening in Chicago
});

it('splits the window into the weekend days and next week', function (): void {
    $days = NewsletterWeek::upcoming(CarbonImmutable::now())->days();

    expect(array_keys($days))->toBe(['friday', 'saturday', 'sunday', 'next_week'])
        ->and(central($days['friday'][0]))->toBe('2027-01-08 00:00 Fri')
        ->and(central($days['saturday'][0]))->toBe('2027-01-09 00:00 Sat')
        ->and(central($days['saturday'][1]))->toBe('2027-01-10 00:00 Sun')
        ->and(central($days['sunday'][1]))->toBe('2027-01-11 00:00 Mon')
        ->and(central($days['next_week'][0]))->toBe('2027-01-11 00:00 Mon')
        ->and(central($days['next_week'][1]))->toBe('2027-01-15 00:00 Fri')
        ->and($days['friday'][0]->getTimezone()->getName())->toBe('UTC');
});

it('keeps midnight Central across the spring clock change', function (): void {
    $week = NewsletterWeek::forDate(CarbonImmutable::parse('2027-03-11'));   // DST starts Sunday March 14
    $days = $week->days();

    expect(central($days['sunday'][0]))->toBe('2027-03-14 00:00 Sun')
        ->and(central($days['sunday'][1]))->toBe('2027-03-15 00:00 Mon')
        ->and(central($week->windowStart()))->toBe('2027-03-12 00:00 Fri')
        ->and(central($week->windowEnd()))->toBe('2027-03-19 00:00 Fri');
});

it('refuses a date that is not a Thursday', function (): void {
    NewsletterWeek::forDate(CarbonImmutable::parse('2027-01-08'));
})->throws(InvalidArgumentException::class);
