<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Events\Pages;

use App\Enums\ReviewStatus;
use App\Filament\Admin\Resources\Events\EventResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

final class ListEvents extends ListRecords
{
    protected static string $resource = EventResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New event')];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'upcoming' => Tab::make('Upcoming')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('ends_at', '>=', now())),
            'review' => Tab::make('Waiting for review')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('review_status', ReviewStatus::Pending)),
            'duplicates' => Tab::make('Duplicates')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNotNull('duplicate_of_id')),
            'past' => Tab::make('Past')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('ends_at', '<', now())),
        ];
    }
}
