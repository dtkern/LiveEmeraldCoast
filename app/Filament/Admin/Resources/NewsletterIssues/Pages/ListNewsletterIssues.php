<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\NewsletterIssues\Pages;

use App\Actions\NewsletterIssue\OpenIssueAction;
use App\Filament\Admin\Resources\NewsletterIssues\NewsletterIssueResource;
use App\Services\Newsletter\NewsletterWeek;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

final class ListNewsletterIssues extends ListRecords
{
    protected static string $resource = NewsletterIssueResource::class;

    protected function getHeaderActions(): array
    {
        $today = CarbonImmutable::now((string) config('lec.display_timezone'))->toDateString();

        return [
            Action::make('plan')
                ->label('Plan a week')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->modalHeading('Plan a week')
                ->modalDescription('Open a coming Thursday\'s issue to write a note or pin a place before it builds.')
                ->modalSubmitActionLabel('Open the issue')
                ->schema([
                    DatePicker::make('sends_on')->label('Thursday')->required()->native(false)
                        ->minDate($today)
                        ->rules(['date', 'after:'.$today, fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            if (! is_string($value) || ! CarbonImmutable::parse($value)->isThursday()) {
                                $fail('Choose a Thursday.');
                            }
                        }]),
                ])
                ->action(function (array $data, OpenIssueAction $open): void {
                    $issue = $open->execute(NewsletterWeek::forDate(CarbonImmutable::parse((string) $data['sends_on'])));

                    $this->redirect(NewsletterIssueResource::getUrl('edit', ['record' => $issue]));
                }),
        ];
    }
}
