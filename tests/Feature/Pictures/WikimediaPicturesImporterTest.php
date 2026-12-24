<?php

declare(strict_types=1);

use App\Actions\Media\StoreRemotePictureAction;
use App\Enums\MediaSource;
use App\Enums\PlaceKind;
use App\Exceptions\SourceException;
use App\Models\Beach;
use App\Models\Media;
use App\Models\Place;
use App\Models\Town;
use App\Services\Sources\Wikimedia\WikimediaPicturesImporter;
use Database\Seeders\AreaSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed(AreaSeeder::class);
    Storage::fake('public');
});

function wikimediaFixture(string $name): array
{
    return json_decode(file_get_contents(base_path("tests/Fixtures/http/wikimedia/{$name}.json")), true);
}

/**
 * Wikidata answers each id with its fixture (unknown ids with the entity
 * that has no picture), Commons with $imageinfo, and the thumbnail with a JPEG.
 */
function fakeWikimedia(string $imageinfo = 'imageinfo-cc-by-sa', array $entities = ['Q4697880' => 'entity-Q4697880']): void
{
    Http::fake(function (Request $request) use ($imageinfo, $entities) {
        $url = $request->url();

        if (str_starts_with($url, 'https://www.wikidata.org/wiki/Special:EntityData/')) {
            $id = basename(parse_url($url, PHP_URL_PATH), '.json');

            return Http::response(wikimediaFixture($entities[$id] ?? 'entity-no-p18'));
        }

        if (str_starts_with($url, 'https://commons.wikimedia.org/w/api.php')) {
            return Http::response(wikimediaFixture($imageinfo));
        }

        if (str_starts_with($url, 'https://upload.wikimedia.org/')) {
            return Http::response(file_get_contents(base_path('tests/Fixtures/images/landscape.jpg')), 200, ['Content-Type' => 'image/jpeg']);
        }

        return Http::response('unexpected', 500);
    });
}

function museum(array $attributes = []): Place
{
    $town = Town::where('slug', 'fort-walton-beach')->first();

    return Place::factory()->kind(PlaceKind::Museum)->create([
        'name' => 'Air Force Armament Museum', 'wikidata' => 'Q4697880',
        'town_id' => $town->id, 'latitude' => $town->latitude, 'longitude' => $town->longitude, ...$attributes,
    ]);
}

it('stores a CC BY-SA picture with its credit and file page', function (): void {
    fakeWikimedia();
    $museum = museum();

    $result = app(WikimediaPicturesImporter::class)->import();

    $museum->refresh();
    $media = $museum->mainPhoto;
    expect($result->created)->toBe(1)
        ->and($result->warnings)->toBe([])
        ->and($media->source)->toBe(MediaSource::Wikimedia)
        ->and($media->license)->toBe('CC BY-SA 2.0')
        ->and($media->credit)->toBe('Greg Goebel, CC BY-SA 2.0, via Wikimedia Commons')
        ->and($media->credit_url)->toBe('https://commons.wikimedia.org/wiki/File:MOAB_glide_bomb.jpg')
        ->and($media->alt)->toBe('Air Force Armament Museum')
        ->and($museum->locked_fields ?? [])->not->toContain('main_media_id');
    Storage::disk('public')->assertExists($media->path);
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://commons.wikimedia.org/w/api.php')
        && str_contains(urldecode($request->url()), 'titles=File:MOAB glide bomb.jpg')
        && str_contains($request->url(), 'iiurlwidth=1600'));
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://upload.wikimedia.org/wikipedia/commons/2/25/MOAB_glide_bomb.jpg'));

    $this->get("/places/{$museum->slug}")->assertOk()
        ->assertSee('Photo:')
        ->assertSee('<a href="https://commons.wikimedia.org/wiki/File:MOAB_glide_bomb.jpg"', false)
        ->assertSee('Greg Goebel, CC BY-SA 2.0, via Wikimedia Commons');
});

