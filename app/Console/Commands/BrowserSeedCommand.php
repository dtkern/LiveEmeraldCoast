<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Activity\SeedBrowserActivitiesAction;
use App\Actions\Beach\SeedBrowserConditionsAction;
use App\Actions\BeachAccessPoint\SaveAccessPointAction;
use App\Actions\Event\SeedBrowserEventsAction;
use App\Actions\GalleryPhoto\SeedBrowserPhotoAction;
use App\Actions\HouseAd\SeedBrowserHouseAdsAction;
use App\Actions\NewsletterIssue\SeedBrowserIssueAction;
use App\Actions\Page\InstallLegalPagesAction;
use App\Actions\Page\OpenIntroPageAction;
use App\Actions\Page\PublishPageAction;
use App\Actions\Page\SavePageAction;
use App\Actions\Page\UnpublishPageAction;
use App\Actions\Place\SeedBrowserPlacesAction;
use App\Actions\Post\PublishPostAction;
use App\Actions\Post\SavePostAction;
use App\Actions\PostCategory\SavePostCategoryAction;
use App\Actions\Subscriber\SeedBrowserReaderAction;
use App\Actions\User\CreateOwnerAction;
use App\Actions\User\SeedBrowserMemberAction;
use App\Enums\MediaSource;
use App\Models\Beach;
use App\Models\BeachAccessPoint;
use App\Models\Media;
use App\Models\Page;
use App\Models\Post;
use App\Repositories\AreaRepository;
use App\Repositories\BeachRepository;
use App\Repositories\MediaRepository;
use App\Repositories\PageRepository;
use App\Repositories\PostCategoryRepository;
use App\Repositories\TownRepository;
use App\Services\Content\SectionRegistry;
use App\Services\Media\MediaUploader;
use Database\Seeders\AreaSeeder;
use Database\Seeders\BeachSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * `lec:browser:seed`: the content the Playwright suite expects, reset to the
 * same state on every run (the admin spec edits a page). Only in the local
 * and testing environments.
 */
#[Signature('lec:browser:seed')]
#[Description('Seed the content of the browser suite (local and testing only)')]
final class BrowserSeedCommand extends Command
{
    public const string OWNER_EMAIL = 'owner@e2e.test';

    public const string OWNER_PASSWORD = 'e2e-password-123';

    public const string MEMBER_EMAIL = 'member@e2e.test';

    public const string MEMBER_PASSWORD = 'e2e-password-123';

    public const string MEMBER_NAME = 'E2E Member';

    public const string READER_EMAIL = 'e2e-reader@example.test';

    /** The reader's signed "change your areas" path, under storage/, for Playwright (it reads /work/storage/…). */
    public const string AREAS_PATH_FILE = 'app/e2e/newsletter-areas-path.txt';

    private const string FIXTURES = 'tests/Fixtures/images';

    public const string BEACH = 'navarre-beach';

    /**
     * Navarre Beach's six browser-suite access points: one numbered, one with parking.
     *
     * @var list<array<string, mixed>>
     */
    private const array ACCESS_POINTS = [
        ['name' => 'E2E Navarre Pier access', 'access_number' => '18', 'latitude' => 30.3772, 'longitude' => -86.8768],
        ['name' => 'E2E Navarre Park access', 'has_parking' => true, 'parking_spaces' => 36, 'latitude' => 30.3774, 'longitude' => -86.8808],
        ['name' => 'E2E Gulf Boulevard access 1', 'latitude' => 30.3776, 'longitude' => -86.8848],
        ['name' => 'E2E Gulf Boulevard access 2', 'latitude' => 30.3778, 'longitude' => -86.8888],
        ['name' => 'E2E Gulf Boulevard access 3', 'latitude' => 30.3780, 'longitude' => -86.8928],
        ['name' => 'E2E Gulf Boulevard access 4', 'latitude' => 30.3782, 'longitude' => -86.8968],
    ];

