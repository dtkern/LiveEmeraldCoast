<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Orchestrators\NewsletterTick;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * `lec:newsletter:run`: the newsletter's minute tick (build Wednesday, send
 * Thursday, catch up, skip). The scheduler runs it every minute.
 */
#[Signature('lec:newsletter:run')]
#[Description('Build, send or skip the coming newsletter issue when it is due')]
final class NewsletterRunCommand extends Command
{
    public function handle(NewsletterTick $tick): int
    {
        $tick->run(CarbonImmutable::now());

        return self::SUCCESS;
    }
}