it('skips a non-commercial picture with a warning naming the file', function (): void {
    fakeWikimedia('imageinfo-nc');
    $museum = museum();

    $result = app(WikimediaPicturesImporter::class)->import();

    expect($result->created)->toBe(0)
        ->and($result->warnings)->toBe(['Skipped File:MOAB glide bomb.jpg for Air Force Armament Museum: its license (CC BY-NC-SA 2.0) is not one we can use.'])
        ->and($museum->refresh()->main_media_id)->toBeNull()
        ->and(Media::count())->toBe(0);
    Http::assertNotSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://upload.wikimedia.org/'));
});

it('accepts the free licenses only', function (string $license, bool $accepted): void {
    expect(WikimediaPicturesImporter::acceptsLicense($license))->toBe($accepted);
})->with([
    ['CC0', true],
    ['Public domain', true],
    ['CC BY 4.0', true],
    ['CC BY-SA 3.0', true],
    ['CC BY-SA 2.5 de', true],
    ['CC BY-NC 2.0', false],
    ['CC BY-ND 4.0', false],
    ['CC BY-NC-SA 2.0', false],
    ['GFDL', false],
    ['', false],
]);

it('skips an entity without a picture quietly', function (): void {
    fakeWikimedia();
    museum(['name' => 'Big Kahuna\'s', 'wikidata' => 'Q4905920', 'kind' => PlaceKind::WaterPark]);

    $result = app(WikimediaPicturesImporter::class)->import();

    expect($result->created)->toBe(0)->and($result->unchanged)->toBe(1)->and($result->warnings)->toBe([]);
    Http::assertNotSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://commons.wikimedia.org/'));
});

it('takes no subject that already has a picture on the next run', function (): void {
    fakeWikimedia();
    museum();
    app(WikimediaPicturesImporter::class)->import();
    $this->travel(40)->days();

    $result = app(WikimediaPicturesImporter::class)->import();

    expect($result->created)->toBe(0)->and($result->unchanged)->toBe(0)
        ->and(Media::count())->toBe(1);
    Http::assertSentCount(3);
});

it('does not ask again within a month about a subject that had no usable picture', function (): void {
    fakeWikimedia();
    museum(['name' => 'Big Kahuna\'s', 'wikidata' => 'Q4905920']);
    app(WikimediaPicturesImporter::class)->import();
    $this->travel(10)->days();
    app(WikimediaPicturesImporter::class)->import();
    Http::assertSentCount(1);

    $this->travel(25)->days();
    app(WikimediaPicturesImporter::class)->import();
    Http::assertSentCount(2);
});

it('leaves a place alone when the owner locked its picture', function (): void {
    fakeWikimedia();
    museum(['locked_fields' => ['main_media_id']]);

    expect(app(WikimediaPicturesImporter::class)->import()->created)->toBe(0);
    Http::assertNothingSent();
});

it('also pictures towns and beaches with a Wikidata id', function (): void {
    fakeWikimedia(entities: ['Q4697880' => 'entity-Q4697880', 'Q1' => 'entity-Q4697880']);
    $town = Town::where('slug', 'destin')->first();
    $town->update(['wikidata' => 'Q4697880']);
    $beach = Beach::factory()->create(['town_id' => $town->id, 'wikidata' => 'Q1']);

    expect(app(WikimediaPicturesImporter::class)->import()->created)->toBe(2)
        ->and($town->refresh()->main_media_id)->not->toBeNull()
        ->and($beach->refresh()->mainPhoto->source)->toBe(MediaSource::Wikimedia);
});

it('takes at most 40 subjects a run', function (): void {
    fakeWikimedia();
    $town = Town::where('slug', 'destin')->first();
    Place::factory()->count(41)->kind(PlaceKind::Museum)->create(['wikidata' => 'Q4905920', 'town_id' => $town->id]);

    expect(app(WikimediaPicturesImporter::class)->import()->unchanged)->toBe(40);
    Http::assertSentCount(40);
});

