<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Data\LaunchCheckResult;
use App\Enums\LaunchCheckLevel;
use App\Services\Launch\LaunchCheck;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * `lec:launch:check`: one line per launch check, then the count of
 * blocking problems and of things to look at; fails while anything blocks.
 */
#[Signature('lec:launch:check')]
#[Description('List what still blocks the launch, and what to look at')]
final class LaunchCheckCommand extends Command
{
    public function handle(LaunchCheck $check): int
    {
        $results = $check->run();

        foreach ($results as $result) {
            $this->line($result->level->icon().' '.$result->label.($result->detail === null ? '' : ' — '.$result->detail));
        }

        $count = fn (LaunchCheckLevel $level): int => count(array_filter($results, fn (LaunchCheckResult $result): bool => $result->level === $level));
        $blocking = $count(LaunchCheckLevel::Fail);

        $this->newLine();
        $this->line("{$blocking} blocking, {$count(LaunchCheckLevel::Warn)} to look at.");

        return $blocking > 0 ? self::FAILURE : self::SUCCESS;
    }
}
