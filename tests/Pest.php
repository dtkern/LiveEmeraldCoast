<?php

declare(strict_types=1);

use App\Contracts\Importer;
use App\Data\Conditions\SurfZoneDay;
use App\Data\Conditions\WeatherAlert;
use App\Data\ImportResult;
use App\Data\PageContext;
use App\Enums\ImportSource;
use App\Enums\RipCurrentRisk;
use App\Models\Area;
use App\Models\Event;
use App\Models\Media;
use App\Models\Town;
use App\Services\Content\SectionRenderer;
use App\Services\Seo\JsonLdValidator;
use App\Services\Sources\ImporterRegistry;
use App\Support\EventTimes;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Pest\Expectation;
use PHPUnit\Framework\ExpectationFailedException;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests boot the framework through Tests\TestCase, which brings
| RefreshDatabase and the guard that keeps it on liveemeraldcoast_test.
| Unit tests stay framework-free.
|
*/

pest()->extend(TestCase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
*/

/**
 * The closure throws a ValidationException with an error for the field.
 */
expect()->extend('toThrowValidationErrorFor', function (string $field): Expectation {
    /** @var Expectation<Closure(): mixed> $this */
    try {
        ($this->value)();
    } catch (ValidationException $exception) {
        expect(array_keys($exception->errors()))->toContain($field);

        return $this;
    }

    throw new ExpectationFailedException("No validation error for [{$field}].");
});

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * An importer for the source that returns the result or throws the
 * exception, bound as the only importer of the registry.
 */
function fakeImporter(ImportSource $source, ImportResult|Throwable $outcome): Importer
{
    $importer = new class($source, $outcome) implements Importer
    {
        public function __construct(
            private readonly ImportSource $source,
            private readonly ImportResult|Throwable $outcome,
        ) {}

        public function source(): ImportSource
        {
            return $this->source;
        }

        public function import(): ImportResult
        {
            if ($this->outcome instanceof Throwable) {
                throw $this->outcome;
            }

            return $this->outcome;
        }
    };

    app()->instance(ImporterRegistry::class, new ImporterRegistry([$importer]));

    return $importer;
}

/**
 * A recorded source response from tests/Fixtures/http.
 */
function fixtureBody(string $path): string
{
    $body = file_get_contents(__DIR__.'/Fixtures/http/'.$path);

    if ($body === false) {
        throw new RuntimeException("No fixture {$path}.");
    }

    return $body;
}

/**
 * A recorded ArcGIS response without the features whose attribute has the value.
 */
function fixtureWithout(string $path, string $attribute, string $value): string
{
    /** @var array{features: list<array{attributes: array<string, mixed>}>} $body */
    $body = json_decode(fixtureBody($path), true, flags: JSON_THROW_ON_ERROR);
    $body['features'] = array_values(array_filter(
        $body['features'],
        fn (array $feature): bool => (string) ($feature['attributes'][$attribute] ?? '') !== $value,
    ));

    return json_encode($body, JSON_THROW_ON_ERROR);
}

/**
 * A recorded JSON response without the item of the list at the dotted path
 * (`_embedded.events`) whose `id` is the given one.
 */
function fixtureWithoutPath(string $path, string $jsonPath, string $id): string
{
    /** @var array<string, mixed> $body */
    $body = json_decode(fixtureBody($path), true, flags: JSON_THROW_ON_ERROR);
    /** @var list<array<string, mixed>> $items */
    $items = data_get($body, $jsonPath, []);
    data_set($body, $jsonPath, array_values(array_filter($items, fn (array $item): bool => (string) ($item['id'] ?? '') !== $id)));

    return json_encode($body, JSON_THROW_ON_ERROR);
}

/**
 * The features of a recorded ArcGIS response.
 *
 * @return list<array{attributes: array<string, mixed>, geometry?: array{x: float, y: float}|null}>
 */
function arcGisFixture(string $path): array
{
    /** @var array{features: list<array{attributes: array<string, mixed>, geometry?: array{x: float, y: float}|null}>} $body */
    $body = json_decode(fixtureBody($path), true, flags: JSON_THROW_ON_ERROR);

    return $body['features'];
}

/**
 * An NWS alert for a test, its id made from the event.
 */
function alertSample(string $event, CarbonInterface $onset, CarbonInterface $ends): WeatherAlert
{
    return new WeatherAlert(
        id: 'urn:test:'.Str::slug($event),
        event: $event,
        headline: "{$event} in effect",
        severity: 'Moderate',
        onset: CarbonImmutable::instance($onset)->utc(),
        endsAt: CarbonImmutable::instance($ends)->utc(),
    );
}

/**
 * One day of a surf zone forecast with the given rip current risk.
 */
function daySample(string $period, RipCurrentRisk $rip): SurfZoneDay
{
    return new SurfZoneDay($period, $rip, 'Around 1 foot.', 'Moderate', 'in the upper 50s');
}

/**
 * A live (or static) section rendered as the page builder renders it.
 *
 * @param  array<string, mixed>  $data
 */
function renderLiveSection(string $type, string $variant, array $data, ?PageContext $context = null): string
{
    return (string) app(SectionRenderer::class)->render(
        [['type' => $type, 'variant' => $variant, 'data' => $data]],
        $context ?? new PageContext(null, null),
    );
}

/**
 * An unsaved event in the town on a coast date at a coast time ("19:00"),
 * or all day ("all-day"); it ends 2 hours after a timed start.
 */
function eventAt(string $title, string $date, string $time, Town $town): Event
{
    $zone = (string) config('lec.display_timezone');

    if ($time === 'all-day') {
        return Event::factory()->make([
            'title' => $title,
            'town_id' => $town->id,
            'latitude' => $town->latitude,
            'longitude' => $town->longitude,
            'is_all_day' => true,
            ...EventTimes::allDay(CarbonImmutable::parse($date)),
        ]);
    }

    $startsAt = CarbonImmutable::parse("{$date} {$time}", $zone)->utc();

    return Event::factory()->make([
        'title' => $title,
        'town_id' => $town->id,
        'latitude' => $town->latitude,
        'longitude' => $town->longitude,
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addHours(2),
    ]);
}

/**
 * The page's structured data blocks, after checking they are valid.
 *
 * @return Collection<int, array<string, mixed>>
 */
function jsonLdBlocks(string $html): Collection
{
    expect(app(JsonLdValidator::class)->validateHtml($html))->toBe([]);
    preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches);

    return collect($matches[1])->map(fn (string $json): array => json_decode($json, true, flags: JSON_THROW_ON_ERROR));
}

