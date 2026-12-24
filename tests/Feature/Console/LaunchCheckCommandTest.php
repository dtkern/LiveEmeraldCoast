<?php

declare(strict_types=1);

use App\Actions\Page\InstallLegalPagesAction;
use App\Enums\AdSlot;
use App\Enums\ImportSource;
use App\Enums\IssueStatus;
use App\Enums\PublishStatus;
use App\Models\Area;
use App\Models\Beach;
use App\Models\Event;
use App\Models\HouseAd;
use App\Models\ImportRun;
use App\Models\Media;
use App\Models\NewsletterDelivery;
use App\Models\NewsletterIssue;
use App\Models\Page;
use App\Models\Place;
use App\Models\User;
use App\Repositories\SettingRepository;
use App\Services\Settings\Settings;
use Database\Seeders\AreaSeeder;
use Database\Seeders\HomePageSeeder;
use Illuminate\Support\Facades\Artisan;

/**
 * Saves a setting and makes the next read see it.
 */
function launchSetting(string $key, mixed $value): void
{
    app(SettingRepository::class)->put($key, $value);
    app(Settings::class)->refresh();
}

/**
 * A site that is ready to launch: production config, content in every
 * area, the pages, an owner, fresh feeds, ads, a share image and a booking
 * program. Ticketmaster and Viator have no keys.
 */
