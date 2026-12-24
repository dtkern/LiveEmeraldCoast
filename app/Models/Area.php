<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\AreaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * An area of interest (newsletter edition, area page): a group of towns.
 * Areas overlap: a town can belong to several.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string|null $description
 * @property int $position
 * @property int|null $newsletter_beach_id the beach of the newsletter's weekend outlook (null: the first with weather data)
 * @property-read Collection<int, Town> $towns
 * @property-read Beach|null $newsletterBeach
 */
#[Fillable(['slug', 'name', 'description', 'position', 'newsletter_beach_id'])]
final class Area extends Model
{
    /** @use HasFactory<AreaFactory> */
    use HasFactory;

    /**
     * @return BelongsToMany<Town, $this>
     */
    public function towns(): BelongsToMany
    {
        return $this->belongsToMany(Town::class);
    }

    /**
     * @return BelongsTo<Beach, $this>
     */
    public function newsletterBeach(): BelongsTo
    {
        return $this->belongsTo(Beach::class, 'newsletter_beach_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'newsletter_beach_id' => 'integer',
        ];
    }
}
