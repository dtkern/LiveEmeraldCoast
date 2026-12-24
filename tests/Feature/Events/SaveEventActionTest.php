<?php

declare(strict_types=1);

use App\Actions\Event\SaveEventAction;
use App\Enums\ImportSource;
use App\Events\SiteContentChanged;
use App\Models\Event;
use App\Models\Town;
use Illuminate\Support\Facades\Event as EventBus;
use Illuminate\Validation\ValidationException;

it('refuses links that are not http(s) and a timed end that is not after the start', function (string $field, mixed $value): void {
    $town = Town::factory()->create();
    $data = ['title' => 'Show', 'starts_at' => '2027-01-16 00:00:00', 'town_id' => $town->id, $field => $value];
    expect(fn () => app(SaveEventAction::class)->execute(null, $data))->toThrow(ValidationException::class);
})->with([
    'javascript' => ['url', 'javascript:alert(1)'],
    'data' => ['url', 'data:text/html,hi'],
    'mailto' => ['url', 'mailto:a@b.test'],
    'site path' => ['url', '/events'],
    'same end' => ['ends_at', '2027-01-16 00:00:00'],
]);

it('accepts an http(s) link and announces the change', function (): void {
    EventBus::fake([SiteContentChanged::class]);
    $event = app(SaveEventAction::class)->execute(null, ['title' => 'Show', 'starts_at' => '2027-01-16 00:00:00', 'town_id' => Town::factory()->create()->id, 'url' => 'https://tickets.example.test/show']);
    expect($event->url)->toBe('https://tickets.example.test/show');
    EventBus::assertDispatched(SiteContentChanged::class);
});

it('puts emptied coordinates back on the town and keeps an estimated end estimated', function (): void {
    $town = Town::factory()->create(['latitude' => 30.4, 'longitude' => -86.5]);
    $event = Event::factory()->for($town)->create(['latitude' => 30.1, 'longitude' => -86.1, 'end_is_estimated' => true]);
    $saved = app(SaveEventAction::class)->execute($event, ['latitude' => null, 'longitude' => '', 'ends_at' => null, 'starts_at' => $event->starts_at->toDateTimeString()]);
    expect($saved)->latitude->toBe('30.4000000')->longitude->toBe('-86.5000000')
        ->end_is_estimated->toBeTrue()
        ->and($saved->ends_at->diffInHours($saved->starts_at, true))->toBe(2.0);
});

it('locks a duplicate link the owner sets on a new event', function (): void {
    $canonical = Event::factory()->create();
    $event = app(SaveEventAction::class)->execute(null, ['title' => 'Copy', 'starts_at' => '2027-01-16 00:00:00', 'town_id' => $canonical->town_id, 'duplicate_of_id' => $canonical->id]);
    expect($event)->duplicate_of_id->toBe($canonical->id)->locked_fields->toBe(['duplicate_of_id']);
});

it('refuses to make an event a duplicate of itself', function (): void {
    $event = Event::factory()->create();
    expect(fn () => app(SaveEventAction::class)->execute($event, ['duplicate_of_id' => $event->id]))->toThrow(ValidationException::class);
});

it('clears time TBA when the owner sets the time', function (): void {
    $event = Event::factory()->allDayOn('2027-04-22')->create(['time_tba' => true, 'import_source' => ImportSource::Ticketmaster, 'external_id' => 'tm-1']);

    $saved = app(SaveEventAction::class)->execute($event, ['is_all_day' => false, 'starts_at' => '2027-04-23 00:30:00']);

    expect($saved->time_tba)->toBeFalse()->and($saved->locked_fields)->toContain('time_tba');
});
