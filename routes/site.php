<?php

declare(strict_types=1);

use App\Http\Controllers\Site\ActivityIndexController;
use App\Http\Controllers\Site\ActivityPageController;
use App\Http\Controllers\Site\AreaPageController;
use App\Http\Controllers\Site\BeachIndexController;
use App\Http\Controllers\Site\BeachPageController;
use App\Http\Controllers\Site\BlogController;
use App\Http\Controllers\Site\ChooseTownController;
use App\Http\Controllers\Site\EventIndexController;
use App\Http\Controllers\Site\EventPageController;
use App\Http\Controllers\Site\NewsletterController;
use App\Http\Controllers\Site\NewsletterPreviewController;
use App\Http\Controllers\Site\NewsletterTrackingController;
use App\Http\Controllers\Site\PageController;
use App\Http\Controllers\Site\PlaceIndexController;
use App\Http\Controllers\Site\PlacePageController;
use App\Http\Controllers\Site\PlaceReportController;
use App\Http\Controllers\Site\SeoFilesController;
use App\Http\Controllers\Site\SesReportController;
use App\Http\Controllers\Site\TownPageController;
use App\Http\Controllers\Site\TownWeekendController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/*
|--------------------------------------------------------------------------
| The public site
|--------------------------------------------------------------------------
|
| Loaded with the `web` middleware. The owner's pages answer at /{slug}:
| that catch-all route is registered last, and its slugs may not use the
| addresses of `lec.reserved_slugs`.
|
*/

Route::get('/', [PageController::class, 'home'])->name('home');
Route::get('/sitemap.xml', [SeoFilesController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SeoFilesController::class, 'robots'])->name('robots');
Route::post('/town', ChooseTownController::class)->name('town.choose');

Route::get('/towns/{slug}', TownPageController::class)->where('slug', '[a-z0-9-]+')->name('towns.show');
Route::get('/towns/{slug}/this-weekend', TownWeekendController::class)->where('slug', '[a-z0-9-]+')->name('towns.weekend');
Route::get('/areas', [AreaPageController::class, 'index'])->name('areas.index');
Route::get('/areas/{slug}', [AreaPageController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('areas.show');
Route::get('/beaches', BeachIndexController::class)->name('beaches.index');
Route::get('/beaches/{slug}', BeachPageController::class)->where('slug', '[a-z0-9-]+')->name('beaches.show');
Route::get('/events', EventIndexController::class)->name('events.index');
Route::get('/events/{slug}', EventPageController::class)->where('slug', '[a-z0-9-]+')->name('events.show');
Route::get('/eat', PlaceIndexController::class)->defaults('category', 'eat')->name('places.eat');
Route::get('/stay', PlaceIndexController::class)->defaults('category', 'stay')->name('places.stay');
Route::get('/places/{slug}', PlacePageController::class)->where('slug', '[a-z0-9-]+')->name('places.show');
Route::post('/places/{slug}/report', PlaceReportController::class)->where('slug', '[a-z0-9-]+')->middleware('throttle:place-reports')->name('places.report');
Route::get('/things-to-do', ActivityIndexController::class)->name('activities.index');
Route::get('/things-to-do/{slug}', ActivityPageController::class)->where('slug', '[a-z0-9-]+')->name('activities.show');

Route::get('/newsletter', [NewsletterController::class, 'show'])->name('newsletter.show');
Route::post('/newsletter', [NewsletterController::class, 'store'])->middleware('throttle:5,1')->name('newsletter.store');
Route::get('/newsletter/confirm/{subscriber}', [NewsletterController::class, 'confirm'])->middleware('signed')->name('newsletter.confirm');
Route::post('/newsletter/confirm/{subscriber}', [NewsletterController::class, 'confirmStore'])->middleware('signed')->name('newsletter.confirm.store');
Route::get('/newsletter/unsubscribe/{subscriber}', [NewsletterController::class, 'unsubscribe'])->middleware('signed')->name('newsletter.unsubscribe');
Route::post('/newsletter/unsubscribe/{subscriber}', [NewsletterController::class, 'unsubscribeStore'])->middleware('signed')->name('newsletter.unsubscribe.store');
Route::get('/newsletter/areas/{subscriber}', [NewsletterController::class, 'areas'])->middleware('signed:relative')->name('newsletter.areas');
Route::post('/newsletter/areas/{subscriber}', [NewsletterController::class, 'areasStore'])->middleware('signed:relative')->name('newsletter.areas.store');
// Machine traffic: mailbox image proxies fetch the open picture for every
// reader, and Amazon SNS posts SES's reports (no session, so no CSRF token;
// its signature is checked instead). These answer without a session or
// cookies, so they write nothing but what they record.
Route::withoutMiddleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class])->group(function (): void {
    Route::get('/newsletter/o/{token}.gif', [NewsletterTrackingController::class, 'open'])->where('token', '[A-Za-z0-9]{1,64}')->name('newsletter.open');
    Route::get('/newsletter/c/{token}', [NewsletterTrackingController::class, 'click'])->where('token', '[A-Za-z0-9]{1,64}')->middleware('signed:relative')->name('newsletter.click');
    // SNS posts one report per mail from a few addresses: at SES's 14 a second
    // that's over 840 a minute, and a report lost to a 429 may be a complaint.
    Route::post('/newsletter/ses', SesReportController::class)->middleware('throttle:6000,1')->name('newsletter.ses');
});

Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/category/{slug}', [BlogController::class, 'category'])->where('slug', '[a-z0-9-]+')->name('blog.category');
Route::get('/blog/{slug}', [BlogController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('blog.show');

Route::get('/preview/posts/{post}', [BlogController::class, 'preview'])
    ->middleware('signed')
    ->name('posts.preview');

Route::get('/preview/pages/{page}', [PageController::class, 'preview'])
    ->middleware('signed')
    ->name('pages.preview');

Route::get('/preview/newsletter/{issue}', NewsletterPreviewController::class)
    ->middleware('signed')
    ->name('newsletter.preview');

Route::get('/{slug}', [PageController::class, 'custom'])
    ->where('slug', '[a-z0-9-]+')
    ->name('pages.show');
