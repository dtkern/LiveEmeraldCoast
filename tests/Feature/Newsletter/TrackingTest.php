<?php

declare(strict_types=1);

use App\Enums\AdSlot;
use App\Enums\DeliveryStatus;
use App\Models\Area;
use App\Models\HouseAd;
use App\Models\NewsletterClick;
use App\Models\NewsletterDelivery;
use App\Models\NewsletterIssue;
use App\Models\Subscriber;
use App\Repositories\NewsletterDeliveryRepository;
use App\Services\Newsletter\TrackedLinks;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-07 12:00:00', 'UTC'));
    $this->delivery = NewsletterDelivery::factory()->create();
});

/**
 * The path and query of an absolute link, for the test client.
 */
function relativeOf(string $url): string
{
    $parts = parse_url($url);

    return ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
}

it('records the first open only and always answers a GIF', function (): void {
    $pixel = (new TrackedLinks($this->delivery))->openPixel();

    expect($pixel)->toStartWith(rtrim((string) config('app.url'), '/').'/newsletter/o/');

    $first = $this->get(relativeOf((string) $pixel));
    $first->assertOk()->assertHeader('Content-Type', 'image/gif');
    expect($first->headers->get('Cache-Control'))->toContain('no-store')
        ->and(strlen((string) $first->getContent()))->toBeGreaterThan(30);

    expect($this->delivery->fresh()->opened_at?->toDateTimeString())->toBe('2027-01-07 12:00:00');

    $this->travel(2)->hours();
    $this->get(relativeOf((string) $pixel))->assertOk();
    expect($this->delivery->fresh()->opened_at?->toDateTimeString())->toBe('2027-01-07 12:00:00');

    $this->get('/newsletter/o/'.str_repeat('x', 32).'.gif')
        ->assertOk()
        ->assertHeader('Content-Type', 'image/gif');
    expect(NewsletterDelivery::query()->whereNotNull('opened_at')->count())->toBe(1);
});

it('records a click and redirects to the signed target', function (): void {
    $link = (new TrackedLinks($this->delivery))->to('https://liveemeraldcoast.test/events/harbor-market', 'event:12');

    expect($link)->toStartWith(rtrim((string) config('app.url'), '/').'/newsletter/c/'.$this->delivery->token);

    $this->get(relativeOf($link))->assertRedirect('https://liveemeraldcoast.test/events/harbor-market');

    $click = NewsletterClick::query()->sole();
    expect($click->newsletter_delivery_id)->toBe($this->delivery->id)
        ->and($click->link_key)->toBe('event:12')
        ->and($click->url)->toBe('https://liveemeraldcoast.test/events/harbor-market')
        ->and($click->house_ad_id)->toBeNull()
        ->and($click->clicked_at->toDateTimeString())->toBe('2027-01-07 12:00:00');
});

it('counts the same link once a minute for a delivery, however often it is opened', function (): void {
    $links = new TrackedLinks($this->delivery);
    $market = relativeOf($links->to('https://liveemeraldcoast.test/events/harbor-market', 'event:12'));
    $eat = relativeOf($links->to('https://liveemeraldcoast.test/eat', 'see-all'));

    foreach (range(1, 5) as $ignored) {
        $this->get($market)->assertRedirect('https://liveemeraldcoast.test/events/harbor-market');
    }
    $this->get($eat)->assertRedirect('https://liveemeraldcoast.test/eat');
    expect(NewsletterClick::query()->count())->toBe(2);

    $this->travel(61)->seconds();
    $this->get($market)->assertRedirect('https://liveemeraldcoast.test/events/harbor-market');
    expect(NewsletterClick::query()->where('link_key', 'event:12')->count())->toBe(2);
});

it('refuses a click whose target was changed', function (): void {
    $link = relativeOf((new TrackedLinks($this->delivery))->to('https://liveemeraldcoast.test/eat', 'see-all'));
    $tampered = str_replace(urlencode('https://liveemeraldcoast.test/eat'), urlencode('https://evil.test'), $link);

    expect($tampered)->not->toBe($link);
    $this->get($tampered)->assertForbidden();
    expect(NewsletterClick::query()->count())->toBe(0);
});

it('refuses a signed target that is not a web address', function (): void {
    $link = relativeOf((new TrackedLinks($this->delivery))->to('javascript:alert(1)', 'note'));

    $this->get($link)->assertNotFound();
    expect(NewsletterClick::query()->count())->toBe(0);
});

it('still redirects an old link after the subscriber was deleted', function (): void {
    $link = relativeOf((new TrackedLinks($this->delivery))->to('https://liveemeraldcoast.test/beaches', 'outlook'));

    Subscriber::query()->whereKey($this->delivery->subscriber_id)->delete();

    expect(NewsletterDelivery::query()->count())->toBe(0);
    $this->get($link)->assertRedirect('https://liveemeraldcoast.test/beaches');
    expect(NewsletterClick::query()->count())->toBe(0);
});

