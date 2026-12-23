{{-- The places to eat nearest the page, as a compact list; a line when there are none. --}}
<section class="mx-auto mt-12 max-w-7xl px-4 md:px-6">
    <h2 class="text-2xl font-extrabold tracking-tight">Places to eat nearby</h2>
    @if ($places->isEmpty())
        <p class="mt-4">No places to eat are listed near here yet.</p>
    @else
        <ul class="mt-4 grid gap-x-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($places as $place)
                <li class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 border-b border-line py-3">
                    <span>
                        <a href="{{ route('places.show', $place->slug) }}" class="font-bold hover:underline">{{ $place->name }}</a>
                        <span class="text-sm text-muted-text">· {{ $place->kind->label() }}</span>
                    </span>
                    @isset($place->distance_meters)
                        <span class="text-sm text-muted-text">{{ \App\Support\Distance::label((float) $place->distance_meters / \App\Repositories\PlaceRepository::METERS_PER_MILE) }}</span>
                    @endisset
                </li>
            @endforeach
        </ul>
    @endif
    <p class="mt-4"><a href="{{ $allUrl }}" class="font-semibold text-deep underline underline-offset-4">See all places to eat</a></p>
    @if ($places->isNotEmpty())
        @include('site.partials.osm-credit', ['class' => 'mt-2'])
    @endif
</section>
