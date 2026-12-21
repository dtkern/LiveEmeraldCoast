<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ImportRunStatus;
use App\Enums\ImportSource;
use Carbon\CarbonImmutable;
use Database\Factories\ImportRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One run of one outside data source, with what it changed or why it failed.
 *
 * @property int $id
 * @property ImportSource $source
 * @property ImportRunStatus $status
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $finished_at
 * @property int $created
 * @property int $updated
 * @property int $hidden
 * @property int $unchanged
 * @property list<string>|null $warnings
 * @property string|null $error
 */
#[Fillable(['source', 'status', 'started_at', 'finished_at', 'created', 'updated', 'hidden', 'unchanged', 'warnings', 'error'])]
final class ImportRun extends Model
{
    /** @use HasFactory<ImportRunFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => ImportSource::class,
            'status' => ImportRunStatus::class,
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'created' => 'integer',
            'updated' => 'integer',
            'hidden' => 'integer',
            'unchanged' => 'integer',
            'warnings' => 'array',
        ];
    }
}
