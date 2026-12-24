<?php

declare(strict_types=1);

use App\Actions\NewsletterIssue\BuildIssueAction;
use App\Data\Newsletter\EventRow;
use App\Data\Newsletter\IssueContent;
use App\Enums\AdSlot;
use App\Enums\EventStatus;
use App\Models\HouseAd;
use App\Models\Place;
use App\Services\Newsletter\IssueComposer;
use App\Services\Newsletter\NewsletterWeek;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('public');
    $this->scene = newsletterScene();
    $this->week = NewsletterWeek::upcoming(CarbonImmutable::now());
});

function composeFor(array $scene, array $extras = ['pensacola']): IssueContent
{
    $issue = app(BuildIssueAction::class)->execute(NewsletterWeek::upcoming(CarbonImmutable::now()));

    return app(IssueComposer::class)->compose($issue, $scene['destin'], array_map(fn (string $key) => $scene[$key], $extras));
}

/**
 * @return list<string>
 */
function rowTitles(IssueContent $content): array
{
    return array_map(fn (EventRow $row): string => $row->title, $content->rows());
}

it('merges home and extra events and shows a shared event once', function (): void {
    $this->scene['pensacola']->towns()->attach($this->scene['destinTown']);   // Destin is in both areas
    issueEvent($this->scene['destinTown'], '2027-01-09 10:00', '2027-01-09 12:00', ['title' => 'Harbor market']);
    issueEvent($this->scene['pensacolaTown'], '2027-01-08 19:00', '2027-01-08 21:00', ['title' => 'Palafox music']);

    $content = composeFor($this->scene);

    expect(rowTitles($content))->toBe(['Palafox music', 'Harbor market'])
        ->and($content->totalEvents)->toBe(2)
        ->and(array_keys($content->events))->toBe(['friday', 'saturday'])
        ->and($content->rows()[0])->townName->toBe('Pensacola')->timeLabel->toBe('7:00 pm');
});

it('drops an event hidden or cancelled after the build, and adds nothing new', function (): void {
    $hidden = issueEvent($this->scene['destinTown'], '2027-01-09 10:00', '2027-01-09 12:00', ['title' => 'Hidden later']);
    $cancelled = issueEvent($this->scene['destinTown'], '2027-01-09 13:00', '2027-01-09 14:00', ['title' => 'Cancelled later']);
    issueEvent($this->scene['destinTown'], '2027-01-09 15:00', '2027-01-09 16:00', ['title' => 'Still on']);
    $issue = app(BuildIssueAction::class)->execute($this->week);

    $hidden->update(['is_visible' => false]);
    $cancelled->update(['status' => EventStatus::Canceled]);
    issueEvent($this->scene['destinTown'], '2027-01-09 17:00', '2027-01-09 18:00', ['title' => 'Added after the build']);

    $content = app(IssueComposer::class)->compose($issue, $this->scene['destin'], []);

    expect(rowTitles($content))->toBe(['Still on'])->and($content->totalEvents)->toBe(1);
});

it('groups a Friday-to-Sunday festival once, as All weekend', function (): void {
    issueEvent($this->scene['destinTown'], '2027-01-08 10:00', '2027-01-10 18:00', ['title' => 'Seafood festival']);
    issueEvent($this->scene['destinTown'], '2026-12-01 10:00', '2027-02-01 17:00', ['title' => 'Winter exhibit']);
    issueEvent($this->scene['destinTown'], '2027-01-07 23:00', '2027-01-08 01:00', ['title' => 'Late show']);
    issueEvent($this->scene['destinTown'], '2027-01-09 00:00', '2027-01-10 00:00', ['title' => 'Kite day', 'is_all_day' => true]);
    issueEvent($this->scene['destinTown'], '2027-01-13 18:00', '2027-01-13 20:00', ['title' => 'Trivia']);

    $content = composeFor($this->scene, []);
    $labels = collect($content->rows())->mapWithKeys(fn (EventRow $row): array => [$row->title => [$row->day, $row->timeLabel]])->all();

    expect($labels)->toBe([
        'Winter exhibit' => ['friday', 'All weekend'],
        'Late show' => ['friday', 'Ongoing'],
        'Seafood festival' => ['friday', 'All weekend'],
        'Kite day' => ['saturday', 'All day'],
        'Trivia' => ['next_week', 'Wed 6:00 pm'],
    ]);
});

