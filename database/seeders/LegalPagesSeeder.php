<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Page\InstallLegalPagesAction;
use Illuminate\Database\Seeder;

/**
 * The privacy policy, terms of use and affiliate disclosure, once: a page
 * whose address exists is left as the owner made it.
 */
final class LegalPagesSeeder extends Seeder
{
    public function run(InstallLegalPagesAction $install): void
    {
        $install->execute();
    }
}
