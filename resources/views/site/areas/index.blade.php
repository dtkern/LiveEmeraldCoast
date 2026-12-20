{{-- The areas of the coast, west to east as the owner orders them, each with its towns. --}}
<x-site::app title="Emerald Coast areas" :seo="$seo">
    <div class="mx-auto max-w-7xl px-4 pt-10 md:px-6">
        <h1 class="text-3xl font-extrabold tracking-tight md:text-5xl">Emerald Coast areas</h1>
        <p class="mt-3 max-w-2xl text-muted-text">From Panama City to Pensacola: pick an area to see its towns, beaches and what's on.</p>
    </div>

    <ul class="mx-auto mt-8 grid max-w-7xl gap-4 px-4 sm:grid-cols-2 lg:grid-cols-3 md:px-6">
        @foreach ($areas as $area)
            <li class="rounded-2xl border border-line bg-white p-5">
                <h2 class="text-xl font-bold"><a href="{{ route('areas.show', $area->slug) }}" class="hover:underline">{{ $area->name }}</a></h2>
                @if ($area->description)
                    <p class="mt-2 text-sm text-muted-text">{{ $area->description }}</p>
                @endif
                @if ($area->towns->isNotEmpty())
                    <p class="mt-3 text-sm">
                        @foreach ($area->towns as $town)
                            <a href="{{ route('towns.show', $town->slug) }}" class="hover:underline">{{ $town->name }}</a>@if (! $loop->last)<span class="text-muted-text" aria-hidden="true"> · </span>@endif
                        @endforeach
                    </p>
                @endif
            </li>
        @endforeach
    </ul>
</x-site::app>
