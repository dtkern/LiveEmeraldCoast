<?php

declare(strict_types=1);

namespace App\Filament\Account\Resources\MyPlaces\Pages;

use App\Actions\PlaceClaim\ClaimPlaceAction;
use App\Filament\Account\Resources\MyPlaces\MyPlaceResource;
use App\Models\Place;
use App\Models\User;
use App\Repositories\PlaceRepository;
use App\Support\ValidationErrors;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;

/**
 * "Claim this page" for a listed place (`/account/places/claim/{slug}`):
 * the member's role and a business phone or email the editor can check.
 * Saves through ClaimPlaceAction.
 *
 * @property-read Schema $form
 */
final class ClaimPlace extends Page
{
    protected static string $resource = MyPlaceResource::class;

    public Place $business;

    /** @var array<string, mixed> */
    public array $data = [];

    public function mount(string $place): void
    {
        $found = app(PlaceRepository::class)->findListedBySlug($place);

        abort_if($found === null, 404);

        $this->business = $found;
        $this->form->fill();
    }

    public function getTitle(): string
    {
        return "Manage {$this->business->name}";
    }

    public function getSubheading(): string
    {
        return "Tell us how you're connected to {$this->business->name}. Once we've checked, you can keep its hours, phone, website, description and photo up to date.";
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components(MyPlaceResource::claimFields());
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('claim')
                ->footer([
                    Actions::make([Action::make('claim')->label('Send my request')->submit('claim')])->key('form-actions'),
                ]),
        ]);
    }

    public function claim(): void
    {
        $data = $this->form->getState();
        /** @var User $member */
        $member = auth()->user();

        try {
            app(ClaimPlaceAction::class)->execute($member, $this->business, (string) ($data['role'] ?? ''), (string) ($data['contact'] ?? ''));
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }

        Notification::make()->success()->title("Thanks! We'll check and email you.")->send();

        $this->redirect(MyPlaceResource::getUrl('index'));
    }
}
