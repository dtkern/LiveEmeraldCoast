{{-- variant over-hero: transparent over the hero, white text; solid: white bar, navy text. --}}
@inject('navigation', 'App\Services\Navigation\SiteNavigation')
@inject('settings', 'App\Services\Settings\Settings')
@php($overHero = $variant === 'over-hero')
<header data-header="{{ $variant }}"
    @class([
        'z-40 w-full',
        'absolute inset-x-0 top-0 bg-gradient-to-b from-navy/70 to-transparent text-white' => $overHero,
        'relative border-b border-line bg-white text-navy' => ! $overHero,
    ])>
    <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3 md:px-6">
        <a href="{{ url('/') }}" class="text-lg font-extrabold tracking-tight md:text-xl">{{ $settings->get('site.name') }}</a>

        <div class="flex items-center gap-2 md:gap-6">
            @if ($items = $navigation->main())
                <nav aria-label="Main" class="hidden md:block">
                    <ul class="flex items-center gap-5 text-sm font-semibold">
                        @foreach ($items as $item)
                            <li><a href="{{ $item->url }}" @if ($item->isCurrent) aria-current="page" @endif class="hover:underline">{{ $item->label }}</a></li>
                        @endforeach
                    </ul>
                </nav>
            @endif

            <x-site.town-picker :over-hero="$overHero" />

            @if ($items)
                <details class="relative md:hidden" data-mobile-menu>
                    <summary class="cursor-pointer list-none rounded-full px-3 py-1 text-sm font-semibold [&::-webkit-details-marker]:hidden {{ $overHero ? 'bg-white/20' : 'bg-band' }}">Menu</summary>
                    <nav aria-label="Main (mobile)" class="absolute right-0 mt-2 w-56 rounded-lg bg-white p-2 text-navy shadow-lg">
                        <ul>
                            @foreach ($items as $item)
                                <li><a href="{{ $item->url }}" @if ($item->isCurrent) aria-current="page" @endif class="block rounded px-3 py-2 font-semibold hover:bg-band">{{ $item->label }}</a></li>
                            @endforeach
                        </ul>
                    </nav>
                </details>
            @endif
        </div>
    </div>
</header>
