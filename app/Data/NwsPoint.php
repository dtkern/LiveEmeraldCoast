<?php

declare(strict_types=1);

namespace App\Data;

/**
 * What NWS says about a coordinate: its forecast office and grid cell, its
 * forecast zone (e.g. FLZ206) and where its observation stations are listed.
 */
final readonly class NwsPoint
{
    public function __construct(
        public string $office,
        public int $gridX,
        public int $gridY,
        public string $zone,
        public string $stationsUrl,
    ) {}
}
