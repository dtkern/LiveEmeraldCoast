<?php

declare(strict_types=1);

use App\Actions\NewsletterIssue\BuildIssueAction;
use App\Actions\Setting\SaveSettingsAction;
use App\Contracts\NewsletterLinks;
use App\Data\Conditions\ForecastPeriod;
use App\Data\Conditions\WeatherReading;
use App\Enums\AdSlot;
use App\Enums\ConditionsKind;
use App\Mail\NewsletterIssueMail;
use App\Models\Activity;
use App\Models\Area;
use App\Models\Beach;
use App\Models\ConditionsReading;
use App\Models\HouseAd;
use App\Models\NewsletterIssue;
use App\Models\Place;
use App\Models\Town;
use App\Services\Newsletter\DirectLinks;
use App\Services\Newsletter\IssueComposer;
use App\Services\Newsletter\IssueSubject;
use App\Services\Newsletter\NewsletterWeek;
use App\Services\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * Links as long as tracked ones (a signed click URL is about 250 characters).
 */
final class LongLinks implements NewsletterLinks
{
    public function to(string $url, string $key, ?int $houseAdId = null): string
    {
        return 'https://liveemeraldcoast.com/newsletter/c/'.str_repeat('a', 32).'?k='.urlencode($key).'&to='.urlencode($url).'&signature='.str_repeat('f', 64);
    }

    public function openPixel(): ?string
    {
        return 'https://liveemeraldcoast.com/newsletter/o/'.str_repeat('a', 32).'.gif';
    }

    public function unsubscribe(): string
    {
        return 'https://liveemeraldcoast.com/newsletter/unsubscribe/12345?d='.str_repeat('a', 32).'&signature='.str_repeat('f', 64);
    }

    public function changeAreas(): string
    {
        return 'https://liveemeraldcoast.com/newsletter/areas/12345?signature='.str_repeat('f', 64);
    }
}

function weekendForecast(string $saturdaySky): void
{
    $periods = [];

    foreach (['2027-01-08' => 'Partly Sunny', '2027-01-09' => $saturdaySky, '2027-01-10' => 'Chance Showers'] as $date => $sky) {
        $day = CarbonImmutable::parse($date.' 06:00', 'America/Chicago');
        $periods[] = new ForecastPeriod($day->format('l'), 70, $sky, true, $day->utc(), $day->addHours(12)->utc());
    }

    ConditionsReading::factory()->create([
        'kind' => ConditionsKind::Weather,
        'station' => 'MOB/111,57',
        'payload' => (new WeatherReading(60, 'Clear', 5, 'N', now()->toImmutable(), $periods[0], 'KDTS', $periods))->toArray(),
    ]);
}

function issueMail(array $scene, array $extras, ?NewsletterLinks $links = null, ?NewsletterIssue $issue = null): NewsletterIssueMail
{
    $issue ??= app(BuildIssueAction::class)->execute(NewsletterWeek::upcoming(CarbonImmutable::now()));
    $content = app(IssueComposer::class)->compose($issue->fresh(), $scene['destin'], $extras);

    return new NewsletterIssueMail($issue->fresh(), $scene['destin'], $content, $links ?? new DirectLinks);
}

beforeEach(function (): void {
    Storage::fake('public');
    config(['lec.sources.viator.enabled' => true]);
    $this->scene = newsletterScene();
    app(SaveSettingsAction::class)->execute(['newsletter.postal_address' => 'PO Box 123, Destin, FL 32541']);
});

it('renders every section of a full issue', function (): void {
    $destin = $this->scene['destinTown'];
    foreach (range(1, 30) as $i) {
        issueEvent($destin, '2027-01-08 18:00', '2027-01-08 20:00', ['title' => "Friday event {$i}"]);
    }
    Place::factory()->count(2)->create(['town_id' => $destin->id]);
    Place::factory()->attraction()->create(['town_id' => $destin->id]);
    Activity::factory()->create(['town_id' => $destin->id, 'title' => 'Sunset dolphin cruise', 'duration_minutes' => 120, 'price_from' => 45]);
    HouseAd::factory()->create(['slots' => [AdSlot::NewsletterHome, AdSlot::NewsletterExtra], 'headline' => 'Grouper season']);
    Beach::factory()->linked()->create(['town_id' => $destin->id]);
    weekendForecast('Sunny');
    $issue = app(BuildIssueAction::class)->execute(NewsletterWeek::upcoming(CarbonImmutable::now()));
    $issue->update(['note_html' => '<p>Fireworks are back Saturday at 8.</p>']);
    $issue->areas()->where('area_id', $this->scene['pensacola']->id)->update(['note_html' => '<p>Bayfront Parkway is down to one lane.</p>']);

    $html = issueMail($this->scene, [$this->scene['pensacola']], issue: $issue)->render();

    expect($html)
        ->toContain('Destin edition · Thursday, January 7')
        ->toContain('From the editor')
        ->toContain('Fireworks are back Saturday at 8.')
        ->toContain('Sponsored')
        ->toContain('Grouper season')
        ->toContain('Friday')
        ->toContain('See all 30 events →')
        ->toContain('Places to try')
        ->toContain('Things to do')
        ->toContain('Sunset dolphin cruise')
        ->toContain('2 hours · from $45')
        ->toContain('Beach &amp; weather')
        ->toContain('Check the posted flag at the beach.')
        ->toContain('Your Pensacola extras')
        ->toContain('Bayfront Parkway is down to one lane.')
        ->toContain('You get the Destin edition plus Pensacola.')
        ->toContain('Change your areas')
        ->toContain('Unsubscribe')
        ->toContain('PO Box 123, Destin, FL 32541')
        ->toContain('lang="en"');
});

