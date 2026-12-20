<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Services\Seo\RobotsBuilder;
use App\Services\Seo\SitemapBuilder;
use Illuminate\Http\Response;

final readonly class SeoFilesController
{
    public function sitemap(SitemapBuilder $sitemap): Response
    {
        return response($sitemap->xml(), 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(RobotsBuilder $robots): Response
    {
        return response($robots->text(), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
