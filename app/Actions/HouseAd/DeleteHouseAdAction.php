<?php

declare(strict_types=1);

namespace App\Actions\HouseAd;

use App\Events\SiteContentChanged;
use App\Models\HouseAd;
use App\Repositories\HouseAdRepository;

final readonly class DeleteHouseAdAction
{
    public function __construct(private HouseAdRepository $ads) {}

    public function execute(HouseAd $ad): void
    {
        $this->ads->delete($ad);

        SiteContentChanged::dispatch();
    }
}
