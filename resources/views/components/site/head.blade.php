{{-- The SEO head of a public page: one App\Data\SeoMeta. Everything is escaped; JSON-LD is written with JSON_HEX_TAG, so a "</script>" inside a value cannot close the block. --}}
@props(['seo'])
<title>{{ $seo->title }}</title>
<meta name="description" content="{{ $seo->description }}">
<link rel="canonical" href="{{ $seo->canonical }}">
@if ($seo->robots !== null)
<meta name="robots" content="{{ $seo->robots }}">
@endif
<meta property="og:type" content="{{ $seo->ogType }}">
<meta property="og:title" content="{{ $seo->ogTitle }}">
<meta property="og:description" content="{{ $seo->ogDescription }}">
<meta property="og:url" content="{{ $seo->canonical }}">
<meta property="og:site_name" content="{{ $seo->siteName }}">
<meta property="og:locale" content="en_US">
@if ($seo->ogImage !== null)
<meta property="og:image" content="{{ $seo->ogImage->url }}">
@if ($seo->ogImage->width !== null && $seo->ogImage->height !== null)
<meta property="og:image:width" content="{{ $seo->ogImage->width }}">
<meta property="og:image:height" content="{{ $seo->ogImage->height }}">
@endif
@if ($seo->ogImage->alt)
<meta property="og:image:alt" content="{{ $seo->ogImage->alt }}">
@endif
@endif
<meta name="twitter:card" content="{{ $seo->twitterCard() }}">
<meta name="twitter:title" content="{{ $seo->ogTitle }}">
<meta name="twitter:description" content="{{ $seo->ogDescription }}">
@if ($seo->ogImage !== null)
<meta name="twitter:image" content="{{ $seo->ogImage->url }}">
@endif
@if ($seo->twitterSite !== null)
<meta name="twitter:site" content="{{ $seo->twitterSite }}">
@endif
@foreach ($seo->jsonLd as $block)
<script type="application/ld+json">{!! json_encode($block, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !!}</script>
@endforeach
