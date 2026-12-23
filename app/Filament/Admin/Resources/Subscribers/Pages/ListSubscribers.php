<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Subscribers\Pages;

use App\Filament\Admin\Resources\Subscribers\SubscriberResource;
use App\Repositories\SubscriberRepository;
use Filament\Resources\Pages\ListRecords;

final class ListSubscribers extends ListRecords
{
    protected static string $resource = SubscriberResource::class;

    public function getSubheading(): string
    {
        $count = app(SubscriberRepository::class)->countConfirmed();

        return $count === 1 ? '1 confirmed subscriber' : "{$count} confirmed subscribers";
    }
}
