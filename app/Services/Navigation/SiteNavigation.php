<?php

declare(strict_types=1);

namespace App\Services\Navigation;

use App\Data\NavItem;
use App\Repositories\PageRepository;
use Illuminate\Support\Facades\Route;

/**
 * The site menu and the mobile tabs, from `config/lec/navigation.php`. An
 * item whose route does not exist yet (a section a later plan builds) is left
 * out, so the menu grows as the site does. The owner's published pages
 * marked "show in the site menu" follow the built-in items.
 */
final class SiteNavigation
{
    public function __construct(private readonly PageRepository $pages) {}

    /**
     * @return list<NavItem>
     */
    public function main(): array
    {
        $items = $this->itemsOf('main');

        foreach ($this->pages->navigationPages() as $page) {
            $items[] = new NavItem(
                $page->nav_label ?: $page->title,
                route('pages.show', $page->slug),
                request()->routeIs('pages.show') && request()->route('slug') === $page->slug,
            );
        }

        return $items;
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
