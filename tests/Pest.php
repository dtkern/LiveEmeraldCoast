<?php

declare(strict_types=1);

use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests boot the framework through Tests\TestCase, which brings
| RefreshDatabase and the guard that keeps it on liveemeraldcoast_test.
| Unit tests stay framework-free.
|
*/

pest()->extend(TestCase::class)
    ->in('Feature');
