<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Site menu and mobile tabs
|--------------------------------------------------------------------------
|
| An item shows once its route exists (SiteNavigation); later plans add
| the routes, not menu entries.
|
*/

return [

    'main' => [
        ['label' => 'Beaches', 'route' => 'beaches.index'],
        ['label' => 'Events', 'route' => 'events.index'],
        ['label' => 'Eat', 'route' => 'places.eat'],
        ['label' => 'Stay', 'route' => 'places.stay'],
        ['label' => 'Things to do', 'route' => 'activities.index'],
        ['label' => 'Blog', 'route' => 'blog.index'],
    ],

    'tabs' => [
        ['label' => 'Today', 'route' => 'home'],
        ['label' => 'Beaches', 'route' => 'beaches.index'],
        ['label' => 'Events', 'route' => 'events.index'],
        ['label' => 'Do', 'route' => 'activities.index'],
        ['label' => 'Saved', 'route' => 'saved.index'],
    ],

];
