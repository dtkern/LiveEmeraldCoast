<?php

declare(strict_types=1);

use App\Actions\GalleryPhoto\ApprovePhotoAction;
use App\Actions\GalleryPhoto\RejectPhotoAction;
use App\Actions\GalleryPhoto\RemovePhotoAction;
use App\Actions\GalleryPhoto\SetMainPhotoAction;
use App\Enums\ReviewStatus;
use App\Events\SiteContentChanged;
use App\Filament\Admin\Resources\GalleryPhotos\GalleryPhotoResource;
use App\Filament\Admin\Resources\GalleryPhotos\Pages\ListGalleryPhotos;
use App\Filament\Admin\Resources\Members\Pages\ListMembers;
use App\Models\Beach;
use App\Models\GalleryPhoto;
use App\Models\Town;
use App\Models\User;
use App\Notifications\SubmissionReviewed;
use App\Services\Seo\SeoMetaBuilder;
use Database\Seeders\AreaSeeder;
use Database\Seeders\BeachSeeder;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(fn () => $this->seed([AreaSeeder::class, BeachSeeder::class]));

it('puts approved photos in the gallery and can make one the main photo', function (): void {
    Notification::fake();
    $photo = GalleryPhoto::factory()->onBeach('navarre-beach')->pending()->create(['caption' => 'Sunset at the pier']);
    $this->actingAs(User::factory()->owner()->create());
    Livewire::test(ListGalleryPhotos::class)->callTableAction('approve', $photo);
    Notification::assertSentTo($photo->user, SubmissionReviewed::class, fn (SubmissionReviewed $n): bool => $n->approved && $n->kind === 'photo'
        && $n->title === 'Navarre Beach' && $n->url === route('beaches.show', 'navarre-beach'));
    $this->get('/beaches/navarre-beach')->assertSee('Sunset at the pier')->assertSee('Photo: '.$photo->media->credit)->assertDontSee('data-main-photo', false);
    Livewire::test(ListGalleryPhotos::class, ['activeTab' => 'approved'])->callTableAction('makeMain', $photo)
        ->assertNotified('This is now the main photo of Navarre Beach.');
    $this->get('/beaches/navarre-beach')->assertSee('data-main-photo', false)->assertSee('src="'.$photo->media->url(960).'"', false);
    expect(app(SeoMetaBuilder::class)->forBeach(Beach::where('slug', 'navarre-beach')->first(), null)->ogImage->url)->toBe($photo->media->url(1600));
    app(RemovePhotoAction::class)->execute($photo->fresh());
    expect(Beach::where('slug', 'navarre-beach')->value('main_media_id'))->toBeNull()
        ->and($photo->fresh()->review_status)->toBe(ReviewStatus::Removed);
    $this->get('/beaches/navarre-beach')->assertDontSee('Sunset at the pier');
});

it('declines a photo with a note to the member', function (): void {
    Notification::fake();
    $photo = GalleryPhoto::factory()->onTown('destin')->pending()->create();
    $this->actingAs(User::factory()->owner()->create());
    Livewire::test(ListGalleryPhotos::class)->callTableAction('reject', $photo, ['note' => 'Too blurry.']);
    expect($photo->fresh())->review_status->toBe(ReviewStatus::Rejected)->review_note->toBe('Too blurry.')->reviewed_at->not->toBeNull();
    Notification::assertSentTo($photo->user, SubmissionReviewed::class, fn (SubmissionReviewed $n): bool => ! $n->approved && $n->note === 'Too blurry.' && $n->title === 'Destin');
    expect(fn () => app(RejectPhotoAction::class)->execute($photo, str_repeat('a', 501)))->toThrow(ValidationException::class);
});

it('makes only an approved photo the main photo and refreshes the site', function (): void {
    EventFacade::fake([SiteContentChanged::class]);
    $pending = GalleryPhoto::factory()->onTown('destin')->pending()->create();
    expect(fn () => app(SetMainPhotoAction::class)->execute($pending))->toThrow(ValidationException::class);
    $this->actingAs(User::factory()->owner()->create());
    Livewire::test(ListGalleryPhotos::class)->assertTableActionHidden('makeMain', $pending)->assertTableActionVisible('approve', $pending);
    $approved = app(ApprovePhotoAction::class)->execute($pending);
    app(SetMainPhotoAction::class)->execute($approved);
    $destin = Town::where('slug', 'destin')->first();
    expect($destin->main_media_id)->toBe($approved->media_id)
        ->and(app(SeoMetaBuilder::class)->forTown($destin, null)->ogImage->url)->toBe($approved->media->url(1600));
    EventFacade::assertDispatched(SiteContentChanged::class);
    $this->get('/towns/destin')->assertSee('data-main-photo', false)->assertSee('Photo: '.$approved->media->credit);
});

it('sorts photos into tabs and counts the waiting ones', function (): void {
    $pending = GalleryPhoto::factory()->onTown('destin')->pending()->create();
    $approved = GalleryPhoto::factory()->onTown('destin')->create();
    $removed = GalleryPhoto::factory()->onTown('destin')->create(['review_status' => ReviewStatus::Removed]);
    $declined = GalleryPhoto::factory()->onTown('destin')->create(['review_status' => ReviewStatus::Rejected]);
    $this->actingAs(User::factory()->owner()->create());
    Livewire::test(ListGalleryPhotos::class)->assertCanSeeTableRecords([$pending])->assertCanNotSeeTableRecords([$approved, $removed, $declined])
        ->assertTableColumnStateSet('place', 'Destin', $pending);
    Livewire::test(ListGalleryPhotos::class, ['activeTab' => 'approved'])->assertCanSeeTableRecords([$approved])->assertCanNotSeeTableRecords([$pending]);
    Livewire::test(ListGalleryPhotos::class, ['activeTab' => 'rejected'])->assertCanSeeTableRecords([$declined]);
    Livewire::test(ListGalleryPhotos::class, ['activeTab' => 'removed'])->assertCanSeeTableRecords([$removed]);
    expect(GalleryPhotoResource::getNavigationBadge())->toBe('1')->and(GalleryPhotoResource::getNavigationLabel())->toBe('Member photos');
    $this->get('/admin/gallery-photos')->assertOk();
});

it('counts each member\'s photos in the members list', function (): void {
    $member = User::factory()->create();
    GalleryPhoto::factory()->onTown('destin')->for($member)->count(3)->create();
    $this->actingAs(User::factory()->owner()->create());
    Livewire::test(ListMembers::class)->assertTableColumnStateSet('gallery_photos_count', 3, $member);
});