    public function handle(
        SectionRegistry $registry,
        PageRepository $pages,
        SavePageAction $savePage,
        PublishPageAction $publishPage,
        UnpublishPageAction $unpublishPage,
        OpenIntroPageAction $openIntro,
        TownRepository $towns,
        SavePostAction $savePost,
        PublishPostAction $publishPost,
        SavePostCategoryAction $saveCategory,
        PostCategoryRepository $categories,
        CreateOwnerAction $createOwner,
        BeachRepository $beaches,
        SaveAccessPointAction $saveAccessPoint,
        SeedBrowserConditionsAction $seedConditions,
        SeedBrowserMemberAction $seedMember,
        SeedBrowserEventsAction $seedEvents,
        SeedBrowserPhotoAction $seedPhoto,
        SeedBrowserPlacesAction $seedPlaces,
        SeedBrowserActivitiesAction $seedActivities,
        SeedBrowserHouseAdsAction $seedHouseAds,
        InstallLegalPagesAction $installLegalPages,
        AreaRepository $areas,
        SeedBrowserReaderAction $seedReader,
        SeedBrowserIssueAction $seedIssue,
    ): int {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('lec:browser:seed writes test content: only in local or testing, never in production.');

            return self::FAILURE;
        }

        if (! is_link(public_path('storage')) && ! app()->runningUnitTests()) {
            Artisan::call('storage:link');
        }

        $this->callSilently('db:seed', ['--class' => AreaSeeder::class, '--force' => true]);
        $this->callSilently('db:seed', ['--class' => BeachSeeder::class, '--force' => true]);
        $createOwner->execute(self::OWNER_EMAIL, 'E2E owner', self::OWNER_PASSWORD);

        $landscape = $this->media('E2E landscape over the Gulf', 'landscape.jpg');
        $second = $this->media('E2E second picture', 'rotated-exif-6.jpg');

        $home = $pages->home();
        $home = $savePage->execute($home, [
            ...($home === null ? ['kind' => 'home'] : []),
            'title' => 'Home',
            'sections' => $this->everySection($registry, $landscape, $second),
        ]);
        $publishPage->execute($home);

        $publishPage->execute($this->page($savePage, 'e2e-page', 'E2E page', '<p>A page the browser suite reads.</p>', $landscape));

        $adminPage = $this->page($savePage, 'e2e-admin-page', 'E2E admin page', '<p>The admin spec renames and publishes this page.</p>', $landscape);
        if ($adminPage->isPublished()) {
            $unpublishPage->execute($adminPage);
        }

        $destin = $towns->findBySlug('destin');
        if ($destin !== null) {
            $intro = $openIntro->execute($destin);
            $savePage->execute($intro, ['sections' => [
                ['type' => 'rich_text', 'variant' => 'default', 'data' => ['html' => '<p>E2E intro for Destin: the luckiest fishing village.</p>', 'anchor' => null]],
            ]]);
            $publishPage->execute($intro);
        }

        $member = $seedMember->execute(self::MEMBER_EMAIL, self::MEMBER_NAME, self::MEMBER_PASSWORD);
        $seedEvents->execute($member);
        $seedPlaces->execute($member);
        $seedActivities->execute();

        $navarre = $beaches->findBySlug(self::BEACH);
        if ($navarre instanceof Beach) {
            $this->beach($navarre, $saveAccessPoint, $seedConditions, $openIntro, $savePage, $publishPage);
            $seedPhoto->execute($member, $navarre);
        }

        $seedHouseAds->execute($landscape);
        $installLegalPages->execute();

        $category = $categories->findBySlug('e2e-guides') ?? $saveCategory->execute(null, ['name' => 'E2E guides', 'slug' => 'e2e-guides']);
        $post = Post::query()->where('slug', 'e2e-post')->first();
        $post = $savePost->execute($post, [
            'title' => 'E2E post: ten quiet beaches',
            'slug' => 'e2e-post',
            'excerpt' => 'A post the browser suite reads.',
            'body_html' => '<h2>Why quiet beaches</h2><p>Fewer crowds, more shells.</p>',
            'cover_media_id' => $landscape->id,
            'post_category_id' => $category->id,
            'published_at' => now()->subDay()->toDateTimeString(),
        ]);
        $publishPost->execute($post);

        $this->newsletter($areas, $seedReader, $seedIssue);

        $this->info('Browser suite content is ready. Owner: '.self::OWNER_EMAIL.', member: '.self::MEMBER_EMAIL);

