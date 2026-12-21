<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\ImportSource;
use RuntimeException;

/**
 * An outside source answered in a way the import cannot use.
 */
final class SourceException extends RuntimeException
{
    public static function badResponse(ImportSource $source, string $detail): self
    {
        return new self("{$source->label()}: {$detail}");
    }
}
