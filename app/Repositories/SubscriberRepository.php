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
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Subscriber
    {
        return Subscriber::query()->create($attributes);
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
     * @param  list<int>  $areaIds
     */
    public function syncExtraAreas(Subscriber $subscriber, array $areaIds): void
    {
        $subscriber->extraAreas()->sync($areaIds);
        $subscriber->unsetRelation('extraAreas');
    }
}