it('fails the run when Wikidata answers with an error', function (): void {
    Http::fake(['https://www.wikidata.org/*' => Http::response('down', 503)]);
    museum();

    app(WikimediaPicturesImporter::class)->import();
})->throws(SourceException::class, 'HTTP 503');

it('refuses a download that is not an image', function (): void {
    Http::fake(['https://upload.wikimedia.org/*' => Http::response('<html>nope</html>', 200, ['Content-Type' => 'text/html'])]);

    app(StoreRemotePictureAction::class)->execute('https://upload.wikimedia.org/x.jpg', MediaSource::Wikimedia, 'CC0', 'Someone', null, 'Alt');
})->throws(SourceException::class, 'not an image');

it('refuses a download over 12 MB', function (): void {
    Http::fake(['https://upload.wikimedia.org/*' => Http::response(str_repeat('x', 12 * 1024 * 1024 + 1), 200, ['Content-Type' => 'image/jpeg'])]);

    app(StoreRemotePictureAction::class)->execute('https://upload.wikimedia.org/x.jpg', MediaSource::Wikimedia, 'CC0', 'Someone', null, 'Alt');
})->throws(SourceException::class, 'larger than 12 MB');

/**
 * Commons answers with the CC BY-SA fixture, its extmetadata edited by $edit.
 *
 * @param  callable(array<string, mixed>): array<string, mixed>  $edit
 */
function fakeWikimediaMetadata(callable $edit): void
{
    $imageinfo = wikimediaFixture('imageinfo-cc-by-sa');
    $imageinfo['query']['pages'][0]['imageinfo'][0]['extmetadata'] = $edit($imageinfo['query']['pages'][0]['imageinfo'][0]['extmetadata']);

    Http::fake(function (Request $request) use ($imageinfo) {
        $url = $request->url();

        return match (true) {
            str_starts_with($url, 'https://www.wikidata.org/') => Http::response(wikimediaFixture('entity-Q4697880')),
            str_starts_with($url, 'https://commons.wikimedia.org/w/api.php') => Http::response($imageinfo),
            str_starts_with($url, 'https://upload.wikimedia.org/') => Http::response(file_get_contents(base_path('tests/Fixtures/images/landscape.jpg')), 200, ['Content-Type' => 'image/jpeg']),
            default => Http::response('unexpected', 500),
        };
    });
}

it('credits a Commons author from Attribution when Artist is empty', function (): void {
    fakeWikimediaMetadata(fn (array $meta): array => [...$meta, 'Artist' => ['value' => ''], 'Attribution' => ['value' => 'Photo by <b>Jane Doe</b>']]);
    $museum = museum();

    app(WikimediaPicturesImporter::class)->import();

    expect($museum->refresh()->mainPhoto->credit)->toBe('Photo by Jane Doe, CC BY-SA 2.0, via Wikimedia Commons');
    Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'Attribution'));
});

it('skips a CC BY picture that names no author', function (): void {
    fakeWikimediaMetadata(function (array $meta): array {
        unset($meta['Artist']);

        return $meta;
    });
    $museum = museum();

    $result = app(WikimediaPicturesImporter::class)->import();

    expect($result->created)->toBe(0)
        ->and($result->warnings)->toBe(['Skipped File:MOAB glide bomb.jpg for Air Force Armament Museum: it names no author to credit (CC BY-SA 2.0).'])
        ->and($museum->refresh()->main_media_id)->toBeNull();
    Http::assertNotSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://upload.wikimedia.org/'));
});

it('stores a public domain picture that names no author', function (): void {
    fakeWikimediaMetadata(fn (array $meta): array => [...$meta, 'Artist' => ['value' => ''], 'LicenseShortName' => ['value' => 'Public domain']]);
    $museum = museum();

    app(WikimediaPicturesImporter::class)->import();

    expect($museum->refresh()->mainPhoto->credit)->toBe('Public domain, via Wikimedia Commons');
});
