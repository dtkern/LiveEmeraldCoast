<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Media;

/**
 * The picture to show for a place, activity, town or beach: a library
 * picture or a partner's picture URL, with the credit line it needs.
 */
final readonly class ResolvedPicture
{
    public function __construct(
        public ?Media $media,
        public ?string $url,
        public ?string $credit,
        public ?string $creditUrl,
    ) {}

    public static function ofMedia(Media $media): self
    {
        return new self($media, null, $media->requiresCredit() ? $media->credit : null, $media->requiresCredit() ? $media->credit_url : null);
    }
}
