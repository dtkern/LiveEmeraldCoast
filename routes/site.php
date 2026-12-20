<?php

declare(strict_types=1);

use App\Http\Controllers\Site\ChooseTownController;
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

Route::post('/town', ChooseTownController::class)->name('town.choose');
