<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Orchestrators\SendIssueOrchestrator;
use App\Repositories\NewsletterIssueRepository;
use DomainException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * `lec:newsletter:send`: starts sending a Ready issue now, by hand. The
 * scheduler sends on its own at the send time; this is for the owner.
 */
#[Signature('lec:newsletter:send {--week= : The Thursday (YYYY-MM-DD); default: the coming one}')]
#[Description('Start sending a week\'s newsletter issue now')]
final class NewsletterSendCommand extends Command
{
    public function handle(NewsletterIssueRepository $issues, SendIssueOrchestrator $send): int
    {
        try {
            $week = NewsletterBuildCommand::week($this->option('week'));
            $issue = $issues->findBySendsOn($week->sendsOn());

            if ($issue === null) {
                $this->error("There is no issue for Thursday, {$week->sendsOn()->format('F j')}. Build it first.");

                return self::FAILURE;
            }

            $send->start($issue);
        } catch (InvalidArgumentException|DomainException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Started sending the issue for Thursday, {$week->sendsOn()->format('F j')}.");

        return self::SUCCESS;
    }
}
