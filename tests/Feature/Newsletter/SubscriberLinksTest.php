<?php

declare(strict_types=1);

use App\Enums\SubscriberStatus;
use App\Models\Area;
use App\Models\NewsletterDelivery;
use App\Models\Subscriber;
use App\Services\Newsletter\TrackedLinks;
use Database\Seeders\AreaSeeder;
use Illuminate\Support\Facades\URL;

beforeEach(function (): void {
    $this->seed(AreaSeeder::class);
    $this->areas = Area::query()->orderBy('position')->get();
});

/**
 * The path and query of an absolute link, for the test client.
 */
function linkPath(string $url): string
{
    $parts = parse_url($url);

    return ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
}

it('answers 403 for a bad signature whether or not the subscriber exists', function (): void {
    $known = Subscriber::factory()->confirmed()->create();

    foreach ([$known->id, 999999] as $id) {
        foreach (['newsletter.confirm', 'newsletter.unsubscribe', 'newsletter.areas'] as $route) {
            $this->get(URL::signedRoute($route, ['subscriber' => $id]).'x')->assertForbidden();
        }

        foreach (['newsletter.confirm.store', 'newsletter.unsubscribe.store', 'newsletter.areas.store'] as $route) {
            $this->post(URL::signedRoute($route, ['subscriber' => $id]).'x')->assertForbidden();
        }
    }
});

it('unsubscribes with a one-click POST without a CSRF token and records the issue', function (): void {
    $delivery = NewsletterDelivery::factory()->create();
    $url = (new TrackedLinks($delivery))->unsubscribe();

    // Outside the test environment, so the forgery check really runs.
    app()->instance('env', 'local');
    $this->post('/town', ['town' => 'destin'])->assertStatus(419);

    $this->call('POST', linkPath($url), ['List-Unsubscribe' => 'One-Click'])
        ->assertOk()
        ->assertSee("You're unsubscribed.");

    expect($delivery->subscriber->fresh()->status)->toBe(SubscriberStatus::Unsubscribed)
        ->and($delivery->fresh()->unsubscribed_at)->not->toBeNull();
});

it('ignores a delivery token that belongs to someone else', function (): void {
    $delivery = NewsletterDelivery::factory()->create();
    $other = Subscriber::factory()->confirmed()->create();

    $this->post(URL::signedRoute('newsletter.unsubscribe.store', ['subscriber' => $other->id, 'd' => $delivery->token]))->assertOk();

    expect($other->fresh()->status)->toBe(SubscriberStatus::Unsubscribed)
        ->and($delivery->fresh()->unsubscribed_at)->toBeNull();
});

it('changes a subscriber\'s areas from the signed page', function (): void {
    [$first, $second, $third] = [$this->areas[0], $this->areas[1], $this->areas[2]];
    $subscriber = Subscriber::factory()->confirmed()->create(['email' => 'reader@example.com', 'home_area_id' => $first->id]);
    $delivery = NewsletterDelivery::factory()->create(['subscriber_id' => $subscriber->id]);
    $page = (new TrackedLinks($delivery))->changeAreas();

    expect($page)->toStartWith(rtrim((string) config('app.url'), '/').'/newsletter/areas/'.$subscriber->id);

    $this->get(linkPath($page))
        ->assertOk()
        ->assertSee('reader@example.com')
        ->assertSee('Your area')
        ->assertSee('Also send me')
        ->assertSee('Save my areas');

    $this->post(URL::signedRoute('newsletter.areas.store', ['subscriber' => $subscriber->id], absolute: false), [
        'home_area_id' => $second->id,
        'extra_area_ids' => [$third->id, $second->id, 999999],
    ])->assertOk()->assertSee('Saved. Your next issue uses these areas.');

    $subscriber->refresh();
    expect($subscriber->home_area_id)->toBe($second->id)
        ->and($subscriber->extraAreas->pluck('id')->all())->toBe([$third->id]);
});

it('refuses an unknown home area on the areas page', function (): void {
    $subscriber = Subscriber::factory()->confirmed()->create(['home_area_id' => $this->areas[0]->id]);
    $page = URL::signedRoute('newsletter.areas', ['subscriber' => $subscriber->id], absolute: false);

    $this->from($page)
        ->post(URL::signedRoute('newsletter.areas.store', ['subscriber' => $subscriber->id], absolute: false), ['home_area_id' => 999999])
        ->assertRedirect($page)
        ->assertSessionHasErrors(['home_area_id' => 'Choose your area.']);

    expect($subscriber->fresh()->home_area_id)->toBe($this->areas[0]->id);
});

it('does not let a pending or unsubscribed address change areas', function (string $state): void {
    $subscriber = Subscriber::factory()->{$state}()->create(['home_area_id' => $this->areas[0]->id]);

    $this->get(URL::signedRoute('newsletter.areas', ['subscriber' => $subscriber->id], absolute: false))
        ->assertOk()
        ->assertSee("This address isn't getting the newsletter.")
        ->assertDontSee('Save my areas');

    $this->post(URL::signedRoute('newsletter.areas.store', ['subscriber' => $subscriber->id], absolute: false), [
        'home_area_id' => $this->areas[1]->id,
    ])->assertOk()->assertDontSee('Saved.');

    expect($subscriber->fresh()->home_area_id)->toBe($this->areas[0]->id);
})->with(['pending', 'unsubscribed']);

it('marks the areas page noindex', function (): void {
    $subscriber = Subscriber::factory()->confirmed()->create();

    $this->get(URL::signedRoute('newsletter.areas', ['subscriber' => $subscriber->id], absolute: false))
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
});

it('lists /newsletter in the sitemap', function (): void {
    $xml = (string) $this->get('/sitemap.xml')->assertOk()->getContent();

    expect($xml)->toContain('<loc>'.rtrim((string) config('app.url'), '/').'/newsletter</loc>');
});
