<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Members\Pages;

use App\Filament\Admin\Resources\Members\MemberResource;
use Filament\Resources\Pages\ListRecords;

final class ListMembers extends ListRecords
{
    protected static string $resource = MemberResource::class;
}
