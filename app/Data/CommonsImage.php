<?php

declare(strict_types=1);

namespace App\Data;

/**
 * A Wikimedia Commons file as the pictures import needs it: its 1600 px
 * thumbnail, its description page, its license's short name and its
 * author as plain text.
 */
final readonly class CommonsImage
{
    public function __construct(
        public string $file,
        public string $thumbUrl,
        public string $pageUrl,
        public string $license,
        public string $artist,
    ) {}
}
