<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\NewsletterIssue\BuildIssueAction;
use App\Repositories\NewsletterIssueRepository;
use App\Services\Newsletter\NewsletterWeek;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * `lec:newsletter:build`: builds (or rebuilds) the coming Thursday's issue,
 * or the given week's. Running it twice gives the same issue.
 */
#[Signature('lec:newsletter:build {--week= : The Thursday (YYYY-MM-DD); default: the coming one}')]
#[Description('Build a week\'s newsletter issue')]
final class NewsletterBuildCommand extends Command
{
    public function handle(BuildIssueAction $build, NewsletterIssueRepository $issues): int
    {
        try {
            $week = self::week($this->option('week'));
            $issue = $build->execute($week);
        } catch (InvalidArgumentException|DomainException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Built the issue for Thursday, {$week->sendsOn()->format('F j')}: {$issues->areaRows($issue)->count()} areas.");

        return self::SUCCESS;
    }

    /**
     * The week of the --week option, or the coming one.
     */
    public static function week(mixed $option): NewsletterWeek
    {
        if (! is_string($option) || $option === '') {
            return NewsletterWeek::upcoming(CarbonImmutable::now());
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $option) !== 1) {
            throw new InvalidArgumentException('Give the week as its Thursday, YYYY-MM-DD.');
        }

        return NewsletterWeek::forDate(CarbonImmutable::parse($option));
    }
}
