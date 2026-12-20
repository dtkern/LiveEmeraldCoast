<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Validation\ValidationException;

/**
 * Moves the errors of an Action's ValidationException under a form's state
 * path (`slug` → `data.slug`), so Filament shows them on the right field.
 */
final class ValidationErrors
{
    public static function prefixed(ValidationException $exception, string $prefix): ValidationException
    {
        $errors = [];

        foreach ($exception->errors() as $key => $messages) {
            $errors["{$prefix}.{$key}"] = $messages;
        }

        return ValidationException::withMessages($errors);
    }
}
