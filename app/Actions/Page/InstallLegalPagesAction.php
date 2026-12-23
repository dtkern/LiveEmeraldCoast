<?php

declare(strict_types=1);

namespace App\Actions\Page;

use App\Repositories\PageRepository;
use App\Services\Settings\Settings;

/**
 * Creates the privacy policy, the terms of use and the affiliate disclosure
 * as published pages with one text section from `resources/legal`, filling
 * in the contact address (`site.contact_email`, else the mail sender) and
 * the site name. A page whose address exists is never touched, so the
 * owner's edits, renames and unpublishing stay. Returns how many it created.
 */
final readonly class InstallLegalPagesAction
{
    /** @var array<string, string> slug => title */
    public const array PAGES = [
        'privacy' => 'Privacy policy',
        'terms' => 'Terms of use',
        'affiliate-disclosure' => 'Affiliate disclosure',
    ];

    public function __construct(
        private PageRepository $pages,
        private SavePageAction $savePage,
        private PublishPageAction $publishPage,
        private Settings $settings,
    ) {}

    public function execute(): int
    {
        $created = 0;

        foreach (self::PAGES as $slug => $title) {
            if ($this->pages->slugIsTaken($slug)) {
                continue;
            }

            $page = $this->savePage->execute(null, [
                'kind' => 'custom',
                'title' => $title,
                'slug' => $slug,
                'sections' => [['type' => 'rich_text', 'variant' => 'default', 'data' => ['html' => $this->text($slug), 'anchor' => null]]],
            ]);
            $this->publishPage->execute($page);
            $created++;
        }

        return $created;
    }

    private function text(string $slug): string
    {
        $email = $this->settings->get('site.contact_email');
        $email = is_string($email) && $email !== '' ? $email : (string) config('mail.from.address');

        return strtr((string) file_get_contents(resource_path("legal/{$slug}.html")), [
            '{contact_email}' => e($email),
            '{site_name}' => e((string) $this->settings->get('site.name')),
        ]);
    }
}
