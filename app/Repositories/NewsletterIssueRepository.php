<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\DeliveryStatus;
use App\Enums\IssueStatus;
use App\Models\NewsletterIssue;
use App\Models\NewsletterIssueArea;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class NewsletterIssueRepository
{
    /**
     * The dashboard's list: coming weeks first (soonest first), then past
     * ones (newest first), each with its delivery counts.
     *
     * @return Builder<NewsletterIssue>
     */
    public function listQuery(): Builder
    {
        $today = CarbonImmutable::now((string) config('lec.display_timezone'))->toDateString();

        return NewsletterIssue::query()
            ->withCount([
                'deliveries as sent_count' => fn (Builder $query) => $query->whereNotNull('sent_at'),
                'deliveries as opened_count' => fn (Builder $query) => $query->whereNotNull('opened_at'),
                'deliveries as clicked_count' => fn (Builder $query) => $query->whereHas('clicks'),
                'deliveries as unsubscribed_count' => fn (Builder $query) => $query->whereNotNull('unsubscribed_at'),
                'deliveries as bounced_count' => fn (Builder $query) => $query->where('status', DeliveryStatus::Bounced),
            ])
            ->orderByRaw('CASE WHEN sends_on >= ? THEN 0 ELSE 1 END', [$today])
            ->orderByRaw('CASE WHEN sends_on >= ? THEN DATEDIFF(sends_on, ?) ELSE DATEDIFF(?, sends_on) END', [$today, $today, $today]);
    }

    public function find(int $id): ?NewsletterIssue
    {
        return NewsletterIssue::query()->find($id);
    }

    /**
     * Moves the issue to new values only if it is still in one of the given
     * states (one UPDATE, so two callers can't both win). Returns whether it
     * moved; the model is refreshed either way.
     *
     * @param  list<IssueStatus>  $from
     * @param  array<string, mixed>  $attributes
     */
    public function transition(NewsletterIssue $issue, array $from, array $attributes): bool
    {
        $moved = NewsletterIssue::query()
            ->whereKey($issue->id)
            ->whereIn('status', array_map(fn (IssueStatus $status): string => $status->value, $from))
            ->update([...$attributes, 'updated_at' => now()]) === 1;

        $issue->refresh();

        return $moved;
    }

    /**
     * The issue's row, re-read and locked until the transaction ends.
     */
    public function lockForUpdate(NewsletterIssue $issue): NewsletterIssue
    {
        return NewsletterIssue::query()->whereKey($issue->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * The issue whose sending finished last, at or before the given time.
     */
    public function latestSentBefore(CarbonImmutable $before): ?NewsletterIssue
    {
        return NewsletterIssue::query()
            ->where('status', IssueStatus::Sent)
            ->where('sent_at', '<=', $before)
            ->orderByDesc('sent_at')
            ->first();
    }

    /**
     * Issues still marked sending that sent no copy since the given moment
     * (and started before it).
     *
     * @return Collection<int, NewsletterIssue>
     */
    public function stalledSending(CarbonImmutable $since): Collection
    {
        return NewsletterIssue::query()
            ->where('status', IssueStatus::Sending)
            ->where('send_started_at', '<', $since)
            ->whereDoesntHave('deliveries', fn ($query) => $query->where('sent_at', '>=', $since))
            ->get();
    }

    public function findBySendsOn(CarbonImmutable $sendsOn): ?NewsletterIssue
    {
        return NewsletterIssue::query()->whereDate('sends_on', $sendsOn->toDateString())->first();
    }

    /**
     * The week's issue, created as a draft when there is none (two callers
     * racing end on the same row).
     */
    public function firstOrCreate(CarbonImmutable $sendsOn): NewsletterIssue
    {
        return $this->findBySendsOn($sendsOn) ?? NewsletterIssue::query()->createOrFirst(
            ['sends_on' => $sendsOn->toDateString()],
            ['status' => IssueStatus::Draft],
        );
    }

    /**
     * Makes sure the issue has one row per area, keeping the rows it has.
     *
     * @param  list<int>  $areaIds
     */
    public function ensureAreaRows(NewsletterIssue $issue, array $areaIds): void
    {
        foreach ($areaIds as $areaId) {
            NewsletterIssueArea::query()->firstOrCreate(
                ['newsletter_issue_id' => $issue->id, 'area_id' => $areaId],
                ['event_ids' => [], 'place_ids' => []],
            );
        }
    }

    /**
     * The issue's area rows, with their area, in the areas' order.
     *
     * @return Collection<int, NewsletterIssueArea>
     */
    public function areaRows(NewsletterIssue $issue): Collection
    {
        return NewsletterIssueArea::query()
            ->where('newsletter_issue_id', $issue->id)
            ->join('areas', 'areas.id', '=', 'newsletter_issue_areas.area_id')
            ->orderBy('areas.position')
            ->orderBy('areas.id')
            ->select('newsletter_issue_areas.*')
            ->with('area')
            ->get();
    }

    public function areaRow(NewsletterIssue $issue, int $areaId): ?NewsletterIssueArea
    {
        return NewsletterIssueArea::query()->where('newsletter_issue_id', $issue->id)->where('area_id', $areaId)->first();
    }

    /**
     * An area's rows in the last sent issues before this week, newest first,
     * leaving out one issue.
     *
     * @return Collection<int, NewsletterIssueArea>
     */
    public function recentSentRows(int $areaId, CarbonImmutable $before, ?int $exceptIssueId, int $issues): Collection
    {
        return NewsletterIssueArea::query()
            ->where('area_id', $areaId)
            ->whereHas('issue', fn (Builder $issue): Builder => $issue
                ->where('status', IssueStatus::Sent)
                ->whereDate('sends_on', '<', $before->toDateString())
                ->when($exceptIssueId !== null, fn (Builder $query): Builder => $query->whereKeyNot($exceptIssueId)))
            ->join('newsletter_issues', 'newsletter_issues.id', '=', 'newsletter_issue_areas.newsletter_issue_id')
            ->orderByDesc('newsletter_issues.sends_on')
            ->select('newsletter_issue_areas.*')
            ->limit($issues)
            ->get();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(NewsletterIssue $issue, array $attributes): NewsletterIssue
    {
        $issue->update($attributes);

        return $issue;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateArea(NewsletterIssueArea $row, array $attributes): NewsletterIssueArea
    {
        $row->update($attributes);

        return $row;
    }
}
