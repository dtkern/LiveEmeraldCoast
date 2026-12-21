<?php

declare(strict_types=1);

use App\Enums\EventStatus;
use App\Enums\ImportSource;
use App\Filament\Admin\Resources\Events\Pages\EditEvent;
use App\Models\Event;
use App\Models\Media;
use App\Models\User;
use App\Services\Seo\SeoMetaBuilder;
use App\Services\Seo\SitemapBuilder;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

it('shows an event with its details and structured data', function (): void {
    $event = Event::factory()->create(['title' => 'MYSTIC PIZZA The Musical', 'starts_at' => '2027-01-11 01:00:00', 'ends_at' => '2027-01-11 03:00:00',
        'venue_name' => 'Mattie Kelly Arts Center', 'url' => 'https://example.test/pizza', 'description' => "Line one <b>bold</b>\n\nSecond paragraph", 'price_text' => '$25']);
    $this->travelTo(CarbonImmutable::parse('2027-01-02 12:00', 'UTC'));
    $html = $this->get("/events/{$event->slug}")->assertOk()
        ->assertSee('Sun, Jan 10 · 7:00 PM – 9:00 PM')->assertSee('Line one &lt;b&gt;bold&lt;/b&gt;', false)
        ->assertSee('<p>Second paragraph</p>', false)->assertSee('$25')->assertSee('Event details')
        ->assertSee('href="'.route('towns.show', $event->town->slug).'"', false)->assertSee('data-map', false)
        ->assertSee('MYSTIC PIZZA The Musical — Sun, Jan 10, 2027 in '.$event->town->name)
        ->assertDontSee('noindex', false)
        ->getContent();
    $blocks = jsonLdBlocks($html);
    $jsonLd = $blocks->firstWhere('@type', 'Event');
    expect($jsonLd['startDate'])->toBe('2027-01-10T19:00:00-06:00')
        ->and($jsonLd['endDate'])->toBe('2027-01-10T21:00:00-06:00')
        ->and($jsonLd['eventStatus'])->toBe('https://schema.org/EventScheduled')
        ->and($jsonLd['eventAttendanceMode'])->toBe('https://schema.org/OfflineEventAttendanceMode')
        ->and($jsonLd['location']['name'])->toBe('Mattie Kelly Arts Center')
        ->and($jsonLd['location']['address']['addressLocality'])->toBe($event->town->name)
        ->and(collect($blocks->firstWhere('@type', 'BreadcrumbList')['itemListElement'])->pluck('name')->all())->toBe(['Home', 'Events', 'MYSTIC PIZZA The Musical']);
});

it('dates an all-day event and leaves out an estimated end', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-04-01 12:00', 'UTC'));
    $fair = Event::factory()->allDayOn('2027-04-22')->create(['title' => 'Fair', 'venue_name' => null]);
    $show = Event::factory()->create(['end_is_estimated' => true, 'status' => EventStatus::Postponed]);
    $fairLd = jsonLdBlocks($this->get("/events/{$fair->slug}")->getContent())->firstWhere('@type', 'Event');
    $showLd = jsonLdBlocks($this->get("/events/{$show->slug}")->assertSee('This event was postponed. Check with the organizer for the new date.')->assertSee('noindex', false)->getContent())->firstWhere('@type', 'Event');
    expect($fairLd)->startDate->toBe('2027-04-22')->endDate->toBe('2027-04-22')
        ->and($fairLd['location']['name'])->toBe($fair->town->name)
        ->and($showLd)->not->toHaveKey('endDate')->eventStatus->toBe('https://schema.org/EventPostponed');
});

it('marks member links as user content and never links a script URL', function (): void {
    $member = Event::factory()->ofMember(User::factory()->create(['name' => 'Sandy Toes']))->create(['url' => 'https://example.test/e']);
    $this->get("/events/{$member->slug}")->assertSee('rel="nofollow ugc noopener"', false)->assertSee('Shared by Sandy Toes');
    $bad = Event::factory()->create(['url' => 'javascript:alert(1)']);   // stored by a factory, bypassing validation
    $this->get("/events/{$bad->slug}")->assertDontSee('javascript:', false)->assertDontSee('Event details');
});

