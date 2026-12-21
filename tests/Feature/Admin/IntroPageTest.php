<?php

declare(strict_types=1);

use App\Actions\Page\OpenIntroPageAction;
use App\Enums\PageKind;
use App\Enums\PublishStatus;
use App\Filament\Admin\Resources\Areas\Pages\EditArea;
use App\Filament\Admin\Resources\Beaches\Pages\EditBeach;
use App\Filament\Admin\Resources\Pages\PageResource;
use App\Filament\Admin\Resources\Pages\Pages\EditPage;
use App\Filament\Admin\Resources\Towns\Pages\EditTown;
use App\Models\Area;
use App\Models\Beach;
use App\Models\Page;
use App\Models\Town;
use App\Models\User;
use Database\Seeders\AreaSeeder;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(AreaSeeder::class);
    $this->actingAs(User::factory()->owner()->create());
    $this->town = Town::where('slug', 'destin')->firstOrFail();
});

it('creates a draft intro page once per subject', function (): void {
    $page = app(OpenIntroPageAction::class)->execute($this->town);

    expect($page->kind)->toBe(PageKind::Intro)
        ->and($page->status)->toBe(PublishStatus::Draft)
        ->and($page->title)->toBe('Destin')
        ->and($page->sections)->toBe([])
        ->and($page->subject->is($this->town))->toBeTrue()
        ->and(app(OpenIntroPageAction::class)->execute($this->town)->is($page))->toBeTrue()
        ->and(Page::count())->toBe(1);
});

it('opens the intro page of a town from its edit screen', function (): void {
    Livewire::test(EditTown::class, ['record' => $this->town->getRouteKey()])
        ->callAction('editPageContent')
        ->assertRedirect(PageResource::getUrl('edit', ['record' => Page::sole()]));
});

it('opens the intro page of an area from its edit screen', function (): void {
    $area = Area::where('slug', 'navarre')->firstOrFail();

    Livewire::test(EditArea::class, ['record' => $area->getRouteKey()])
        ->callAction('editPageContent')
        ->assertRedirect(PageResource::getUrl('edit', ['record' => Page::sole()]));

    expect(Page::sole()->subject->is($area))->toBeTrue();
});

it('opens the intro page of a beach from its edit screen', function (): void {
    $beach = Beach::factory()->create(['name' => 'Opal Beach']);

    Livewire::test(EditBeach::class, ['record' => $beach->getRouteKey()])
        ->callAction('editPageContent')
        ->assertRedirect(PageResource::getUrl('edit', ['record' => Page::sole()]));

    expect(Page::sole()->subject->is($beach))->toBeTrue()
        ->and(Page::sole()->title)->toBe('Opal Beach');
});

it('previews a beach intro page with the beach\'s share card', function (): void {
    $beach = Beach::factory()->create(['name' => 'Opal Beach']);
    $page = app(OpenIntroPageAction::class)->execute($beach);

    Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
        ->assertOk()
        ->assertSee('Opal Beach beach conditions and access');
});

it('edits an intro page without an address or menu fields', function (): void {
    $page = app(OpenIntroPageAction::class)->execute($this->town);

    Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
        ->assertOk()
        ->assertFormFieldHidden('slug')
        ->assertFormFieldHidden('show_in_nav')
        ->fillForm(['seo_title' => 'Destin, the luckiest fishing village'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($page->refresh()->seo_title)->toBe('Destin, the luckiest fishing village')
        ->and($page->slug)->toBeNull();
});

it('only opens intro pages of towns, areas and beaches', function (): void {
    app(OpenIntroPageAction::class)->execute(User::factory()->create());
})->throws(InvalidArgumentException::class);
