<?php

declare(strict_types=1);

use App\Enums\ImportSource;
use App\Jobs\RunImportJob;
use Illuminate\Support\Facades\Schedule;

/*
 * One queued import per outside source, on the cron in config/lec/sources.php,
 * read in coast time.
 */
foreach (ImportSource::cases() as $source) {
    if (! $source->isEnabled()) {
        continue;
    }

    Schedule::job(new RunImportJob($source))
        ->cron($source->schedule())
        ->timezone((string) config('lec.display_timezone'))
        ->name('import:'.$source->value)
        ->withoutOverlapping();
}

/*
 * The newsletter's clock: each minute it builds, sends, catches up or skips
 * the coming issue when that is due (App\Orchestrators\NewsletterTick).
 */
Schedule::command('lec:newsletter:run')
    ->everyMinute()
    ->withoutOverlapping();
