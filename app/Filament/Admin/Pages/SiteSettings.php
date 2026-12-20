<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Actions\Setting\SaveSettingsAction;
use App\Services\Settings\Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Site settings: name, contact, SEO defaults and social profiles. Saves
 * through SaveSettingsAction.
 *
 * @property-read Schema $form
 */
final class SiteSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $navigationLabel = 'Settings';

    protected static ?string $title = 'Site settings';

    protected static ?string $slug = 'site-settings';

    protected static ?int $navigationSort = 90;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public function mount(Settings $settings): void
    {
        $this->form->fill(Arr::undot($settings->all()));
    }

    public function form(Schema $schema): Schema
    {
        $social = [];

        foreach (['facebook' => 'Facebook', 'instagram' => 'Instagram', 'x' => 'X (Twitter)', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'pinterest' => 'Pinterest', 'linkedin' => 'LinkedIn'] as $key => $label) {
            $social[] = TextInput::make("social.{$key}")->label($label)->url()->maxLength(255)->placeholder('https://');
        }

        return $schema->statePath('data')->components([
            Section::make('Site')->columns(2)->schema([
                TextInput::make('site.name')->label('Site name')->required()->maxLength(80),
                TextInput::make('site.contact_email')->label('Contact email')->email()->maxLength(255),
                TextInput::make('site.default_town_slug')->label('Default town (address)')->required()->maxLength(140)
                    ->helperText('The town visitors see before they pick their own.'),
            ]),
            Section::make('SEO defaults')->columns(2)->schema([
                TextInput::make('seo.title_suffix')->label('Title suffix')->maxLength(40)
                    ->helperText('Added after every page title, e.g. " | LiveEmeraldCoast".'),
                TextInput::make('seo.default_og_media_id')->label('Default share image (media ID)')->numeric(),
                Toggle::make('seo.noindex_all')->label('Hide the whole site from search engines')
                    ->helperText('Use while the site is being prepared.'),
            ]),
            Section::make('Social profiles')->columns(2)->schema($social),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label('Save settings')->submit('save'),
                    ])->key('form-actions'),
                ]),
        ]);
    }

    public function save(SaveSettingsAction $saveSettings, Settings $settings): void
    {
        /** @var array<string, mixed> $state */
        $state = $this->form->getState();
        $values = array_intersect_key(Arr::dot($state), Settings::defaults());

        try {
            $saveSettings->execute($values);
        } catch (ValidationException $exception) {
            $errors = [];

            foreach ($exception->errors() as $key => $messages) {
                $errors["data.{$key}"] = $messages;
            }

            throw ValidationException::withMessages($errors);
        }

        $this->form->fill(Arr::undot($settings->all()));

        Notification::make()->success()->title('Settings saved.')->send();
    }
}