it('records which own ad a click came from', function (): void {
    $ad = HouseAd::factory()->create(['slots' => [AdSlot::NewsletterHome]]);
    $link = relativeOf((new TrackedLinks($this->delivery))->to('https://example.com/offer', 'ad:'.$ad->id, $ad->id));

    $this->get($link)->assertRedirect('https://example.com/offer');

    expect(NewsletterClick::query()->sole()->house_ad_id)->toBe($ad->id);

    $ad->delete();
    $this->travel(61)->seconds();
    $this->get($link)->assertRedirect('https://example.com/offer');
    expect(NewsletterClick::query()->whereNull('house_ad_id')->count())->toBe(2);
});

it('points the subscriber links at the site', function (): void {
    $links = new TrackedLinks($this->delivery);

    expect($links->unsubscribe())->toContain('/newsletter/unsubscribe/'.$this->delivery->subscriber_id)
        ->toContain('d='.$this->delivery->token)
        ->toContain('signature=')
        ->and($links->changeAreas())->toStartWith(rtrim((string) config('app.url'), '/').'/newsletter/areas/'.$this->delivery->subscriber_id.'?signature=');
});

it('counts an issue\'s numbers', function (): void {
    $issue = $this->delivery->issue;
    $opened = $this->delivery;
    $clicked = NewsletterDelivery::factory()->for($issue, 'issue')->create();
    $bounced = NewsletterDelivery::factory()->for($issue, 'issue')->bounced()->create();
    NewsletterDelivery::factory()->for(NewsletterIssue::factory()->state(['sends_on' => '2027-01-14']), 'issue')->create(['opened_at' => now()]);

    $this->get(relativeOf((string) (new TrackedLinks($opened))->openPixel()));
    $this->get(relativeOf((string) (new TrackedLinks($opened))->openPixel()));
    $this->get(relativeOf((new TrackedLinks($clicked))->to('https://liveemeraldcoast.test/eat', 'see-all')));
    $this->travel(61)->seconds();
    $this->get(relativeOf((new TrackedLinks($clicked))->to('https://liveemeraldcoast.test/eat', 'see-all')));
    $this->get(relativeOf((new TrackedLinks($clicked))->to('https://liveemeraldcoast.test/events/a', 'event:1')));
    $clicked->update(['unsubscribed_at' => now()]);

    $stats = app(NewsletterDeliveryRepository::class)->stats($issue->fresh());

    expect($stats->sent)->toBe(3)
        ->and($stats->delivered)->toBe(0)
        ->and($stats->opened)->toBe(1)
        ->and($stats->clicked)->toBe(1)
        ->and($stats->unsubscribed)->toBe(1)
        ->and($stats->bounced)->toBe(1)
        ->and($stats->complained)->toBe(0)
        ->and($stats->topLinks)->toBe([
            ['key' => 'see-all', 'url' => 'https://liveemeraldcoast.test/eat', 'clicks' => 2],
            ['key' => 'event:1', 'url' => 'https://liveemeraldcoast.test/events/a', 'clicks' => 1],
        ])
        ->and($bounced->status)->toBe(DeliveryStatus::Bounced);
});

it('finds a delivery by token and by issue and subscriber', function (): void {
    $repository = app(NewsletterDeliveryRepository::class);

    expect($repository->findByToken($this->delivery->token)?->id)->toBe($this->delivery->id)
        ->and($repository->findByToken('missing'))->toBeNull()
        ->and($repository->forIssueAndSubscriber($this->delivery->newsletter_issue_id, $this->delivery->subscriber_id)?->id)->toBe($this->delivery->id)
        ->and($repository->forIssueAndSubscriber($this->delivery->newsletter_issue_id, 0))->toBeNull()
        ->and(strlen($this->delivery->token))->toBe(32)
        ->and(DeliveryStatus::SoftBounced->label())->toBe('Soft bounce');
});

it('starts no session for an open or a click', function (): void {
    $links = new TrackedLinks($this->delivery);

    $open = $this->get(relativeOf((string) $links->openPixel()));
    $click = $this->get(relativeOf($links->to('https://liveemeraldcoast.test/eat', 'see-all')));

    expect($open->headers->getCookies())->toBe([])
        ->and($click->headers->getCookies())->toBe([]);
});

it('keeps an area that a delivery was sent for', function (): void {
    $area = Area::factory()->create();
    NewsletterDelivery::factory()->create(['home_area_id' => $area->id]);

    expect(fn () => $area->delete())->toThrow(QueryException::class);
    expect(Area::query()->whereKey($area->id)->exists())->toBeTrue();
});

it('ties a click to its delivery', function (): void {
    $this->get(relativeOf((new TrackedLinks($this->delivery))->to('https://liveemeraldcoast.test/eat', 'see-all')));

    expect(NewsletterClick::query()->sole()->delivery->is($this->delivery))->toBeTrue();
});
