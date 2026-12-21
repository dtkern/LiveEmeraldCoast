<?php

declare(strict_types=1);

use App\Enums\ImportSource;
use Illuminate\Console\Scheduling\Schedule;

it('schedules every source in coast time', function (): void {
    $events = collect(app(Schedule::class)->events())->filter(fn ($e): bool => str_starts_with((string) $e->description, 'import:'))->keyBy('description');

    expect($events)->toHaveCount(count(ImportSource::cases()))
        ->and($events['import:nws_alerts']->expression)->toBe('*/10 * * * *')
        ->and($events['import:fdep_access']->expression)->toBe('30 4 * * 1')
        ->and($events['import:fdep_access']->timezone)->toBe('America/Chicago');
});
