{{-- Eat or Stay: area chips, kind chips, then the listed places, 24 a page, and the OpenStreetMap credit. --}}
@php
    $heading = $category === \App\Enums\PlaceCategory::Stay ? 'Places to stay' : 'Places to eat';
    $chip = 'inline-block rounded-full px-4 py-2 text-sm font-semibold';
    $on = 'bg-navy text-white';
    $off = 'bg-band text-deeper hover:bg-foam';
    $areaQuery = $area === null ? ['area' => 'all'] : ['area' => $area->slug];
@endphp
<x-site::app :title="$area === null ? $heading : $heading.' in '.$area->name" :seo="$seo">
    <x-slot:hero>
        <section class="relative isolate overflow-hidden bg-gradient-to-b from-foam via-teal to-deeper pt-24 pb-20 text-white">
            <div class="absolute inset-0 -z-10 bg-gradient-to-t from-navy/60 via-navy/10 to-transparent" aria-hidden="true"></div>
            <div class="mx-auto w-full max-w-7xl px-4 md:px-6">
                <h1 class="max-w-3xl text-4xl font-extrabold leading-tight tracking-tight md:text-5xl">
                    {{ $area === null ? $heading : $heading.' in '.$area->name }}
                </h1>
                <p class="mt-3 text-base font-semibold md:text-lg">On the Emerald Coast, from Panama City to Pensacola.</p>
            </div>
        </section>
    </x-slot:hero>

    @include('site.partials.status')

    <nav class="mx-auto mt-6 max-w-7xl px-4 md:px-6" aria-label="Areas">
        <ul class="flex flex-wrap gap-2">
            <li>
                <a href="{{ route($routeName, array_filter(['area' => 'all', 'kind' => $kind?->value])) }}" @if ($area === null) aria-current="page" @endif
                   class="{{ $chip }} {{ $area === null ? $on : $off }}">All areas</a>
            </li>
            @foreach ($areas as $areaChip)
                <li>
                    <a href="{{ route($routeName, array_filter(['area' => $areaChip->slug, 'kind' => $kind?->value])) }}" @if ($area?->is($areaChip)) aria-current="page" @endif
                       class="{{ $chip }} {{ $area?->is($areaChip) ? $on : $off }}">{{ $areaChip->name }}</a>
                </li>
            @endforeach
        </ul>
    </nav>

    @if (count($kinds) > 1)
        <nav class="mx-auto mt-3 max-w-7xl px-4 md:px-6" aria-label="Kinds">
            <ul class="flex flex-wrap gap-2">
                <li>
                    <a href="{{ route($routeName, $areaQuery) }}" @if ($kind === null) aria-current="page" @endif
                       class="{{ $chip }} {{ $kind === null ? $on : $off }}">Everything</a>
                </li>
                @foreach ($kinds as $kindChip)
                    <li>
                        <a href="{{ route($routeName, [...$areaQuery, 'kind' => $kindChip->value]) }}" @if ($kind === $kindChip) aria-current="page" @endif
                           class="{{ $chip }} {{ $kind === $kindChip ? $on : $off }}">{{ $kindChip->pluralLabel() }}</a>
                    </li>
                @endforeach
            </ul>
        </nav>
    @endif

    @if ($sponsor)
        <div class="mx-auto mt-4 max-w-7xl px-4 md:px-6">
            @include('site.partials.sponsored-card', ['ad' => $sponsor, 'variant' => 'inline'])
        </div>
    @endif

    @if ($places->isEmpty())
        <p class="mx-auto mt-10 max-w-7xl px-4 text-muted-text md:px-6">Nothing is listed here yet.</p>
    @else
        <h2 class="sr-only">{{ $category->label() }} places</h2>
        <div class="mx-auto mt-8 grid max-w-7xl gap-3 px-4 md:grid-cols-2 md:px-6 xl:grid-cols-3">
            @foreach ($places as $place)
                @include('site.partials.place-card', ['place' => $place])
            @endforeach
        </div>
        @if ($places->hasPages())
            <nav class="mx-auto mt-10 flex max-w-7xl items-center justify-between px-4 text-sm font-semibold md:px-6" aria-label="Pages">
                @if ($places->previousPageUrl())
                    <a href="{{ $places->previousPageUrl() }}" rel="prev" class="rounded-full bg-band px-4 py-2 hover:bg-foam">← Previous</a>
                @else
                    <span></span>
                @endif
                <span class="text-muted-text">Page {{ $places->currentPage() }} of {{ $places->lastPage() }}</span>
                @if ($places->nextPageUrl())
                    <a href="{{ $places->nextPageUrl() }}" rel="next" class="rounded-full bg-band px-4 py-2 hover:bg-foam">Next →</a>
                @else
                    <span></span>
                @endif
            </nav>
        @endif
    @endif

    <div class="mx-auto max-w-7xl px-4 md:px-6">
        @include('site.partials.osm-credit')
    </div>
</x-site::app>
