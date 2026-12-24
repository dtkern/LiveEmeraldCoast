<?php

declare(strict_types=1);

use App\Actions\Event\ApproveEventAction;
use App\Actions\PlaceClaim\ClaimPlaceAction;
use App\Console\Commands\BrowserSeedCommand;
use App\Enums\ActivityCategory;
use App\Enums\AdSlot;
use App\Enums\ConditionsKind;
use App\Enums\IssueStatus;
use App\Enums\PageKind;
use App\Enums\PlaceKind;
use App\Enums\ReviewStatus;
use App\Enums\RipCurrentRisk;
use App\Enums\SubscriberStatus;
use App\Models\Activity;
use App\Models\Area;
use App\Models\Beach;
use App\Models\ConditionsReading;
use App\Models\Event;
use App\Models\GalleryPhoto;
use App\Models\HouseAd;
use App\Models\Media;
use App\Models\NewsletterIssue;
use App\Models\Page;
use App\Models\Place;
use App\Models\PlaceClaim;
use App\Models\PlaceReport;
use App\Models\Post;
use App\Models\Subscriber;
use App\Models\Town;
use App\Models\User;
use App\Repositories\EventRepository;
use App\Services\Conditions\BeachConditionsService;
use App\Services\Content\SectionRegistry;
use App\Services\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('public');
});

it('seeds the browser suite content, the same way every time', function (): void {
    $this->artisan('lec:browser:seed')->assertSuccessful();
    Page::query()->where('slug', 'e2e-admin-page')->update(['title' => 'Changed by a test', 'status' => 'published']);
    $this->artisan('lec:browser:seed')->assertSuccessful();

    $owner = User::query()->where('email', 'owner@e2e.test')->sole();
    $home = Page::query()->where('kind', PageKind::Home)->sole();
    $expected = [];

    foreach (app(SectionRegistry::class)->all() as $definition) {
        foreach ($definition->variants as $variant) {
            $expected[] = $definition->type.'.'.$variant;
        }
    }

    expect($owner->is_owner)->toBeTrue()
        ->and(Hash::check('e2e-password-123', $owner->password))->toBeTrue()
        ->and($home->isPublished())->toBeTrue()
        ->and(array_map(fn (array $section): string => $section['type'].'.'.$section['variant'], $home->sections))->toBe($expected)
        ->and(Page::query()->where('slug', 'e2e-page')->sole()->isPublished())->toBeTrue()
        ->and(Page::query()->where('slug', 'e2e-admin-page')->sole()->title)->toBe('E2E admin page')
        ->and(Page::query()->where('slug', 'e2e-admin-page')->sole()->isPublished())->toBeFalse()
        ->and(Page::query()->where('kind', PageKind::Intro)->where('subject_type', 'town')->sole()->subject->is(Town::where('slug', 'destin')->sole()))->toBeTrue()
        ->and(Post::query()->where('slug', 'e2e-post')->sole()->isLive())->toBeTrue()
        ->and(Post::query()->where('slug', 'e2e-post')->sole()->cover_media_id)->not->toBeNull()
        ->and(User::count())->toBe(2)   // the owner and the E2E member (1C)
        ->and(Page::count())->toBe(8)   // + privacy, terms and affiliate disclosure (1E-a)
        ->and(Post::count())->toBe(1)
        ->and(Media::count())->toBe(3);   // two pictures and the Navarre Beach member photo (1C)

    $this->get('/')->assertOk()->assertSee('E2E');
    $this->get('/e2e-page')->assertOk();
    $this->get('/blog/e2e-post')->assertOk();
    $this->get('/towns/destin')->assertOk()->assertSee('E2E intro for Destin');
});