/**
 * The newsletter's test coast: Destin (home) and Pensacola areas, each
 * with its own town, on Wednesday 2027-01-06 at noon Central.
 *
 * @return array{destin: Area, pensacola: Area, destinTown: Town, pensacolaTown: Town}
 */
function newsletterScene(): array
{
    test()->travelTo(CarbonImmutable::parse('2027-01-06 12:00', 'America/Chicago'));
    $destinTown = Town::factory()->create(['name' => 'Destin', 'slug' => 'destin']);
    $pensacolaTown = Town::factory()->create(['name' => 'Pensacola', 'slug' => 'pensacola']);
    $destin = Area::factory()->create(['name' => 'Destin', 'slug' => 'destin', 'position' => 1]);
    $pensacola = Area::factory()->create(['name' => 'Pensacola', 'slug' => 'pensacola', 'position' => 2]);
    $destin->towns()->attach($destinTown);
    $pensacola->towns()->attach($pensacolaTown);

    return ['destin' => $destin, 'pensacola' => $pensacola, 'destinTown' => $destinTown, 'pensacolaTown' => $pensacolaTown];
}

/**
 * A listed event in Central wall time.
 *
 * @param  array<string, mixed>  $attributes
 */
function issueEvent(Town $town, string $start, string $end, array $attributes = []): Event
{
    return Event::factory()->create([
        'town_id' => $town->id,
        'starts_at' => CarbonImmutable::parse($start, 'America/Chicago')->utc(),
        'ends_at' => CarbonImmutable::parse($end, 'America/Chicago')->utc(),
        ...$attributes,
    ]);
}

/**
 * A media row whose WebP file (and its 480 px variant) really is on the
 * public disk, so pictures can be converted. Call Storage::fake('public') first.
 */
function storedWebpMedia(int $width = 800, int $height = 533): Media
{
    $media = Media::factory()->create(['width' => $width, 'height' => $height, 'variants' => []]);
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 19, 168, 158));
    ob_start();
    imagewebp($image);
    Storage::disk('public')->put($media->path, (string) ob_get_clean());

    return $media;
}

/**
 * A throwaway RSA key and its self-signed certificate (PEM), made once per
 * process: the stand-in for Amazon's SNS signing certificate.
 *
 * @return array{key: OpenSSLAsymmetricKey, pem: string}
 */
function snsSigningKey(): array
{
    static $pair = null;

    if ($pair === null) {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $csr = openssl_csr_new(['commonName' => 'sns.amazonaws.com'], $key, ['digest_alg' => 'sha256']);
        $certificate = openssl_csr_sign($csr, null, $key, 1, ['digest_alg' => 'sha256']);
        openssl_x509_export($certificate, $pem);
        $pair = ['key' => $key, 'pem' => $pem];
    }

    return $pair;
}

/**
 * An SNS message from tests/Fixtures/sns, changed by `$overrides` and then
 * signed the way Amazon signs it (AWS's documented field order per type),
 * unless `$sign` is false.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function snsMessage(string $fixture, array $overrides = [], string $version = '1', bool $sign = true): array
{
    $message = [...json_decode((string) file_get_contents(base_path("tests/Fixtures/sns/{$fixture}.json")), true), 'SignatureVersion' => $version, ...$overrides];

    if (! $sign) {
        return $message;
    }

    $fields = $message['Type'] === 'Notification'
        ? ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type']
        : ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'];
    $canonical = '';

    foreach ($fields as $field) {
        if (array_key_exists($field, $message)) {
            $canonical .= $field."\n".$message[$field]."\n";
        }
    }

    openssl_sign($canonical, $signature, snsSigningKey()['key'], $version === '2' ? OPENSSL_ALGO_SHA256 : OPENSSL_ALGO_SHA1);
    $message['Signature'] = base64_encode($signature);

    return $message;
}

/**
 * An SES event from tests/Fixtures/sns, tagged with a delivery's token and
 * wrapped in a signed SNS notification.
 *
 * @return array<string, mixed>
 */
function sesNotification(string $fixture, string $token, ?string $messageId = null): array
{
    $event = str_replace('TOKEN', $token, (string) file_get_contents(base_path("tests/Fixtures/sns/{$fixture}.json")));

    return snsMessage('notification', ['Message' => $event, 'MessageId' => $messageId ?? (string) Str::uuid()]);
}
