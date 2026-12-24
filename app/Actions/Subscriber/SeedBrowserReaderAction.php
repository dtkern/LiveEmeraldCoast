<?php

declare(strict_types=1);

namespace App\Actions\Subscriber;

use App\Console\Commands\BrowserSeedCommand;
use App\Enums\SubscriberStatus;
use App\Models\Area;
use App\Models\Subscriber;
use App\Repositories\SubscriberRepository;

/**
 * The browser suite's newsletter reader: a confirmed address with this home
 * area and these extra areas, created or reset. Only `lec:browser:seed`
 * runs it.
 *
 * @see BrowserSeedCommand
 */
final readonly class SeedBrowserReaderAction
{
    public function __construct(private SubscriberRepository $subscribers) {}

    /**
     * @param  list<Area>  $extras
     */
    public function execute(string $email, Area $home, array $extras): Subscriber
    {
        $values = [
            'home_area_id' => $home->id,
            'status' => SubscriberStatus::Confirmed,
            'confirmed_at' => now(),
            'unsubscribed_at' => null,
            'suppressed_at' => null,
            'suppressed_reason' => null,
            'soft_bounce_count' => 0,
            'source' => 'e2e',
        ];

        $reader = $this->subscribers->createOrFirst($email, $values);
        $reader = $this->subscribers->update($reader, [...$values, 'confirmed_at' => $reader->confirmed_at ?? now()]);
        $this->subscribers->syncExtraAreas($reader, array_map(fn (Area $area): int => $area->id, $extras));

        return $reader;
    }
}