it('seeds the beaches, Navarre Beach\'s access points, intro page and fresh readings', function (): void {
    $this->travelTo('2026-12-21 09:00:00');
    $this->artisan('lec:browser:seed')->assertSuccessful();
    $this->artisan('lec:browser:seed')->assertSuccessful();

    $navarre = Beach::where('slug', 'navarre-beach')->sole();
    $points = $navarre->accessPoints()->get();
    $conditions = app(BeachConditionsService::class)->forBeach($navarre);
    $intro = Page::query()->where('kind', PageKind::Intro)->where('subject_type', 'beach')->sole();

    expect(Beach::count())->toBe(37)
        ->and($points)->toHaveCount(6)
        ->and($points->whereNotNull('access_number'))->toHaveCount(1)
        ->and($points->where('has_parking', true))->toHaveCount(1)
        ->and($intro->subject->is($navarre))->toBeTrue()
        ->and($intro->isPublished())->toBeTrue()
        ->and($conditions->today?->rip)->toBe(RipCurrentRisk::High)
        ->and(collect($conditions->alerts)->pluck('event')->all())->toContain('Rip Current Statement')
        ->and($conditions->water?->fahrenheit)->toBe(60.0)
        ->and($conditions->uv?->index)->toBe(3)
        ->and($conditions->weather?->temperatureF)->toBe(68)
        ->and($conditions->weather?->description)->toBe('Partly Sunny')
        ->and(ConditionsReading::where('kind', ConditionsKind::SurfZone)->count())->toBe(1);

    $this->get('/beaches/navarre-beach')->assertOk()
        ->assertSee('Rip current: High')->assertSee('E2E intro for Navarre Beach');
});

it('seeds the member, the events and the gallery photo, the same way every time', function (string $nowUtc): void {
    $this->travelTo(CarbonImmutable::parse($nowUtc, 'UTC'));
    $this->artisan('lec:browser:seed')->assertSuccessful();
    $pending = Event::where('title', 'E2E Pending Cleanup')->sole();
    app(ApproveEventAction::class)->execute($pending);
    Event::factory()->ofMember(User::where('email', BrowserSeedCommand::MEMBER_EMAIL)->sole())->pending()->create(['title' => 'Shared by the account spec']);
    $this->artisan('lec:browser:seed')->assertSuccessful();

    $member = User::where('email', BrowserSeedCommand::MEMBER_EMAIL)->sole();
    $listed = app(EventRepository::class)->listed()->where('title', 'like', 'E2E %')->get();
    $photo = GalleryPhoto::sole();

    expect($member)->name->toBe('E2E Member')->is_owner->toBeFalse()->is_trusted->toBeFalse()->email_verified_at->not->toBeNull()
        ->and(Hash::check(BrowserSeedCommand::MEMBER_PASSWORD, $member->password))->toBeTrue()
        ->and($listed)->toHaveCount(3)
        ->and($listed->pluck('town.slug')->unique()->sort()->values()->all())->toBe(['destin', 'niceville'])
        ->and(Event::where('title', 'E2E Pending Cleanup')->sole())->review_status->toBe(ReviewStatus::Pending)->submitted_by_id->toBe($member->id)
        ->and(Event::where('title', 'Shared by the account spec')->exists())->toBeFalse()
        ->and($photo)->review_status->toBe(ReviewStatus::Approved)->subject_type->toBe('beach')->user_id->toBe($member->id)
        ->and($photo->media)->credit->toBe('E2E Member')->width->toBe(1200)->height->toBe(800);

    $this->get('/towns/destin/this-weekend')->assertOk()->assertSee('E2E Boat Parade')->assertSee('E2E Winter Market')->assertDontSee('E2E Wednesday Trivia');
    $this->get('/events?area=destin')->assertSee('E2E Wednesday Trivia');
    $this->get('/beaches/navarre-beach')->assertSee('Photo: E2E Member');
})->with([
    'a Wednesday' => ['2026-12-23 18:00'],
    'a Sunday night' => ['2026-12-28 04:30'],
]);

