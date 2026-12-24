<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Actions\Setting\SaveSettingsAction;
use App\Enums\ActivityCategory;
use App\Enums\AffiliateProgram;
use App\Enums\PlaceCategory;
use App\Filament\Forms\MediaPicker;
use App\Repositories\TownRepository;
use App\Services\Settings\Settings;
use App\Support\ValidationErrors;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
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

        $affiliates = [];

        foreach (AffiliateProgram::cases() as $program) {
            $affiliates[] = TextInput::make("{$program->settingKey()}.pattern")->label("{$program->label()} link")
                ->maxLength(2000)->placeholder('https://')
                ->helperText("Paste a link from {$program->label()}'s link tool and put {query} where the search text goes. {lat} and {lng} are also filled in.");
            $affiliates[] = Toggle::make("{$program->settingKey()}.on")->label("Show {$program->label()} links");
        }

        $pictures = [];

        foreach ([...PlaceCategory::cases(), ...ActivityCategory::cases()] as $category) {
            $pictures[] = MediaPicker::make("pictures.category.{$category->value}")->label($category->label());
        }

        return $schema->statePath('data')->components([
            Section::make('Site')->columns(2)->schema([
                TextInput::make('site.name')->label('Site name')->required()->maxLength(80),
                TextInput::make('site.contact_email')->label('Contact email')->email()->maxLength(255),
                Select::make('site.default_town_slug')->label('Default town')->required()
                    ->options(fn (): array => self::defaultTownOptions())
                    ->helperText('The town visitors see before they pick their own.'),
            ]),
            Section::make('SEO defaults')->columns(2)->schema([
                TextInput::make('seo.title_suffix')->label('Title suffix')->maxLength(40)
                    ->helperText('Added after every page title, e.g. " | LiveEmeraldCoast".'),
                MediaPicker::make('seo.default_og_media_id')->label('Default share image')
                    ->helperText('Used when a page has no image of its own. 1200 × 630 works best.'),
                Toggle::make('seo.noindex_all')->label('Hide the whole site from search engines')
                    ->helperText('Use while the site is being prepared.'),
            ]),
            Section::make('Social profiles')->columns(2)->schema($social),
            Section::make('Affiliate programs')->columns(2)
                ->description('Booking buttons on places to stay (Booking.com, Expedia) and a tours link on things to do (GetYourGuide). Each stays hidden until it is switched on.')
                ->schema($affiliates),
            Section::make('Google Places')->columns(2)
                ->description('Google\'s "open now" and rating on place pages that have a Google place ID. Each page view is a paid call: it stops for the month at the cap.')
                ->schema([
                    Toggle::make('google_places.on')->label('Show Google\'s hours and rating')
                        ->helperText('Needs LEC_GOOGLE_PLACES_KEY on the server.'),
                    TextInput::make('google_places.monthly_cap')->label('Calls a month')->integer()->minValue(0)->maxValue(1000000)
                        ->helperText('0 shows nothing.'),
                ]),
            Section::make('Category pictures')->columns(3)
                ->description('Shown on a place or activity with no picture of its own: one for each kind of place and each kind of activity.')
                ->schema($pictures),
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
            throw ValidationErrors::prefixed($exception, 'data');
        }

        $this->form->fill(Arr::undot($settings->all()));

        Notification::make()->success()->title('Settings saved.')->send();
    }

    /**
     * The visible towns by address, plus the one set now if it is not among
     * them (so an older choice still saves until the owner picks another).
     *
     * @return array<string, string>
     */
    private static function defaultTownOptions(): array
    {
        $options = app(TownRepository::class)->allVisible()->pluck('name', 'slug')->all();
        $current = app(Settings::class)->get('site.default_town_slug');

        if (is_string($current) && $current !== '' && ! array_key_exists($current, $options)) {
            $options[$current] = $current;
        }

        return $options;
    }
}
