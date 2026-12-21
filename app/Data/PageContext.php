<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Area;
use App\Models\Beach;
use App\Models\Town;
use App\Services\Location\CurrentTown;
use Illuminate\Database\Eloquent\Model;

/**
 * Where a page is being shown: the town, area and beach its live sections read.
 */
final readonly class PageContext
{
    public function __construct(
        public ?Town $town,
        public ?Area $area,
        public bool $isPreview = false,
        public bool $sponsored = false,
        public ?Beach $beach = null,
    ) {}

    /**
     * The same place, for sponsored content (outbound links get `nofollow sponsored`).
     */
    public function sponsoredBy(?string $sponsor): self
    {
        return new self($this->town, $this->area, $this->isPreview, filled($sponsor), $this->beach);
    }

    /**
     * A beach subject: that beach, its town and the town's first area; a
     * town subject: that town and its first area; an area subject: that
     * area; none: the visitor's town (CurrentTown) and its first area.
     */
    public static function forRequest(?Model $subject = null, bool $isPreview = false): self
    {
        if ($subject instanceof Beach) {
            return new self($subject->town, $subject->town->areas->first(), $isPreview, beach: $subject);
        }

        if ($subject instanceof Area) {
            return new self(null, $subject, $isPreview);
        }

        $town = $subject instanceof Town ? $subject : app(CurrentTown::class)->town();

        return new self($town, $town?->areas->first(), $isPreview);
    }
}
