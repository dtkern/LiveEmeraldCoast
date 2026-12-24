<?php

declare(strict_types=1);

use App\Actions\NewsletterIssue\BuildIssueAction;
use App\Actions\NewsletterIssue\OpenIssueAction;
use App\Enums\AdSlot;
use App\Enums\EventStatus;
use App\Enums\IssueStatus;
use App\Models\Activity;
use App\Models\Area;
use App\Models\Event;
use App\Models\HouseAd;
use App\Models\Media;
use App\Models\NewsletterIssue;
use App\Models\NewsletterIssueArea;
use App\Models\Place;
use App\Models\Town;
use App\Services\Newsletter\NewsletterWeek;
use Carbon\CarbonImmutable;

/**
 * An event in Central wall time.
 */
function newsletterEvent(Town $town, string $start, string $end, array $attributes = []): Event
{
    return Event::factory()->create([
        'town_id' => $town->id,
        'starts_at' => CarbonImmutable::parse($start, 'America/Chicago')->utc(),
        'ends_at' => CarbonImmutable::parse($end, 'America/Chicago')->utc(),
        ...$attributes,
    ]);
}

function areaRow(NewsletterIssue $issue, Area $area): NewsletterIssueArea
{
    return $issue->areas()->where('area_id', $area->id)->firstOrFail();
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-06 12:00', 'America/Chicago'));
    config(['lec.sources.viator.enabled' => true]);
    $this->town = Town::factory()->create();
    $this->area = Area::factory()->create(['position' => 1]);
    $this->area->towns()->attach($this->town);
    $this->other = Area::factory()->create(['position' => 2]);
    $this->other->towns()->attach(Town::factory()->create());
    $this->week = NewsletterWeek::upcoming(CarbonImmutable::now());
});

it('opens one issue per week with a row per area, and running it twice changes nothing', function (): void {
    $first = app(OpenIssueAction::class)->execute($this->week);
    $second = app(OpenIssueAction::class)->execute($this->week);

    expect($second->is($first))->toBeTrue()
        ->and(NewsletterIssue::count())->toBe(1)
        ->and($first->status)->toBe(IssueStatus::Draft)
        ->and($first->sends_on->toDateString())->toBe('2027-01-07')
        ->and(NewsletterIssueArea::count())->toBe(2);
});

it('picks the window\'s events of the area\'s towns by start', function (): void {
    $late = newsletterEvent($this->town, '2027-01-07 23:00', '2027-01-08 01:00');      // runs into Friday
    $exhibit = newsletterEvent($this->town, '2026-12-01 10:00', '2027-02-01 17:00');   // a month-long exhibit
    $saturday = newsletterEvent($this->town, '2027-01-09 08:00', '2027-01-09 12:00');
    $nextWeek = newsletterEvent($this->town, '2027-01-13 18:00', '2027-01-13 20:00');
    newsletterEvent($this->town, '2027-01-07 14:00', '2027-01-07 16:00');               // Thursday afternoon
    newsletterEvent($this->town, '2027-01-15 09:00', '2027-01-15 10:00');               // the Friday after next
    newsletterEvent($this->town, '2027-01-09 09:00', '2027-01-09 10:00', ['status' => EventStatus::Canceled]);
    newsletterEvent(Town::factory()->create(), '2027-01-09 09:00', '2027-01-09 10:00'); // another town

    $issue = app(BuildIssueAction::class)->execute($this->week);

    expect(areaRow($issue, $this->area)->event_ids)->toBe([$exhibit->id, $late->id, $saturday->id, $nextWeek->id]);
});

it('picks two Eat places and one Things to do place, photos first', function (): void {
    $plainEat = Place::factory()->count(2)->create(['town_id' => $this->town->id]);
    $photoEat = Place::factory()->create(['town_id' => $this->town->id, 'main_media_id' => Media::factory()->create()->id]);
    $attraction = Place::factory()->attraction()->create(['town_id' => $this->town->id]);
    Place::factory()->stay()->create(['town_id' => $this->town->id]);

    $issue = app(BuildIssueAction::class)->execute($this->week);

    expect(areaRow($issue, $this->area)->place_ids)->toBe([$photoEat->id, $plainEat[0]->id, $attraction->id]);
});

it('still picks places when none has a photo', function (): void {
    Place::factory()->count(3)->create(['town_id' => $this->town->id]);
    Place::factory()->attraction()->create(['town_id' => $this->town->id]);

    expect(areaRow(app(BuildIssueAction::class)->execute($this->week), $this->area)->place_ids)->toHaveCount(3);
});

