<?php

declare(strict_types=1);

use App\Actions\Event\ApproveEventAction;
use App\Console\Commands\BrowserSeedCommand;
use App\Enums\AdSlot;
use App\Enums\ConditionsKind;
use App\Enums\PageKind;
use App\Enums\ReviewStatus;
use App\Enums\RipCurrentRisk;
use App\Models\Beach;
use App\Models\ConditionsReading;
use App\Models\Event;
use App\Models\GalleryPhoto;
use App\Models\HouseAd;
use App\Models\Media;
use App\Models\Page;
use App\Models\Post;
use App\Models\Town;
use App\Models\User;
use App\Repositories\EventRepository;
use App\Services\Conditions\BeachConditionsService;
use App\Services\Content\SectionRegistry;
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

it('seeds one running own ad per placed slot and the legal pages, the same way every time', function (): void {
    $this->artisan('lec:browser:seed')->assertSuccessful();
    HouseAd::where('headline', 'E2E home feature')->update(['is_active' => false, 'ends_on' => '2020-01-01']);
    $other = HouseAd::factory()->create(['slots' => [AdSlot::HomeFeature], 'headline' => 'Made by hand', 'media_id' => Media::query()->value('id')]);
    $this->artisan('lec:browser:seed')->assertSuccessful();

    $ads = HouseAd::where('headline', 'like', 'E2E %')->orderBy('headline')->get();

    expect($ads->pluck('headline')->all())->toBe(['E2E area sponsor', 'E2E conditions sponsor', 'E2E home feature'])
        ->and($ads->map(fn (HouseAd $ad): array => $ad->slots->map(fn (AdSlot $slot): string => $slot->value)->all())->all())
        ->toBe([['area_sponsor'], ['conditions_sponsor'], ['home_feature']])
        ->and($ads->every(fn (HouseAd $ad): bool => $ad->is_active && $ad->starts_on === null && $ad->ends_on === null && ($ad->area_ids ?? []) === []))->toBeTrue()
        ->and($ads->pluck('media_id')->unique())->toHaveCount(1)
        ->and($other->fresh()->is_active)->toBeFalse()
        ->and(Media::count())->toBe(3)
        ->and(Page::whereIn('slug', ['privacy', 'terms', 'affiliate-disclosure'])->where('status', 'published')->count())->toBe(3);

    $this->get('/')->assertOk()->assertSee('E2E home feature');
    $this->get('/areas/destin')->assertOk()->assertSee('E2E area sponsor');
    $this->get('/beaches/navarre-beach')->assertOk()->assertSee('E2E conditions sponsor');
    $this->get('/privacy')->assertOk();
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