it('credits the source of an imported event and links its picture without a referrer', function (): void {
    $imported = Event::factory()->imported(ImportSource::Ticketmaster)->create(['url' => 'https://tickets.example.test/1', 'image_url' => 'https://img.example.test/1.jpg']);
    $this->get("/events/{$imported->slug}")->assertSee('Source: Ticketmaster')->assertSee('rel="nofollow noopener"', false)
        ->assertSee('src="https://img.example.test/1.jpg"', false)->assertSee('referrerpolicy="no-referrer"', false)
        ->assertSee('<meta property="og:image" content="https://img.example.test/1.jpg">', false)->assertDontSee('og:image:width', false);
});

it('keeps unlisted events off every list and answers their pages honestly', function (): void {
    $canonical = Event::factory()->create(['title' => 'Canonical']);
    $dupe = Event::factory()->create(['duplicate_of_id' => $canonical->id]);
    $pending = Event::factory()->pending()->create(['title' => 'Pending one']);
    $hidden = Event::factory()->create(['is_visible' => false, 'title' => 'Hidden one']);
    $missing = Event::factory()->imported(ImportSource::Ticketmaster)->create(['missing_since' => now(), 'title' => 'Missing one']);
    $ended = Event::factory()->create(['title' => 'Ended one', 'starts_at' => now()->subDays(2), 'ends_at' => now()->subDays(2)->addHours(2)]);
    $canceled = Event::factory()->create(['title' => 'Canceled one', 'status' => EventStatus::Canceled]);
    $this->get("/events/{$dupe->slug}")->assertRedirect("/events/{$canonical->slug}")->assertStatus(301);
    $this->get("/events/{$pending->slug}")->assertNotFound();
    $this->get("/events/{$hidden->slug}")->assertNotFound();
    $this->get("/events/{$missing->slug}")->assertNotFound();
    $this->get('/events/no-such-event')->assertNotFound();
    $this->get("/events/{$ended->slug}")->assertOk()->assertSee('This event has ended.')->assertSee('noindex', false)
        ->assertSee('Upcoming events in '.$ended->town->name);
    $this->get("/events/{$canceled->slug}")->assertOk()->assertSee('This event was canceled.');
    $this->get('/events?area=all')->assertSee('Canonical')->assertDontSee('Pending one')->assertDontSee('Hidden one')
        ->assertDontSee('Ended one')->assertDontSee('Canceled one')->assertDontSee('Missing one');
    expect(app(SitemapBuilder::class)->xml())->toContain("/events/{$canonical->slug}")->toContain('/events</loc>')->not->toContain($dupe->slug)
        ->not->toContain($ended->slug)->not->toContain($pending->slug)->not->toContain($canceled->slug);
});

it('uses the owner\'s share image over the event picture and keeps the owner\'s noindex', function (): void {
    $picture = Media::factory()->create();
    $share = Media::factory()->create();
    $event = Event::factory()->create(['image_media_id' => $picture->id, 'image_url' => 'https://img.example.test/1.jpg']);
    expect(app(SeoMetaBuilder::class)->forEvent($event)->ogImage->url)->toBe($picture->url(1600));
    $event->update(['og_image_media_id' => $share->id]);
    expect(app(SeoMetaBuilder::class)->forEvent($event->fresh())->ogImage->url)->toBe($share->url(1600));
    $event->update(['noindex' => true, 'seo_title' => 'My title']);
    $this->get("/events/{$event->slug}")->assertSee('noindex', false)->assertSee('<title>My title', false);
    expect(app(SitemapBuilder::class)->xml())->not->toContain($event->slug);
});

it('links the owner to the event page from the editor', function (): void {
    $this->actingAs(User::factory()->owner()->create());
    $event = Event::factory()->create();
    Livewire::test(EditEvent::class, ['record' => $event->id])->assertActionHasUrl('view', route('events.show', $event->slug));
});
