<?php

declare(strict_types=1);

use App\Support\Slug;
use Illuminate\Support\Facades\Route;

it('reserves every public folder and every fixed first segment of a route', function (): void {
    $reserved = (array) config('lec.reserved_slugs');
    $missing = [];

    foreach (scandir(public_path()) ?: [] as $entry) {
        if (preg_match(Slug::PATTERN, $entry) === 1 && ! in_array($entry, $reserved, true)) {
            $missing[] = "public/{$entry}";
        }
    }

    foreach (Route::getRoutes() as $route) {
        // Livewire's prefix carries a build hash (livewire-01cdd852): reserved as `livewire`.
        $first = (string) preg_replace('/^livewire-[0-9a-f]+$/', 'livewire', explode('/', trim($route->uri(), '/'))[0]);

        if ($first !== '' && ! str_starts_with($first, '{') && ! in_array($first, $reserved, true)) {
            $missing[] = "route {$route->uri()}";
        }
    }

    expect(array_values(array_unique($missing)))->toBe([]);
});
