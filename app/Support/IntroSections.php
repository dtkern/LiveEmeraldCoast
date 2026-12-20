<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Page;

/**
 * The public part of an intro page: nothing unless it is published; a first
 * `hero` section apart (it replaces the automatic hero), the rest in order,
 * and its sponsor, labeled on the page.
 */
final class IntroSections
{
    /**
     * @return array{hero: array<string, mixed>|null, rest: list<array<string, mixed>>, sponsored_by: string|null}
     */
    public static function of(?Page $intro): array
    {
        if ($intro === null || ! $intro->isPublished()) {
            return ['hero' => null, 'rest' => [], 'sponsored_by' => null];
        }

        $sections = $intro->sections ?? [];
        $hero = ($sections[0]['type'] ?? null) === 'hero' ? array_shift($sections) : null;

        return ['hero' => $hero, 'rest' => $sections, 'sponsored_by' => filled($intro->sponsored_by) ? $intro->sponsored_by : null];
    }
}