        return self::SUCCESS;
    }

    /**
     * The newsletter reader (Destin plus Pensacola), the coming issue with a
     * note, and the reader's signed areas path in a file Playwright reads.
     */
    private function newsletter(AreaRepository $areas, SeedBrowserReaderAction $seedReader, SeedBrowserIssueAction $seedIssue): void
    {
        $destin = $areas->findBySlug('destin');
        $pensacola = $areas->findBySlug('pensacola');

        if ($destin === null || $pensacola === null) {
            return;
        }

        $reader = $seedReader->execute(self::READER_EMAIL, $destin, [$pensacola]);
        $seedIssue->execute();

        $file = storage_path(self::AREAS_PATH_FILE);
        File::ensureDirectoryExists(dirname($file));
        File::put($file, URL::signedRoute('newsletter.areas', ['subscriber' => $reader->id], absolute: false));
    }

    /**
     * Navarre Beach: its six access points (reset to their seed values),
     * its published intro page and fresh readings.
     */
    private function beach(Beach $beach, SaveAccessPointAction $saveAccessPoint, SeedBrowserConditionsAction $seedConditions, OpenIntroPageAction $openIntro, SavePageAction $savePage, PublishPageAction $publishPage): void
    {
        foreach (self::ACCESS_POINTS as $point) {
            $existing = BeachAccessPoint::query()->where('beach_id', $beach->id)->where('name', $point['name'])->first();

            $saveAccessPoint->execute($existing, [
                'access_number' => null, 'has_parking' => null, 'parking_spaces' => null,
                ...$point,
                'beach_id' => $beach->id,
                'county' => $beach->county->value,
                'is_visible' => true,
            ]);
        }

        $seedConditions->execute($beach);

        $intro = $openIntro->execute($beach);
        $savePage->execute($intro, ['sections' => [
            ['type' => 'hero', 'variant' => 'full_bleed', 'data' => ['headline' => 'E2E Navarre Beach: the quiet one', 'subheadline' => null, 'image_media_id' => null, 'cta_label' => null, 'cta_url' => null]],
            ['type' => 'rich_text', 'variant' => 'default', 'data' => ['html' => '<p>E2E intro for Navarre Beach: quiet sand and a long pier.</p>', 'anchor' => null]],
        ]]);
        $publishPage->execute($intro);
    }

    private function media(string $alt, string $file): Media
    {
        $existing = app(MediaRepository::class)->findByAlt($alt);

        if ($existing !== null && Storage::disk(Media::DISK)->exists($existing->path)) {
            return $existing;
        }

        $existing?->delete();

        return app(MediaUploader::class)->store(
            (string) file_get_contents(base_path(self::FIXTURES.'/'.$file)),
            MediaSource::OwnerUpload,
            $alt,
        );
    }

    private function page(SavePageAction $savePage, string $slug, string $title, string $html, Media $media): Page
    {
        $page = Page::query()->where('slug', $slug)->first();

        return $savePage->execute($page, [
            ...($page === null ? ['kind' => 'custom'] : []),
            'title' => $title,
            'slug' => $slug,
            'sections' => [
                ['type' => 'hero', 'variant' => 'split', 'data' => ['headline' => $title, 'subheadline' => null, 'image_media_id' => $media->id, 'cta_label' => null, 'cta_url' => null]],
                ['type' => 'rich_text', 'variant' => 'default', 'data' => ['html' => $html, 'anchor' => null]],
            ],
        ]);
    }

    /**
     * One section of every type and variant, with pictures where they take one.
     *
     * @return list<array{type: string, variant: string, data: array<string, mixed>}>
     */
    private function everySection(SectionRegistry $registry, Media $first, Media $second): array
    {
        $sections = [];

        foreach ($registry->all() as $definition) {
            foreach ($definition->variants as $variant) {
                $data = $definition->sampleData;

                if ($definition->type === 'hero') {
                    $data['headline'] = 'E2E home: '.$variant;
                    $data['image_media_id'] = $first->id;
                }

                if ($definition->type === 'image_gallery') {
                    $data['media_ids'] = [$first->id, $second->id];
                }

                if ($definition->type === 'link_cards' && is_array($data['items'] ?? null)) {
                    $data['items'] = array_map(fn (array $item): array => [...$item, 'image_media_id' => $first->id], $data['items']);
                }

                $sections[] = ['type' => $definition->type, 'variant' => $variant, 'data' => $data];
            }
        }

        return $sections;
    }
}