function readySite(): void
{
    config([
        'app.env' => 'production',
        'app.debug' => false,
        'app.url' => 'https://liveemeraldcoast.com',
        'mail.default' => 'smtp',
        'lec.sources.contact' => 'ops@example.test',
        'lec.sources.ticketmaster.enabled' => false,
        'lec.sources.viator.enabled' => false,
        'lec.maps.tile_url' => 'https://tiles.example.test/{z}/{x}/{y}.png',
    ]);

    test()->seed([AreaSeeder::class, HomePageSeeder::class]);
    app(InstallLegalPagesAction::class)->execute();
    User::factory()->owner()->create();

    foreach (Area::with('towns')->get() as $area) {
        $town = $area->towns->first();
        Beach::factory()->create(['town_id' => $town->id]);
        Place::factory()->create(['town_id' => $town->id]);
        Event::factory()->create(['town_id' => $town->id, 'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addHours(2)]);
    }

    foreach (ImportSource::cases() as $source) {
        if ($source->isEnabled()) {
            ImportRun::factory()->succeeded()->create(['source' => $source, 'started_at' => now()]);
        }
    }

    $media = Media::factory()->create();

    foreach (AdSlot::cases() as $slot) {
        HouseAd::factory()->create(['slots' => [$slot], 'media_id' => $media->id]);
    }

    launchSetting('seo.default_og_media_id', $media->id);
    launchSetting('affiliates.booking.pattern', 'https://www.booking.com/searchresults.html?ss={query}&aid=1');
    launchSetting('affiliates.booking.on', true);

    config([
        'lec.newsletter.mailer' => 'ses_smtp',
        'lec.newsletter.sns_topic_arn' => 'arn:aws:sns:us-east-1:123456789012:lec-newsletter',
        'lec.newsletter.configuration_set' => 'lec-newsletter',
    ]);
    launchSetting('newsletter.postal_address', '123 Main St, Destin, FL 32541');
    launchSetting('newsletter.on', true);
}

/**
 * The command's output lines.
 *
 * @return list<string>
 */
function launchCheckLines(?int &$exit): array
{
    $exit = Artisan::call('lec:launch:check');

    return array_values(array_filter(array_map(trim(...), explode("\n", Artisan::output())), fn (string $line): bool => $line !== ''));
}

/**
 * The per-area gaps of the "Fresh data in every area" line.
 *
 * @param  list<string>  $lines
 * @return list<string>
 */
function areaGaps(array $lines): array
{
    foreach ($lines as $line) {
        if (str_starts_with($line, '❌ Fresh data in every area — ')) {
            return explode('; ', substr($line, strlen('❌ Fresh data in every area — ')));
        }
    }

    return [];
}

it('fails a fresh database without crashing', function (): void {
    $lines = launchCheckLines($exit);

    expect($exit)->toBe(1)
        ->and($lines)->toContain('❌ Home page published')
        ->and(implode("\n", $lines))->toContain('❌ Legal pages published — privacy, terms, affiliate-disclosure')
        ->and(implode("\n", $lines))->not->toContain('Exception');
});

it('passes a site that is ready', function (): void {
    readySite();

    $lines = launchCheckLines($exit);
    $checks = array_slice($lines, 0, -1);

    expect($exit)->toBe(0)
        ->and($checks)->toHaveCount(15)
        ->and($checks)->toContain('⚠️ Data feeds are fresh — '.ImportSource::Ticketmaster->label().', '.ImportSource::Viator->label())
        ->and(array_values(array_filter($checks, fn (string $line): bool => ! str_starts_with($line, '✅'))))->toBe(['⚠️ Data feeds are fresh — '.ImportSource::Ticketmaster->label().', '.ImportSource::Viator->label()])
        ->and(end($lines))->toBe('0 blocking, 1 to look at.');
});

it('fails each blocker on its own', function (string $change, string $line): void {
    readySite();

    match ($change) {
        'debug' => config(['app.debug' => true]),
        'http' => config(['app.url' => 'http://liveemeraldcoast.com']),
        'mail' => config(['mail.default' => 'log']),
        'noindex' => launchSetting('seo.noindex_all', true),
        'terms' => Page::query()->where('slug', 'terms')->update(['status' => PublishStatus::Draft]),
        'owner' => User::query()->update(['is_owner' => false]),
        'contact' => config(['lec.sources.contact' => null]),
        'stale' => ImportRun::query()->where('source', ImportSource::NoaaTides)->update(['started_at' => now()->subDays(5), 'finished_at' => now()->subDays(5)]),
        'events' => Event::query()->whereIn('town_id', Area::query()->where('slug', 'destin')->with('towns')->firstOrFail()->towns->modelKeys())->delete(),
    };

    $lines = launchCheckLines($exit);

    expect($exit)->toBe(1)
        ->and(array_filter($lines, fn (string $printed): bool => $printed === $line || (str_ends_with($line, '— ') && str_starts_with($printed, $line))))->not->toBeEmpty()
        ->and(end($lines))->toStartWith('1 blocking, ');

    if ($change === 'events') {
        expect(areaGaps($lines))->toContain('Miramar Beach / Destin: no events');
    }
})->with([
    'debug on' => ['debug', '❌ Production mode — APP_ENV=production APP_DEBUG=true'],
    'plain http' => ['http', '❌ Secure address — APP_URL is http://liveemeraldcoast.com'],
    'mail to the log' => ['mail', '❌ Mail can leave the server — MAIL_MAILER is log'],
    'hidden from search' => ['noindex', '❌ Visible to search engines — Settings → SEO defaults → Hide the whole site from search engines'],
    'terms unpublished' => ['terms', '❌ Legal pages published — terms'],
    'no owner' => ['owner', '❌ An owner can sign in — Run lec:owner {email}'],
    'no contact' => ['contact', '❌ Contact for the data sources — Set LEC_SOURCES_CONTACT'],
    'a stale feed' => ['stale', '❌ Data feeds are fresh — Tides (NOAA)'],
    'an area without events' => ['events', '❌ Fresh data in every area — '],
]);

it('names every gap of an area', function (): void {
    readySite();
    $area = Area::query()->where('slug', 'destin')->with('towns')->firstOrFail();
    Event::query()->whereIn('town_id', $area->towns->modelKeys())->delete();
    Place::query()->whereIn('town_id', $area->towns->modelKeys())->delete();
    Beach::query()->whereIn('town_id', $area->towns->modelKeys())->update(['is_visible' => false]);

    expect(areaGaps(launchCheckLines($exit)))->toContain('Miramar Beach / Destin: no beaches, no places, no events');
});

it('counts only events of the next 14 days', function (): void {
    readySite();
    $area = Area::query()->where('slug', 'destin')->with('towns')->firstOrFail();
    Event::query()->whereIn('town_id', $area->towns->modelKeys())->update(['starts_at' => now()->addDays(20), 'ends_at' => now()->addDays(20)->addHours(2)]);

    expect(areaGaps(launchCheckLines($exit)))->toContain('Miramar Beach / Destin: no events');
});

it('warns but passes without tiles, share image, ads or affiliates', function (): void {
    readySite();
    config(['lec.maps.tile_url' => '']);
    launchSetting('seo.default_og_media_id', null);
    launchSetting('affiliates.booking.on', false);
    HouseAd::query()->delete();

    $lines = launchCheckLines($exit);

    expect($exit)->toBe(0)
        ->and($lines)->toContain('⚠️ Map tiles — Maps show without a background')
        ->and($lines)->toContain('⚠️ Default share image')
        ->and($lines)->toContain('⚠️ Own ads in every slot — '.implode(', ', array_map(fn (AdSlot $slot): string => $slot->label(), AdSlot::cases())))
        ->and($lines)->toContain('⚠️ Affiliate programs — No booking links yet')
        ->and(end($lines))->toBe('0 blocking, 5 to look at.');
});

it('names only the slots without an ad for every area', function (): void {
    readySite();
    HouseAd::query()->whereJsonContains('slots', AdSlot::AreaSponsor->value)->update(['area_ids' => [Area::query()->value('id')]]);

    expect(launchCheckLines($exit))->toContain('⚠️ Own ads in every slot — '.AdSlot::AreaSponsor->label());
});

it('passes a newsletter that is on and set up', function (): void {
    readySite();

    expect(launchCheckLines($exit))->toContain('✅ Newsletter');
});

it('warns while the newsletter is off', function (): void {
    readySite();
    launchSetting('newsletter.on', false);

    $lines = launchCheckLines($exit);

    expect($exit)->toBe(0)
        ->and($lines)->toContain('⚠️ Newsletter is off')
        ->and(end($lines))->toBe('0 blocking, 2 to look at.');
});

it('fails a newsletter that is on but not set up, naming what is missing', function (string $change, string $line): void {
    readySite();

    match ($change) {
        'address' => launchSetting('newsletter.postal_address', ''),
        'mailer' => config(['lec.newsletter.mailer' => 'log']),
        'topic' => config(['lec.newsletter.sns_topic_arn' => null]),
        'set' => config(['lec.newsletter.configuration_set' => '']),
        'all' => [launchSetting('newsletter.postal_address', null), config(['lec.newsletter.mailer' => 'log', 'lec.newsletter.sns_topic_arn' => '', 'lec.newsletter.configuration_set' => null])],
    };

    $lines = launchCheckLines($exit);

    expect($exit)->toBe(1)
        ->and($lines)->toContain($line)
        ->and(end($lines))->toStartWith('1 blocking, ');
})->with([
    'no postal address' => ['address', '❌ Newsletter — No postal address (Settings → Newsletter)'],
    'mail to the log' => ['mailer', '❌ Newsletter — LEC_NEWSLETTER_MAILER is log'],
    'no SNS topic' => ['topic', '❌ Newsletter — Set LEC_NEWSLETTER_SNS_TOPIC_ARN'],
    'no configuration set' => ['set', '❌ Newsletter — Set LEC_NEWSLETTER_SES_CONFIGURATION_SET'],
    'nothing set' => ['all', '❌ Newsletter — No postal address (Settings → Newsletter), LEC_NEWSLETTER_MAILER is log, Set LEC_NEWSLETTER_SNS_TOPIC_ARN, Set LEC_NEWSLETTER_SES_CONFIGURATION_SET'],
]);

it('warns when an issue went out over an hour ago and SES reported nothing', function (): void {
    readySite();
    $issue = NewsletterIssue::factory()->create(['status' => IssueStatus::Sent, 'sent_at' => now()->subMinutes(61)]);
    NewsletterDelivery::factory()->count(2)->create(['newsletter_issue_id' => $issue->id]);

    $lines = launchCheckLines($exit);

    expect($exit)->toBe(0)
        ->and($lines)->toContain('⚠️ No SES reports yet — Check the SNS subscription to /newsletter/ses')
        ->and($lines)->not->toContain('✅ Newsletter');
});

it('passes once SES reported a delivery or a bounce of the latest issue', function (string $report): void {
    readySite();
    NewsletterIssue::factory()->create(['sends_on' => '2026-12-17', 'status' => IssueStatus::Sent, 'sent_at' => now()->subDays(8)]);
    $issue = NewsletterIssue::factory()->create(['status' => IssueStatus::Sent, 'sent_at' => now()->subHours(2)]);
    NewsletterDelivery::factory()->create(['newsletter_issue_id' => $issue->id]);
    $report === 'delivered'
        ? NewsletterDelivery::factory()->create(['newsletter_issue_id' => $issue->id, 'delivered_at' => now()->subHour()])
        : NewsletterDelivery::factory()->bounced()->create(['newsletter_issue_id' => $issue->id]);

    expect(launchCheckLines($exit))->toContain('✅ Newsletter');
})->with(['delivered', 'bounced']);

it('waits an hour after a send before missing the SES reports', function (): void {
    readySite();
    $issue = NewsletterIssue::factory()->create(['status' => IssueStatus::Sent, 'sent_at' => now()->subMinutes(59)]);
    NewsletterDelivery::factory()->create(['newsletter_issue_id' => $issue->id]);

    expect(launchCheckLines($exit))->toContain('✅ Newsletter');
});
