<?php

declare(strict_types=1);

use App\Actions\ImportRun\RunImportAction;
use App\Data\FeedConfig;
use App\Enums\EventStatus;
use App\Enums\ImportSource;
use App\Models\Event;
use App\Services\Sources\Events\Feeds\IcalReader;
use Carbon\CarbonImmutable;
use Database\Seeders\AreaSeeder;

beforeEach(fn () => $this->seed(AreaSeeder::class));

it('reads an iCal feed with correct zone labels', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 12:00', 'UTC'));
    Http::fake(['mattiekellyartscenter.org/*' => Http::response(fixtureBody('feeds/mattie-kelly.ics'))]);
    $run = app(RunImportAction::class)->execute(ImportSource::EventsMattieKelly);
    $pizza = Event::where('title', 'MYSTIC PIZZA The Musical')->first();
    expect($run->created)->toBe(5)
        ->and($pizza)->starts_at->toDateTimeString()->toBe('2027-01-11 01:00:00')->ends_at->toDateTimeString()->toBe('2027-01-11 03:00:00')
        ->venue_name->toBe('Mattie Kelly Arts Center')->address->toBe('100 College Blvd East, Niceville, FL, 32578, United States')
        ->town->slug->toBe('niceville')->url->toBe('https://mattiekellyartscenter.org/event/mystic-pizza-the-musical/')
        ->image_url->toBe('https://mattiekellyartscenter.org/wp-content/uploads/2026/09/Mystic-Pizza_social.jpg')
        ->and($pizza->description)->toContain('Julia Roberts, MYSTIC PIZZA')
        ->and(Event::where('title', 'like', 'The Magic School Bus%')->whereNull('duplicate_of_id')->count())->toBe(2);
});

it('reads CivicPlus times as Central although they are labeled New York', function (): void {
    $this->travelTo(CarbonImmutable::parse('2030-07-01 12:00', 'UTC'));
    Http::fake(['www.panamacity.gov/*' => Http::response(fixtureBody('feeds/panama-city-rec.ics'))]);
    app(RunImportAction::class)->execute(ImportSource::EventsPanamaCity);
    expect(Event::where('external_id', '7617')->first())
        ->starts_at->toDateTimeString()->toBe('2030-12-02 23:00:00')     // 5:00 PM CST
        ->title->toBe('VOICES - Veteran Outreach')->venue_name->toBe('Glenwood Community Center')
        ->address->toBe('722 East 9th Court Panama City FL 32401')->url->toBe('https://www.panamacity.gov/calendar.aspx?EID=7617')
        ->town->slug->toBe('panama-city')
        ->and(Event::where('external_id', '7613')->value('starts_at')->toDateTimeString())->toBe('2030-08-05 22:00:00');   // 5:00 PM CDT
});

it('reads every start form, the exclusive all-day end, repeats and moved instances', function (): void {
    $ics = implode("\r\n", [
        'BEGIN:VCALENDAR',
        'BEGIN:VTIMEZONE', 'TZID:America/Chicago', 'BEGIN:STANDARD', 'DTSTART:20261101T020000', 'RRULE:FREQ=YEARLY', 'END:STANDARD', 'END:VTIMEZONE',
        'BEGIN:VEVENT', 'UID:fair', 'SUMMARY:County Fair', 'DTSTART;VALUE=DATE:20270422', 'DTEND;VALUE=DATE:20270426', 'END:VEVENT',
        'BEGIN:VEVENT', 'UID:one-day', 'SUMMARY:Cleanup', 'DTSTART;VALUE=DATE:20270501', 'DTEND;VALUE=DATE:20270501', 'END:VEVENT',
        'BEGIN:VEVENT', 'UID:utc', 'SUMMARY:Launch', 'DTSTART:20270110T150000Z', 'DTEND:20270110T160000Z', 'STATUS:CANCELLED', 'END:VEVENT',
        'BEGIN:VEVENT', 'UID:floating', 'SUMMARY:Yoga\, Stretch \; Breathe', 'DTSTART:20270110T080000', 'RRULE:FREQ=WEEKLY', 'END:VEVENT',
        'BEGIN:VEVENT', 'UID:series', 'RECURRENCE-ID:20270117T080000', 'SUMMARY:Yoga moved', 'DTSTART;TZID=America/Denver:20270117T100000',
        'DESCRIPTION:Line one\nLine two – details at https://example.test/yoga?x=1 and more', 'URL:/relative', 'CATEGORIES:Fitness,Outdoors', 'END:VEVENT',
        'BEGIN:VEVENT', 'SUMMARY:No id', 'DTSTART:20270110T080000', 'END:VEVENT',
        'END:VCALENDAR',
    ]);
    $read = IcalReader::parseIcal($ics, FeedConfig::for(ImportSource::EventsMattieKelly));
    $events = collect($read->events)->keyBy('externalId');

    expect($events->keys()->all())->toBe(['fair', 'one-day', 'utc', 'floating', 'series@20270117T100000'])
        ->and($events['fair'])->isAllDay->toBeTrue()
        ->and($events['fair']->startsAt->toDateTimeString())->toBe('2027-04-22 05:00:00')
        ->and($events['fair']->endsAt->toDateTimeString())->toBe('2027-04-25 05:00:00')
        ->and($events['one-day']->endsAt->toDateTimeString())->toBe('2027-05-01 05:00:00')
        ->and($events['utc'])->status->toBe(EventStatus::Canceled)
        ->and($events['utc']->startsAt->toDateTimeString())->toBe('2027-01-10 15:00:00')
        ->and($events['floating'])->title->toBe('Yoga, Stretch ; Breathe')
        ->and($events['floating']->startsAt->toDateTimeString())->toBe('2027-01-10 14:00:00')
        ->and($events['series@20270117T100000'])->url->toBe('https://example.test/yoga?x=1')->categories->toBe(['Fitness', 'Outdoors'])
        ->description->toBe("Line one\nLine two – details at https://example.test/yoga?x=1 and more")
        ->and($events['series@20270117T100000']->startsAt->toDateTimeString())->toBe('2027-01-17 17:00:00')
        ->and($read->warnings)->toBe(['Yoga, Stretch ; Breathe repeats; only its first date is listed.']);
});

it('refuses an answer that is not iCal', function (): void {
    Http::fake(['mattiekellyartscenter.org/*' => Http::response('<html>Down for maintenance</html>')]);
    expect(app(RunImportAction::class)->execute(ImportSource::EventsMattieKelly))->error->toContain('not a valid iCal answer');
});
