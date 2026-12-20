<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Page\OpenIntroPageAction;
use App\Actions\Page\PublishPageAction;
use App\Actions\Page\SavePageAction;
use App\Actions\Page\UnpublishPageAction;
use App\Actions\Post\PublishPostAction;
use App\Actions\Post\SavePostAction;
use App\Actions\PostCategory\SavePostCategoryAction;
use App\Actions\User\CreateOwnerAction;
use App\Enums\MediaSource;
use App\Models\Media;
use App\Models\Page;
use App\Models\Post;
use App\Repositories\MediaRepository;
use App\Repositories\PageRepository;
use App\Repositories\PostCategoryRepository;
use App\Repositories\TownRepository;
use App\Services\Content\SectionRegistry;
use App\Services\Media\MediaUploader;
use Database\Seeders\AreaSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

/**
 * `lec:browser:seed`: the content the Playwright suite expects, reset to the
 * same state on every run (the admin spec edits a page). Never in production.
 */
#[Signature('lec:browser:seed')]
#[Description('Seed the content of the browser suite (not in production)')]
final class BrowserSeedCommand extends Command
{
    public const string OWNER_EMAIL = 'owner@e2e.test';

    public const string OWNER_PASSWORD = 'e2e-password-123';

    private const string FIXTURES = 'tests/Fixtures/images';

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
    ): int {
        if (app()->isProduction()) {
            $this->error('lec:browser:seed writes test content: never in production.');

            return self::FAILURE;
        }

        if (! is_link(public_path('storage')) && ! app()->runningUnitTests()) {
            Artisan::call('storage:link');
        }

        $this->callSilently('db:seed', ['--class' => AreaSeeder::class, '--force' => true]);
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

        $this->info('Browser suite content is ready. Owner: '.self::OWNER_EMAIL);

        return self::SUCCESS;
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
