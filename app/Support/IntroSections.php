<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Page;

/**
 * The public part of an intro page: nothing unless it is published; a first
 * `hero` section apart (it replaces the automatic hero), the rest in order.
 */
final class IntroSections
{
    /**
     * @return array{hero: array<string, mixed>|null, rest: list<array<string, mixed>>}
     */
    public static function of(?Page $intro): array
    {
        if ($intro === null || ! $intro->isPublished()) {
            return ['hero' => null, 'rest' => []];
        }

        $sections = $intro->sections ?? [];
        $hero = ($sections[0]['type'] ?? null) === 'hero' ? array_shift($sections) : null;

        return ['hero' => $hero, 'rest' => $sections];
    }
}
