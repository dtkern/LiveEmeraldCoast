<?php

declare(strict_types=1);

namespace App\Services\Navigation;

use App\Data\NavItem;
use Illuminate\Support\Facades\Route;

/**
 * The site menu and the mobile tabs, from `config/lec/navigation.php`. An
 * item whose route does not exist yet (a section a later plan builds) is left
 * out, so the menu grows as the site does.
 */
final class SiteNavigation
{
    /**
     * @return list<NavItem>
     */
    public function main(): array
    {
        return $this->itemsOf('main');
    }

    /**
     * @return list<NavItem>
     */
    public function tabs(): array
    {
        return $this->itemsOf('tabs');
    }

    /**
     * @return list<NavItem>
     */
    private function itemsOf(string $menu): array
    {
        /** @var list<array{label: string, route: string}> $items */
        $items = config("lec.navigation.{$menu}", []);
        $navItems = [];

        foreach ($items as $item) {
            if (! Route::has($item['route'])) {
                continue;
            }

            $navItems[] = new NavItem($item['label'], route($item['route']), request()->routeIs($item['route']));
        }

        return $navItems;
    }
}