it('leaves out empty sections', function (): void {
    $html = issueMail($this->scene, [])->render();

    expect($html)->not->toContain('From the editor')
        ->not->toContain('Sponsored')
        ->not->toContain('Places to try')
        ->not->toContain('Things to do')
        ->not->toContain('Beach &amp; weather')
        ->not->toContain('extras')
        ->not->toContain('See all')
        ->toContain('You get the Destin edition.')
        ->toContain('Unsubscribe');
});

it('signs off with the site name alone when no postal address is set', function (): void {
    app(SaveSettingsAction::class)->execute(['newsletter.postal_address' => null]);

    $html = issueMail($this->scene, [])->render();

    expect($html)->not->toMatch('/LiveEmeraldCoast · \\s*<\\/td>/')
        ->toMatch('/LiveEmeraldCoast\\s*<\\/td>/');

    $mail = issueMail($this->scene, []);
    [, $text] = (fn (): array => $this->renderForAssertions())->call($mail);

    expect($text)->not->toMatch('/^LiveEmeraldCoast ·\\s*$/m')
        ->toMatch('/^LiveEmeraldCoast$/m');
});

it('labels ads and marks their links nofollow sponsored', function (): void {
    HouseAd::factory()->create(['slots' => [AdSlot::NewsletterHome], 'url' => 'https://captains.example.test/menu']);

    $html = issueMail($this->scene, [])->render();

    expect($html)->toContain('Sponsored')
        ->and(preg_match('#<a [^>]*href="https://captains\.example\.test/menu"[^>]*rel="nofollow sponsored noopener"#', $html))->toBe(1);
});

it('stays under 90 KB at its largest', function (): void {
    $extras = [];
    $ad = HouseAd::factory()->create(['slots' => [AdSlot::NewsletterHome, AdSlot::NewsletterExtra], 'headline' => str_repeat('H', 60), 'body' => str_repeat('b', 140)]);
    foreach (range(1, 5) as $i) {
        $town = Town::factory()->create();
        $area = Area::factory()->create(['name' => "Extra area {$i}", 'position' => 10 + $i]);
        $area->towns()->attach($town);
        $extras[] = $area;
    }
    foreach (range(1, 30) as $i) {
        issueEvent($this->scene['destinTown'], '2027-01-09 10:00', '2027-01-09 12:00', ['title' => str_repeat('Long event title ', 9)."{$i}", 'image_url' => 'https://images.example.test/'.str_repeat('p', 80).'.jpg']);
    }
    Place::factory()->count(2)->create(['town_id' => $this->scene['destinTown']->id, 'name' => str_repeat('Place name ', 8)]);
    Place::factory()->attraction()->create(['town_id' => $this->scene['destinTown']->id]);
    Activity::factory()->create(['town_id' => $this->scene['destinTown']->id, 'image_url' => 'https://images.example.test/activity.jpg']);
    Beach::factory()->linked()->create(['town_id' => $this->scene['destinTown']->id]);
    weekendForecast('Sunny');
    $note = '<p>'.str_repeat('A long note from the editor about the weekend. ', 41).'</p>';
    $issue = app(BuildIssueAction::class)->execute(NewsletterWeek::upcoming(CarbonImmutable::now()));
    $issue->update(['note_html' => $note]);
    $issue->areas()->update(['note_html' => $note]);

    $html = issueMail($this->scene, $extras, new LongLinks, $issue)->render();

    expect($ad->id)->toBeInt()
        ->and(substr_count($html, 'Your Extra area'))->toBe(5)
        ->and(strlen($html))->toBeLessThan(92160);
});

it('never links a WebP picture', function (): void {
    $town = $this->scene['destinTown'];
    $town->update(['main_media_id' => storedWebpMedia()->id]);
    issueEvent($town, '2027-01-08 10:00', '2027-01-08 11:00', ['image_media_id' => storedWebpMedia()->id]);
    Place::factory()->create(['town_id' => $town->id, 'main_media_id' => storedWebpMedia()->id]);
    HouseAd::factory()->create(['slots' => [AdSlot::NewsletterHome], 'media_id' => storedWebpMedia()->id]);

    $html = issueMail($this->scene, [])->render();

    expect($html)->toContain('.jpg')->not->toContain('.webp');
});

