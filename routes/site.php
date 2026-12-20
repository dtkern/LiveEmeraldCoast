<?php

declare(strict_types=1);

use App\Http\Controllers\Site\ChooseTownController;
use App\Http\Controllers\Site\PageController;
use Illuminate\Support\Facades\Route;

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
Route::post('/town', ChooseTownController::class)->name('town.choose');

Route::get('/preview/pages/{page}', [PageController::class, 'preview'])
    ->middleware('signed')
    ->name('pages.preview');

Route::get('/{slug}', [PageController::class, 'custom'])
    ->where('slug', '[a-z0-9-]+')
    ->name('pages.show');