it('seeds the places, the activities and the Booking.com link, the same way every time', function (): void {
    $this->artisan('lec:browser:seed')->assertSuccessful();
    $museum = Place::where('name', 'E2E Fishing Museum')->sole();
    $grill = Place::where('name', 'E2E Harbor Grill')->sole();
    $member = User::where('email', BrowserSeedCommand::MEMBER_EMAIL)->sole();
    app(ClaimPlaceAction::class)->execute($member, $museum, 'Owner', '(850) 555-0100');
    $museum->update(['claimed_by_id' => $member->id, 'opening_hours' => 'Changed by a test', 'locked_fields' => ['opening_hours']]);
    PlaceReport::factory()->count(3)->create(['place_id' => $grill->id]);
    $grill->update(['hidden_by_reports_at' => now()]);
    $this->artisan('lec:browser:seed')->assertSuccessful();

    $places = Place::where('name', 'like', 'E2E %')->with('town')->orderBy('name')->get();
    $activities = Activity::where('title', 'like', 'E2E %')->orderBy('title')->get();

    expect($places->pluck('name')->all())->toBe(['E2E Fishing Museum', 'E2E Gulf Hotel', 'E2E Harbor Grill'])
        ->and($places->pluck('kind')->all())->toBe([PlaceKind::Museum, PlaceKind::Hotel, PlaceKind::Restaurant])
        ->and($places->pluck('town.slug')->unique()->all())->toBe(['destin'])
        ->and($places->whereNotNull('claimed_by_id'))->toHaveCount(0)
        ->and($places->whereNotNull('hidden_by_reports_at'))->toHaveCount(0)
        ->and($places->firstWhere('name', 'E2E Fishing Museum')->opening_hours)->toBe('Tu-Sa 09:00-16:30')
        ->and($places->firstWhere('name', 'E2E Fishing Museum')->locked_fields)->toBeNull()
        ->and(PlaceClaim::pluck('place_id')->all())->toBe([$places->firstWhere('name', 'E2E Gulf Hotel')->id])
        ->and(PlaceClaim::first()->status)->toBe(ReviewStatus::Pending)
        ->and(PlaceReport::count())->toBe(0)
        ->and($activities->pluck('title')->all())->toBe(['E2E Deep Sea Fishing', 'E2E Sunset Dolphin Cruise'])
        ->and($activities->pluck('category')->all())->toBe([ActivityCategory::Fishing, ActivityCategory::Dolphins])
        ->and(app(Settings::class)->get('affiliates.booking.pattern'))->toBe('https://www.booking.com/searchresults.html?ss={query}&aid=e2e')
        ->and(app(Settings::class)->get('affiliates.booking.on'))->toBeTrue();

    $hotel = $places->firstWhere('name', 'E2E Gulf Hotel');
    $this->get('/stay?area=destin')->assertOk()->assertSee('E2E Gulf Hotel');
    $this->get("/places/{$hotel->slug}")->assertOk()->assertSee('Check rates on Booking.com');
    $this->get('/things-to-do?area=destin')->assertOk()->assertSee('E2E Sunset Dolphin Cruise')->assertSee('E2E Fishing Museum');
});

