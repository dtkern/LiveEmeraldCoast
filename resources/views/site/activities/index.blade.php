{{-- Things to do: area chips and category chips; the partners' tours and activities with the affiliate note; OpenStreetMap's attractions with the credit. --}}
@php
    $title = $area === null ? 'Things to do on the Emerald Coast' : 'Things to do in '.$area->name;
    $chip = 'inline-block rounded-full px-4 py-2 text-sm font-semibold';
    $on = 'bg-navy text-white';
    $off = 'bg-band text-deeper hover:bg-foam';
    $areaQuery = $area === null ? ['area' => 'all'] : ['area' => $area->slug];
@endphp
<x-site::app :title="$title" :seo="$seo">
    <x-slot:hero>
        <section class="relative isolate overflow-hidden bg-gradient-to-b from-foam via-teal to-deeper pt-24 pb-20 text-white">
            <div class="absolute inset-0 -z-10 bg-gradient-to-t from-navy/60 via-navy/10 to-transparent" aria-hidden="true"></div>
            <div class="mx-auto w-full max-w-7xl px-4 md:px-6">
                <h1 class="max-w-3xl text-4xl font-extrabold leading-tight tracking-tight md:text-5xl">{{ $title }}</h1>
                <p class="mt-3 text-base font-semibold md:text-lg">Tours, boat trips and places to go, from Panama City to Pensacola.</p>
            </div>
        </section>
    </x-slot:hero>

    @include('site.partials.status')

    <nav class="mx-auto mt-6 max-w-7xl px-4 md:px-6" aria-label="Areas">
        <ul class="flex flex-wrap gap-2">
            <li>
                <a href="{{ route('activities.index', array_filter(['area' => 'all', 'category' => $selected])) }}" @if ($area === null) aria-current="page" @endif
                   class="{{ $chip }} {{ $area === null ? $on : $off }}">All areas</a>
            </li>
            @foreach ($areas as $areaChip)
                <li>
                    <a href="{{ route('activities.index', array_filter(['area' => $areaChip->slug, 'category' => $selected])) }}" @if ($area?->is($areaChip)) aria-current="page" @endif
                       class="{{ $chip }} {{ $area?->is($areaChip) ? $on : $off }}">{{ $areaChip->name }}</a>
                </li>
            @endforeach
        </ul>
    </nav>

    @if (count($activityChips) + count($placeChips) > 1)
        <nav class="mx-auto mt-3 max-w-7xl px-4 md:px-6" aria-label="Kinds">
            <ul class="flex flex-wrap gap-2">
                <li>
                    <a href="{{ route('activities.index', $areaQuery) }}" @if ($selected === null) aria-current="page" @endif
                       class="{{ $chip }} {{ $selected === null ? $on : $off }}">Everything</a>
                </li>
                @foreach ($activityChips as $category)
                    <li>
                        <a href="{{ route('activities.index', [...$areaQuery, 'category' => $category->value]) }}" @if ($selected === $category->value) aria-current="page" @endif
                           class="{{ $chip }} {{ $selected === $category->value ? $on : $off }}">{{ $category->label() }}</a>
                    </li>
                @endforeach
                @foreach ($placeChips as $value => $label)
                    <li>
                        <a href="{{ route('activities.index', [...$areaQuery, 'category' => $value]) }}" @if ($selected === $value) aria-current="page" @endif
                           class="{{ $chip }} {{ $selected === $value ? $on : $off }}">{{ $label }}</a>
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

    @if ($activities !== null && ($activities->isNotEmpty() || $toursLink !== null))
        <section class="mx-auto mt-10 max-w-7xl px-4 md:px-6" aria-labelledby="tours-heading">
            <h2 id="tours-heading" class="text-2xl font-extrabold text-navy">Tours and activities</h2>
            @if ($activities->isNotEmpty())
                <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                    @foreach ($activities as $activity)
                        @include('site.partials.activity-card', ['activity' => $activity])
                    @endforeach
                </div>
            @endif
            @if ($moreActivities)
                <p class="mt-4 text-sm text-muted-text">Showing the best rated. Pick a kind or an area to see more.</p>
            @endif
            @include('site.partials.tours-link', ['link' => $toursLink])
            @include('site.partials.affiliate-note')
        </section>
    @endif

    @if ($places !== null)
        <section class="mx-auto mt-10 max-w-7xl px-4 md:px-6" aria-labelledby="places-heading">
            <h2 id="places-heading" class="text-2xl font-extrabold text-navy">Attractions and places to go</h2>
            @if ($places->isEmpty())
                <p class="mt-4 text-muted-text">Nothing is listed here yet.</p>
            @else
                <div class="mt-4 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($places as $place)
                        @include('site.partials.place-card', ['place' => $place])
                    @endforeach
                </div>
                @if ($places->hasPages())
                    <nav class="mt-8 flex items-center justify-between text-sm font-semibold" aria-label="Pages">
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
            @include('site.partials.osm-credit')
        </section>
    @elseif (($activities === null || $activities->isEmpty()) && $toursLink === null)
        <p class="mx-auto mt-10 max-w-7xl px-4 text-muted-text md:px-6">Nothing is listed here yet.</p>
    @endif
</x-site::app>
