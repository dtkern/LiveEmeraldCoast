<?php

declare(strict_types=1);

namespace App\Services\Content;

use App\Contracts\LiveSection;

/**
 * The live section types, registered in AppServiceProvider::boot() (later
 * plans add theirs).
 */
final class LiveSectionRegistry
{
    /** @var array<string, LiveSection> */
    private array $sections = [];

    public function register(LiveSection $section): void
    {
        $this->sections[$section->type()] = $section;
    }

    /**
     * @return array<string, LiveSection> by type, in registration order
     */
    public function all(): array
    {
        return $this->sections;
    }

    public function find(string $type): ?LiveSection
    {
        return $this->sections[$type] ?? null;
    }
}
