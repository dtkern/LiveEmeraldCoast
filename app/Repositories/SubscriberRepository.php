<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\SubscriberStatus;
use App\Models\Subscriber;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reads and writes of newsletter subscribers and their extra areas.
 */
final class SubscriberRepository
{
    public function findByEmail(string $email): ?Subscriber
    {
        return Subscriber::query()->where('email', $email)->first();
    }

    /**
     * @return Builder<Subscriber>
     */
    public function query(): Builder
    {
        return Subscriber::query();
    }

    public function countConfirmed(): int
    {
        return Subscriber::query()->where('status', SubscriberStatus::Confirmed)->count();
    }

    /**
     * The next subscribed ids after the given one, in id order: one batch of
     * a send.
     *
     * @return list<int>
     */
    public function confirmedIdsAfter(int $afterId, int $limit): array
    {
        return array_values(array_map(intval(...), Subscriber::query()
            ->where('status', SubscriberStatus::Confirmed)
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->all()));
    }

    public function findWithAreas(int $id): ?Subscriber
    {
        return Subscriber::query()->with(['homeArea', 'extraAreas'])->find($id);
    }

    /**
     * Creates the address, or returns the row another request created first
     * (the unique email key decides; `wasRecentlyCreated` tells which).
     *
     * @param  array<string, mixed>  $values
     */
    public function createOrFirst(string $email, array $values): Subscriber
    {
        return Subscriber::query()->createOrFirst(['email' => $email], $values);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Subscriber $subscriber, array $attributes): Subscriber
    {
        $subscriber->update($attributes);

        return $subscriber;
    }

    /**
     * Adds one soft bounce in the database itself (two reports at once both
     * count) and returns the new count.
     */
    public function addSoftBounce(Subscriber $subscriber): int
    {
        Subscriber::query()->whereKey($subscriber->id)->increment('soft_bounce_count');
        $count = (int) Subscriber::query()->whereKey($subscriber->id)->value('soft_bounce_count');
        $subscriber->setRawAttributes([...$subscriber->getAttributes(), 'soft_bounce_count' => $count], true);

        return $count;
    }

    /**
     * @param  list<int>  $areaIds
     */
    public function syncExtraAreas(Subscriber $subscriber, array $areaIds): void
    {
        $subscriber->extraAreas()->sync($areaIds);
        $subscriber->unsetRelation('extraAreas');
    }
}
