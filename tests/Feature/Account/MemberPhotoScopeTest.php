<?php

declare(strict_types=1);

use App\Actions\GalleryPhoto\RemovePhotoAction;
use App\Enums\ReviewStatus;
use App\Filament\Account\Resources\Photos\Pages\ListPhotos;
use App\Models\GalleryPhoto;
use App\Models\User;
use Database\Seeders\AreaSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(AreaSeeder::class);
    Filament::setCurrentPanel(Filament::getPanel('account'));
});

it('keeps each member to their own photos', function (): void {
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $hers = GalleryPhoto::factory()->onTown('destin')->for($alice)->create();
    $his = GalleryPhoto::factory()->onTown('destin')->for($bob)->pending()->create(['caption' => 'Harbor at dawn']);
    $this->actingAs($bob);
    Livewire::test(ListPhotos::class)->assertCanSeeTableRecords([$his])->assertCanNotSeeTableRecords([$hers])
        ->assertTableColumnFormattedStateSet('review_status', 'Waiting for review', $his)
        ->assertTableColumnStateSet('place', 'Destin', $his);
    expect(fn () => app(RemovePhotoAction::class)->execute($hers, $bob))->toThrow(AuthorizationException::class)
        ->and($hers->fresh()->review_status)->toBe(ReviewStatus::Approved);
    $this->get('/account/photos')->assertOk()->assertSee('My photos');
});

it('lets a member remove their own photo', function (): void {
    $member = User::factory()->create();
    $photo = GalleryPhoto::factory()->onTown('destin')->for($member)->create(['caption' => 'Harbor at dawn']);
    $this->actingAs($member);
    Livewire::test(ListPhotos::class)->callTableAction('remove', $photo);
    expect($photo->fresh()->review_status)->toBe(ReviewStatus::Removed);
    $this->get('/towns/destin')->assertDontSee('Harbor at dawn');
    Livewire::test(ListPhotos::class)->assertTableActionHidden('remove', $photo->fresh());
});
