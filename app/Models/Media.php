<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MediaSource;
use Database\Factories\MediaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * A picture in the library: an upright WebP original on the `public` disk
 * plus narrower variants, with its alt text and credit.
 *
 * @property int $id
 * @property string $uuid
 * @property string $path
 * @property array<int, string> $variants width => path
 * @property int $width
 * @property int $height
 * @property string|null $alt
 * @property MediaSource $source
 * @property string|null $license
 * @property string|null $credit
 * @property string|null $credit_url
 */
#[Fillable(['uuid', 'path', 'variants', 'width', 'height', 'alt', 'source', 'license', 'credit', 'credit_url'])]
final class Media extends Model
{
    /** @use HasFactory<MediaFactory> */
    use HasFactory;

    public const string DISK = 'public';

    /**
     * The URL of the smallest variant at least $width wide, else the original.
     */
    public function url(?int $width = null): string
    {
        $path = $this->path;

        if ($width !== null) {
            $widths = array_keys($this->variants);
            sort($widths);

            foreach ($widths as $variantWidth) {
                if ($variantWidth >= $width) {
                    $path = $this->variants[$variantWidth];

                    break;
                }
            }
        }

        return Storage::disk(self::DISK)->url($path);
    }

    /**
     * Every variant and the original, as a `srcset` value.
     */
    public function srcset(): string
    {
        $candidates = [];
        $widths = array_keys($this->variants);
        sort($widths);

        foreach ($widths as $width) {
            $candidates[] = Storage::disk(self::DISK)->url($this->variants[$width])." {$width}w";
        }

        $candidates[] = Storage::disk(self::DISK)->url($this->path)." {$this->width}w";

        return implode(', ', $candidates);
    }

    /**
     * Whether the picture shows a credit line: it has one and is not the owner's.
     */
    public function requiresCredit(): bool
    {
        return filled($this->credit) && $this->source !== MediaSource::OwnerUpload;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'variants' => 'array',
            'width' => 'integer',
            'height' => 'integer',
            'source' => MediaSource::class,
        ];
    }
}