it('gives thumbnails to the first 10 events and lists 15 more', function (): void {
    foreach (range(1, 30) as $i) {
        issueEvent($this->scene['destinTown'], sprintf('2027-01-09 %02d:%02d', intdiv($i, 4) + 6, ($i % 4) * 15), '2027-01-09 23:00', ['title' => "Event {$i}"]);
    }

    $content = composeFor($this->scene, []);
    $rows = $content->rows();

    expect($rows)->toHaveCount(25)
        ->and(array_filter($rows, fn (EventRow $row): bool => $row->withThumb))->toHaveCount(10)
        ->and($rows[9]->withThumb)->toBeTrue()
        ->and($rows[10]->withThumb)->toBeFalse()
        ->and($content->totalEvents)->toBe(30)
        ->and($content->eventsUrl)->toBe(route('events.index', ['area' => 'destin']));
});

it('uses the event\'s picture, then its town\'s, then a date tile', function (): void {
    $town = $this->scene['destinTown'];
    $town->update(['main_media_id' => storedWebpMedia()->id]);
    issueEvent($town, '2027-01-08 10:00', '2027-01-08 11:00', ['title' => 'Own picture', 'image_media_id' => storedWebpMedia()->id]);
    issueEvent($town, '2027-01-08 12:00', '2027-01-08 13:00', ['title' => 'Feed picture', 'image_url' => 'https://images.example.test/a.jpg']);
    issueEvent($town, '2027-01-08 14:00', '2027-01-08 15:00', ['title' => 'Town picture']);
    issueEvent($this->scene['pensacolaTown'], '2027-01-08 16:00', '2027-01-08 17:00', ['title' => 'No picture']);

    $rows = composeFor($this->scene)->rows();

    expect($rows[0]->imageUrl)->toEndWith('-128.jpg')
        ->and($rows[1]->imageUrl)->toBe('https://images.example.test/a.jpg')
        ->and($rows[2]->imageUrl)->toEndWith('-128.jpg')
        ->and($rows[3])->imageUrl->toBeNull()->tileWeekday->toBe('Fri')->tileDay->toBe('8');
});

it('shows a place without its own photo as a text card', function (): void {
    $withPhoto = Place::factory()->create(['town_id' => $this->scene['destinTown']->id, 'name' => 'Harbor Grill', 'main_media_id' => storedWebpMedia()->id]);
    Place::factory()->create(['town_id' => $this->scene['destinTown']->id, 'name' => 'Donut Hole']);

    $places = composeFor($this->scene, [])->places;

    expect($places)->toHaveCount(2)
        ->and($places[0])->name->toBe('Harbor Grill')->kindLabel->toBe('Restaurant')->townName->toBe('Destin')
        ->and($places[0]->imageUrl)->toEndWith('-360.jpg')
        ->and($places[0]->url)->toBe(route('places.show', $withPhoto->slug))
        ->and($places[1]->imageUrl)->toBeNull();
});

it('leaves out an extra area with neither note nor ad, and keeps one with an ad', function (): void {
    expect(composeFor($this->scene)->extraBlocks)->toBe([]);

    HouseAd::factory()->create(['slots' => [AdSlot::NewsletterExtra], 'area_ids' => [$this->scene['pensacola']->id], 'headline' => 'Kayak the bayou']);
    $blocks = composeFor($this->scene)->extraBlocks;

    expect($blocks)->toHaveCount(1)
        ->and($blocks[0])->areaName->toBe('Pensacola')->noteHtml->toBeNull()
        ->and($blocks[0]->ad->headline)->toBe('Kayak the bayou');
});

it('drops an own ad switched off after the build', function (): void {
    $ad = HouseAd::factory()->create(['slots' => [AdSlot::NewsletterHome]]);
    $issue = app(BuildIssueAction::class)->execute($this->week);
    $ad->update(['is_active' => false]);

    expect(app(IssueComposer::class)->compose($issue, $this->scene['destin'], [])->homeAd)->toBeNull();
});
