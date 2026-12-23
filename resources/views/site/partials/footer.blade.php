@inject('areaRepository', 'App\Repositories\AreaRepository')
@inject('settings', 'App\Services\Settings\Settings')
@inject('pageRepository', 'App\Repositories\PageRepository')
@php($social = array_filter([
    'Facebook' => $settings->get('social.facebook'),
    'Instagram' => $settings->get('social.instagram'),
    'X' => $settings->get('social.x'),
    'TikTok' => $settings->get('social.tiktok'),
    'YouTube' => $settings->get('social.youtube'),
    'Pinterest' => $settings->get('social.pinterest'),
    'LinkedIn' => $settings->get('social.linkedin'),
]))
@php($townLinks = Route::has('towns.show'))
@php($legal = array_filter(['privacy' => 'Privacy', 'terms' => 'Terms', 'affiliate-disclosure' => 'Affiliate disclosure'], fn (string $label, string $slug): bool => $pageRepository->findPublishedBySlug($slug) !== null, ARRAY_FILTER_USE_BOTH))
<footer class="mt-16 bg-navy text-white">
    <div class="mx-auto max-w-7xl px-4 py-12 md:px-6">
        <p class="text-xl font-extrabold tracking-tight">{{ $settings->get('site.name') }}</p>
        <p class="mt-1 text-sm text-foam">Beaches, events and things to do from Panama City to Pensacola.</p>

        <div class="mt-8 grid gap-8 sm:grid-cols-2 lg:grid-cols-6">
            @foreach ($areaRepository->ordered() as $area)
                <div>
                    <h2 class="text-sm font-bold">
                        @if (Route::has('areas.show'))
                            <a href="{{ route('areas.show', $area->slug) }}" class="hover:underline">{{ $area->name }}</a>
                        @else
                            {{ $area->name }}
                        @endif
                    </h2>
                    <ul class="mt-2 space-y-1 text-sm text-white/85">
                        @foreach ($area->towns as $town)
                            <li>
                                @if ($townLinks)
                                    <a href="{{ route('towns.show', $town->slug) }}" class="hover:underline">{{ $town->name }}</a>
                                @else
                                    {{ $town->name }}
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>

        <nav class="mt-10" aria-label="About this site">
            <ul class="flex flex-wrap gap-x-6 gap-y-2 text-sm text-white/85">
                @foreach ($legal as $slug => $label)
                    <li><a href="{{ route('pages.show', $slug) }}" class="hover:underline">{{ $label }}</a></li>
                @endforeach
                <li><a href="{{ route('newsletter.show') }}" class="hover:underline">Newsletter</a></li>
            </ul>
        </nav>

        <div class="mt-6 flex flex-col gap-4 border-t border-white/15 pt-6 text-sm text-white/85 md:flex-row md:items-center md:justify-between">
            <p>© {{ now()->year }} {{ $settings->get('site.name') }}</p>
            <p class="flex gap-4">
                <a href="{{ route('filament.account.resources.events.create') }}" class="hover:underline">Share an event</a>
                <a href="{{ route('filament.account.auth.login') }}" class="hover:underline">Member sign in</a>
            </p>
            @if ($social)
                <ul class="flex flex-wrap gap-4" aria-label="Follow us">
                    @foreach ($social as $label => $url)
                        <li><a href="{{ $url }}" rel="noopener me" class="hover:underline">{{ $label }}</a></li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</footer>
