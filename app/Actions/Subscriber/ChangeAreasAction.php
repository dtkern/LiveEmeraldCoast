<?php

declare(strict_types=1);

namespace App\Actions\Subscriber;

use App\Enums\SubscriberStatus;
use App\Models\Subscriber;
use App\Repositories\AreaRepository;
use App\Repositories\SubscriberRepository;
use Illuminate\Support\Facades\Validator;

/**
 * Changes which areas a subscriber's issue covers: the home area and the
 * extra ones (unknown ids and the home area dropped, as at signup). Only a
 * subscribed address can change them; for any other this changes nothing.
 */
final readonly class ChangeAreasAction
{
    public function __construct(
        private SubscriberRepository $subscribers,
        private AreaRepository $areas,
    ) {}

    /**
     * @param  list<int>  $extraAreaIds
     */
    public function execute(Subscriber $subscriber, int $homeAreaId, array $extraAreaIds): Subscriber
    {
        if ($subscriber->status !== SubscriberStatus::Confirmed) {
            return $subscriber;
        }

        Validator::make(['home_area_id' => $homeAreaId], [
            'home_area_id' => ['required', 'integer', 'exists:areas,id'],
        ], [
            'home_area_id.exists' => 'Choose your area.',
        ])->validate();

        $extra = array_values(array_diff($this->areas->existingIds(array_values(array_unique($extraAreaIds))), [$homeAreaId]));

        $this->subscribers->update($subscriber, ['home_area_id' => $homeAreaId]);
        $this->subscribers->syncExtraAreas($subscriber, $extra);

        return $subscriber->refresh();
    }
}
