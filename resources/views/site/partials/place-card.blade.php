{{-- One place in a list: picture (or the kind's gradient), name, "{kind} · {town}", cuisines, and the distance when known. --}}
@php
    $distance = isset($place->distance_meters) ? \App\Support\Distance::label((float) $place->distance_meters / \App\Repositories\PlaceRepository::METERS_PER_MILE) : null;
@endphp
<article class="flex gap-4 rounded-2xl border border-line bg-white p-4">
    <a href="{{ route('places.show', $place->slug) }}" tabindex="-1" aria-hidden="true" class="block h-20 w-20 shrink-0 overflow-hidden rounded-xl bg-band sm:h-24 sm:w-32">
        @if ($place->mainPhoto)
            <x-site.picture :media="$place->mainPhoto" sizes="128px" class="h-full w-full object-cover" />
        @else
            <span class="flex h-full w-full items-center justify-center bg-gradient-to-b from-teal to-deeper px-2 text-center text-xs font-bold uppercase tracking-widest text-white">{{ $place->kind->label() }}</span>
        @endif
    </a>
    <div class="min-w-0 flex-1">
        <h3 class="text-lg font-bold leading-snug"><a href="{{ route('places.show', $place->slug) }}" class="hover:underline">{{ $place->name }}</a></h3>
        <p class="mt-1 text-sm text-muted-text">
            {{ $place->kind->label() }}
            <span aria-hidden="true">·</span>
            {{ $place->town->name }}
            @if ($distance)
                <span aria-hidden="true">·</span>
                {{ $distance }}
            @endif
        </p>
        @if (! empty($place->cuisine))
            <p class="mt-1 text-sm font-semibold text-deep">{{ implode(', ', array_slice($place->cuisine, 0, 3)) }}</p>
        @endif
    </div>
</article>