it('does not repeat a place shown in the area\'s last 8 sent issues, but a pin may', function (): void {
    $shown = Place::factory()->create(['town_id' => $this->town->id]);
    $fresh = Place::factory()->count(2)->create(['town_id' => $this->town->id]);
    $past = NewsletterIssue::factory()->create(['sends_on' => '2026-12-31', 'status' => IssueStatus::Sent]);
    NewsletterIssueArea::factory()->create(['newsletter_issue_id' => $past->id, 'area_id' => $this->area->id, 'place_ids' => [$shown->id]]);

    $issue = app(BuildIssueAction::class)->execute($this->week);
    expect(areaRow($issue, $this->area)->place_ids)->toBe([$fresh[0]->id, $fresh[1]->id]);

    areaRow($issue, $this->area)->update(['pinned_place_id' => $shown->id]);
    $issue = app(BuildIssueAction::class)->execute($this->week);
    expect(areaRow($issue, $this->area)->place_ids)->toBe([$shown->id, $fresh[0]->id, $fresh[1]->id]);
});

it('lets a pin from Things to do leave two Eat spots', function (): void {
    $eat = Place::factory()->count(3)->create(['town_id' => $this->town->id]);
    $attractions = Place::factory()->attraction()->count(2)->create(['town_id' => $this->town->id]);
    $issue = app(OpenIssueAction::class)->execute($this->week);
    areaRow($issue, $this->area)->update(['pinned_place_id' => $attractions[1]->id]);

    expect(areaRow(app(BuildIssueAction::class)->execute($this->week), $this->area)->place_ids)->toBe([$attractions[1]->id, $eat[0]->id, $eat[1]->id]);
});

it('picks the best-rated activity not shown in the last 8 issues', function (): void {
    $best = Activity::factory()->create(['town_id' => $this->town->id, 'rating' => 4.9]);
    $next = Activity::factory()->create(['town_id' => $this->town->id, 'rating' => 4.5]);
    $past = NewsletterIssue::factory()->create(['sends_on' => '2026-12-31', 'status' => IssueStatus::Sent]);
    NewsletterIssueArea::factory()->create(['newsletter_issue_id' => $past->id, 'area_id' => $this->area->id, 'activity_id' => $best->id]);

    expect(areaRow(app(BuildIssueAction::class)->execute($this->week), $this->area)->activity_id)->toBe($next->id);
});

it('picks the home-area and extra-area own ads for the area and the Thursday', function (): void {
    $home = HouseAd::factory()->create(['slots' => [AdSlot::NewsletterHome], 'area_ids' => [$this->area->id]]);
    $extra = HouseAd::factory()->create(['slots' => [AdSlot::NewsletterExtra]]);
    HouseAd::factory()->create(['slots' => [AdSlot::NewsletterHome], 'area_ids' => [$this->other->id]]);
    HouseAd::factory()->create(['slots' => [AdSlot::NewsletterHome], 'area_ids' => [$this->area->id], 'starts_on' => '2027-01-08']);

    $row = areaRow(app(BuildIssueAction::class)->execute($this->week), $this->area);

    expect($row->home_ad_id)->toBe($home->id)->and($row->extra_ad_id)->toBe($extra->id);
});

it('keeps a paused issue paused when rebuilt, and refuses a sent one', function (): void {
    $issue = app(BuildIssueAction::class)->execute($this->week);
    expect($issue->status)->toBe(IssueStatus::Built)->and($issue->built_at)->not->toBeNull();

    $issue->update(['status' => IssueStatus::Paused]);
    expect(app(BuildIssueAction::class)->execute($this->week)->status)->toBe(IssueStatus::Paused);

    $issue->update(['status' => IssueStatus::Sent]);
    app(BuildIssueAction::class)->execute($this->week);
})->throws(DomainException::class);

it('builds from the command, idempotently', function (): void {
    newsletterEvent($this->town, '2027-01-09 08:00', '2027-01-09 12:00');

    $this->artisan('lec:newsletter:build')->expectsOutput('Built the issue for Thursday, January 7: 2 areas.')->assertSuccessful();
    $first = NewsletterIssueArea::orderBy('id')->get(['event_ids', 'place_ids'])->toArray();
    $this->artisan('lec:newsletter:build')->assertSuccessful();

    expect(NewsletterIssue::count())->toBe(1)
        ->and(NewsletterIssueArea::orderBy('id')->get(['event_ids', 'place_ids'])->toArray())->toBe($first);
});

it('builds a chosen week from the command', function (): void {
    $this->artisan('lec:newsletter:build', ['--week' => '2027-01-14'])->assertSuccessful();

    expect(NewsletterIssue::first()->sends_on->toDateString())->toBe('2027-01-14');
});

it('refuses a week that is not a Thursday', function (): void {
    $this->artisan('lec:newsletter:build', ['--week' => '2027-01-15'])->assertFailed();
});
