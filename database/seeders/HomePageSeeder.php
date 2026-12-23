<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Page\PublishPageAction;
use App\Actions\Page\SavePageAction;
use App\Repositories\PageRepository;
use Illuminate\Database\Seeder;

/**
 * A published home page with a hero, this weekend's events, the home page
 * sponsored card, beaches and things to do nearby, and the towns of the visitor's area,
 * when there is no home page yet (never touches an existing one).
 */
final class HomePageSeeder extends Seeder
{
    public function run(PageRepository $pages, SavePageAction $savePage, PublishPageAction $publishPage): void
    {
        if ($pages->home() !== null) {
            return;
        }

        $home = $savePage->execute(null, [
            'kind' => 'home',
            'title' => 'Home',
            'sections' => [
                ['type' => 'hero', 'variant' => 'full_bleed', 'data' => [
                    'headline' => "What's on near you this weekend",
                    'subheadline' => 'Panama City → Pensacola · updated every hour',
                ]],
                ['type' => 'events_in_area', 'variant' => 'cards', 'data' => ['heading' => 'This weekend', 'window' => 'weekend', 'limit' => null]],
                ['type' => 'sponsored_card', 'variant' => 'band', 'data' => ['slot' => 'home_feature']],
                ['type' => 'beaches_nearby', 'variant' => 'cards', 'data' => ['limit' => null]],
                ['type' => 'things_to_do_nearby', 'variant' => 'cards', 'data' => ['limit' => null]],
                ['type' => 'towns_in_area', 'variant' => 'list', 'data' => ['area_id' => null]],
            ],
        ]);

        $publishPage->execute($home);
    }
}