it('seeds one running own ad per placed slot and the legal pages, the same way every time', function (): void {
    $this->artisan('lec:browser:seed')->assertSuccessful();
    HouseAd::where('headline', 'E2E home feature')->update(['is_active' => false, 'ends_on' => '2020-01-01']);
    $other = HouseAd::factory()->create(['slots' => [AdSlot::HomeFeature], 'headline' => 'Made by hand', 'media_id' => Media::query()->value('id')]);
    $this->artisan('lec:browser:seed')->assertSuccessful();

    $ads = HouseAd::where('headline', 'like', 'E2E %')->orderBy('headline')->get();

    expect($ads->pluck('headline')->all())->toBe(['E2E area sponsor', 'E2E conditions sponsor', 'E2E fishing sponsor', 'E2E home feature'])
        ->and($ads->map(fn (HouseAd $ad): array => $ad->slots->map(fn (AdSlot $slot): string => $slot->value)->all())->all())
        ->toBe([['area_sponsor'], ['conditions_sponsor'], ['category_sponsor'], ['home_feature']])
        ->and($ads->map(fn (HouseAd $ad): array => $ad->categories ?? [])->all())->toBe([[], [], ['fishing'], []])
        ->and($ads->every(fn (HouseAd $ad): bool => $ad->is_active && $ad->starts_on === null && $ad->ends_on === null && ($ad->area_ids ?? []) === []))->toBeTrue()
        ->and($ads->pluck('media_id')->unique())->toHaveCount(1)
        ->and($other->fresh()->is_active)->toBeFalse()
        ->and(Media::count())->toBe(3)
        ->and(Page::whereIn('slug', ['privacy', 'terms', 'affiliate-disclosure'])->where('status', 'published')->count())->toBe(3);

    $this->get('/')->assertOk()->assertSee('E2E home feature');
    $this->get('/areas/destin')->assertOk()->assertSee('E2E area sponsor');
    $this->get('/beaches/navarre-beach')->assertOk()->assertSee('E2E conditions sponsor');
    $this->get('/things-to-do?area=destin&category=fishing')->assertOk()->assertSee('E2E fishing sponsor');
    $this->get('/privacy')->assertOk();
});

it('seeds the newsletter reader, the coming issue with a note and the signed areas link, the same way every time', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-04 09:00', 'America/Chicago'));
    $this->artisan('lec:browser:seed')->assertSuccessful();
    $reader = Subscriber::query()->where('email', BrowserSeedCommand::READER_EMAIL)->sole();
    $reader->update(['status' => SubscriberStatus::Unsubscribed, 'unsubscribed_at' => now(), 'home_area_id' => Area::where('slug', 'navarre')->value('id')]);
    $reader->extraAreas()->sync([]);
    NewsletterIssue::query()->update(['note_html' => null]);
    $this->artisan('lec:browser:seed')->assertSuccessful();

    $reader = Subscriber::query()->where('email', BrowserSeedCommand::READER_EMAIL)->sole();
    $issue = NewsletterIssue::query()->sole();
    $path = trim((string) file_get_contents(storage_path(BrowserSeedCommand::AREAS_PATH_FILE)));

    expect($reader->status)->toBe(SubscriberStatus::Confirmed)
        ->and($reader->unsubscribed_at)->toBeNull()
        ->and($reader->homeArea->slug)->toBe('destin')
        ->and($reader->extraAreas->pluck('slug')->all())->toBe(['pensacola'])
        ->and($issue->sends_on->toDateString())->toBe('2027-01-07')
        ->and($issue->status)->toBe(IssueStatus::Built)
        ->and($issue->note_html)->toContain('E2E note')
        ->and($path)->toStartWith('/newsletter/');

    $this->get($path)->assertOk()->assertSee(BrowserSeedCommand::READER_EMAIL);
});

it('leaves a coming issue that already went out as it is', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-04 09:00', 'America/Chicago'));
    NewsletterIssue::factory()->create(['sends_on' => '2027-01-07', 'status' => IssueStatus::Sent, 'sent_at' => now()]);

    $this->artisan('lec:browser:seed')->assertSuccessful();

    expect(NewsletterIssue::query()->sole()->status)->toBe(IssueStatus::Sent)
        ->and(NewsletterIssue::query()->sole()->note_html)->toBeNull();
});

it('refuses to run outside local and testing', function (string $environment): void {
    app()->detectEnvironment(fn (): string => $environment);

    $this->artisan('lec:browser:seed')->expectsOutputToContain('only in local or testing')->assertFailed();

    expect(User::count())->toBe(0)->and(Beach::count())->toBe(0);
})->with(['staging', 'production']);

it('refuses to run in production', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    $this->artisan('lec:browser:seed')->expectsOutputToContain('never in production')->assertFailed();

    expect(User::count())->toBe(0)->and(Page::count())->toBe(0);
});
