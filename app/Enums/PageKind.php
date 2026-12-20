<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * home: the page at `/`; custom: an owner page at `/{slug}`; intro: the
 * owner's content on top of a town or area page (no address of its own).
 */
enum PageKind: string
{
    case Home = 'home';
    case Custom = 'custom';
    case Intro = 'intro';
}
