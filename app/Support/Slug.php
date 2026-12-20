<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The shape of every address segment the owner types: lowercase words joined
 * by single hyphens.
 */
final class Slug
{
    public const string PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public const string MESSAGE = 'Use lowercase letters, numbers and single hyphens only.';
}
