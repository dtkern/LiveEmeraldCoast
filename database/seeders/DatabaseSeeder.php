<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Reference data every environment needs. Safe to run again: each seeder
 * creates only what is missing.
 */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            AreaSeeder::class,
            BeachSeeder::class,
            HomePageSeeder::class,
            LegalPagesSeeder::class,
        ]);
    }
}