it('writes a plain-text part', function (): void {
    issueEvent($this->scene['destinTown'], '2027-01-09 10:00', '2027-01-09 12:00', ['title' => 'Harbor market']);

    issueMail($this->scene, [])
        ->assertSeeInText('Destin edition')
        ->assertSeeInText('Saturday')
        ->assertSeeInText('Harbor market')
        ->assertSeeInText('PO Box 123, Destin, FL 32541')
        ->assertSeeInText('Unsubscribe');
});

it('writes the plain-text part without HTML escapes, so its links and names read right', function (): void {
    issueEvent($this->scene['destinTown'], '2027-01-09 10:00', '2027-01-09 12:00', ['title' => "Women's & kids' market"]);
    app(SaveSettingsAction::class)->execute(['newsletter.postal_address' => "O'Brien Plaza, Destin, FL 32541"]);
    $mail = issueMail($this->scene, [], new LongLinks);

    [, $text] = (fn (): array => $this->renderForAssertions())->call($mail);

    expect($text)
        ->toContain("Women's & kids' market")
        ->toContain('&to=')
        ->toContain('?d='.str_repeat('a', 32).'&signature=')
        ->toContain("O'Brien Plaza")
        ->not->toContain('&amp;')
        ->not->toContain('&#039;');
});

it('sends the links in a note through the click counter, making a relative one absolute', function (): void {
    $issue = app(BuildIssueAction::class)->execute(NewsletterWeek::upcoming(CarbonImmutable::now()));
    $issue->update(['note_html' => '<p>See <a href="https://example.com/fireworks?a=1&amp;b=2">the show</a>, <a href="/events/harbor-market">the market</a> and <a href="mailto:hi@example.com">write us</a>.</p>']);
    $links = new LongLinks;

    $html = issueMail($this->scene, [], $links, $issue)->render();

    expect($html)
        ->toContain('href="'.e($links->to('https://example.com/fireworks?a=1&b=2', 'note')).'"')
        ->toContain('href="'.e($links->to(rtrim((string) config('app.url'), '/').'/events/harbor-market', 'note')).'"')
        ->toContain('href="mailto:hi@example.com"')
        ->not->toContain('href="/events/harbor-market"');
});

it('carries the one-click unsubscribe headers', function (): void {
    $mail = issueMail($this->scene, [], new LongLinks);
    $headers = $mail->headers()->text;

    expect($headers['List-Unsubscribe'])->toBe('<'.(new LongLinks)->unsubscribe().'>')
        ->and($headers['List-Unsubscribe-Post'])->toBe('List-Unsubscribe=One-Click');
});

it('builds the subject', function (string $saturday, ?string $override, int $events, string $subject): void {
    Beach::factory()->linked()->create(['town_id' => $this->scene['destinTown']->id]);
    weekendForecast($saturday);
    foreach (range(1, $events) as $i) {
        issueEvent($this->scene['destinTown'], '2027-01-09 10:00', '2027-01-09 12:00');
    }
    $issue = app(BuildIssueAction::class)->execute(NewsletterWeek::upcoming(CarbonImmutable::now()));
    $issue->update(['subject_override' => $override]);
    $content = app(IssueComposer::class)->compose($issue->fresh(), $this->scene['destin'], []);

    expect(app(IssueSubject::class)->for($issue->fresh(), $this->scene['destin'], $content))->toBe($subject);
})->with([
    'sunny' => ['Mostly Sunny', null, 14, 'This weekend in Destin: 14 events, sunny Saturday'],
    'storms' => ['Showers And Thunderstorms', null, 3, 'This weekend in Destin: 3 events, storms Saturday'],
    'plain' => ['Partly Cloudy', null, 1, 'This weekend in Destin: 1 event'],
    'override' => ['Sunny', 'Storm prep in {area}', 2, 'Storm prep in Destin'],
]);

it('builds the subject of a week without events', function (): void {
    $issue = app(BuildIssueAction::class)->execute(NewsletterWeek::upcoming(CarbonImmutable::now()));
    $content = app(IssueComposer::class)->compose($issue, $this->scene['destin'], []);

    expect(app(IssueSubject::class)->for($issue, $this->scene['destin'], $content))->toBe('This weekend in Destin: places to try and the beach outlook');
});

it('sends from the newsletter address under the site name', function (): void {
    config(['lec.newsletter.from_address' => 'news@news.liveemeraldcoast.com']);

    $envelope = issueMail($this->scene, [])->envelope();

    expect($envelope->from->address)->toBe('news@news.liveemeraldcoast.com')
        ->and($envelope->from->name)->toBe(app(Settings::class)->get('site.name'));
});
