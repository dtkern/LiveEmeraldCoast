{{-- `conditions`: the page's conditions snapshot, or false for no strip (a null prop counts as left out); left out: the visitor's town's. --}}
@props(['title' => null, 'seo' => null, 'conditions' => null])
@inject('currentTown', 'App\Services\Location\CurrentTown')
@inject('conditionsProvider', 'App\Contracts\ConditionsProvider')
@php($hasHero = isset($hero) && $hero->isNotEmpty())
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0c2d3a">
    @if ($seo)
        <x-site.head :seo="$seo" />
    @else
        <title>{{ $title ?? config('lec.settings.site.name') }}</title>
    @endif
    @stack('preload')
    @vite(['resources/css/site.css', 'resources/js/site.js'])
    {{ $head ?? '' }}
</head>
<body class="min-h-screen bg-white font-sans text-navy pb-16 md:pb-0">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-white focus:px-4 focus:py-2">Skip to content</a>

    @if ($hasHero)
        <div class="relative">
            @include('site.partials.header', ['variant' => 'over-hero'])
            {{ $hero }}
            @php($snapshot = $conditions === null ? (($town = $currentTown->town()) ? $conditionsProvider->forTown($town) : null) : ($conditions ?: null))
            <x-site.conditions-strip :snapshot="$snapshot" />
        </div>
    @else
        @include('site.partials.header', ['variant' => 'solid'])
    @endif

    <main id="main">
        {{ $slot }}
    </main>

    @unless (request()->routeIs('newsletter.*'))
        @include('site.partials.newsletter-band')
    @endunless
    @include('site.partials.footer')
    @include('site.partials.bottom-tabs')
</body>
</html>
