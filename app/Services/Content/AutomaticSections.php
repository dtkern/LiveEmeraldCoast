<?php

declare(strict_types=1);

namespace App\Services\Content;

use App\Models\Area;
use App\Models\Beach;
use App\Models\Town;

/**
 * The sections every town, area and beach page shows after the owner's intro
 * content. Later plans append theirs (conditions, events, beaches, places)
 * from a service provider; lower positions come first, equal positions keep
 * the order they were added in.
 */
final class AutomaticSections
{
    private const int DEFAULT_POSITION = 50;

    /** @var list<array{type: string, variant: string, data: array<string, mixed>, position: int}> */
    private array $town = [];

    /** @var list<array{type: string, variant: string, data: array<string, mixed>, position: int}> */
    private array $area = [];

    /** @var list<array{type: string, variant: string, data: array<string, mixed>, position: int}> */
    private array $beach = [];

    public function __construct()
    {
        $this->appendForTown('towns_in_area', 'chips', [], self::DEFAULT_POSITION);
        $this->appendForArea('towns_in_area', 'list', [], self::DEFAULT_POSITION);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function appendForTown(string $type, string $variant, array $data = [], int $position = 100): void
    {
        $this->town[] = ['type' => $type, 'variant' => $variant, 'data' => $data, 'position' => $position];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function appendForArea(string $type, string $variant, array $data = [], int $position = 100): void
    {
        $this->area[] = ['type' => $type, 'variant' => $variant, 'data' => $data, 'position' => $position];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function appendForBeach(string $type, string $variant, array $data = [], int $position = 100): void
    {
        $this->beach[] = ['type' => $type, 'variant' => $variant, 'data' => $data, 'position' => $position];
    }

    /**
     * @return list<array{type: string, variant: string, data: array<string, mixed>}>
     */
    public function forBeach(Beach $beach): array
    {
        return self::ordered($this->beach);
    }

    /**
     * @return list<array{type: string, variant: string, data: array<string, mixed>}>
     */
    public function forTown(Town $town): array
    {
        return self::ordered($this->town);
    }

    /**
     * @return list<array{type: string, variant: string, data: array<string, mixed>}>
     */
    public function forArea(Area $area): array
    {
        return self::ordered($this->area);
    }

    /**
     * @param  list<array{type: string, variant: string, data: array<string, mixed>, position: int}>  $sections
     * @return list<array{type: string, variant: string, data: array<string, mixed>}>
     */
    private static function ordered(array $sections): array
    {
        usort($sections, fn (array $a, array $b): int => $a['position'] <=> $b['position']);

        return array_map(fn (array $section): array => [
            'type' => $section['type'],
            'variant' => $section['variant'],
            'data' => $section['data'],
        ], $sections);
    }
}
