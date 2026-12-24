{{-- A beach's public access points: a map, and the same points as a list under it. --}}
@if ($beach)
    <section class="mx-auto mt-12 max-w-7xl px-4 md:px-6" data-beach-access-map>
        <h2 class="text-2xl font-bold">Beach access at {{ $beach->name }}</h2>

        <x-site.map class="mt-4" :label="'Map of beach access at '.$beach->name" :lat="$beach->latitude" :lng="$beach->longitude" :zoom="$points->isEmpty() ? 14 : 15" :list="$listId" cluster-noun="beach accesses" />

        @if ($points->isNotEmpty())
            <ul id="{{ $listId }}" class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($points as $point)
                    @include('site.partials.access-point-card', ['point' => $point])
                @endforeach
            </ul>
        @else
            <div id="{{ $listId }}">
                <p class="mt-4">No public access points are listed for this beach.</p>
                <span hidden data-marker data-lat="{{ (float) $beach->latitude }}" data-lng="{{ (float) $beach->longitude }}" data-title="{{ $beach->name }}"><span data-popup><strong>{{ $beach->name }}</strong></span></span>
            </div>
        @endif

        @if ($credits !== [])
            <p class="mt-4 text-xs text-muted-text">Access data: {{ implode(' · ', $credits) }}.</p>
        @endif
    </section>
@else
    <section class="mx-auto mt-12 max-w-7xl px-4 md:px-6" data-beach-access-map>
        <h2 class="text-2xl font-bold">Beach access</h2>
        <p class="mt-4">No beach is chosen for this map.</p>
    </section>
@endif
