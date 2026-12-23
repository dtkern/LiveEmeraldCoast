{{-- The places to eat nearest the page, as cards (kind, town, cuisine, distance); a line when there are none. --}}
<section class="mx-auto mt-12 max-w-7xl px-4 md:px-6">
    <h2 class="text-2xl font-extrabold tracking-tight">Places to eat nearby</h2>
    @if ($places->isNotEmpty())
        <div class="mt-4 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($places as $place)
                @include('site.partials.place-card', ['place' => $place])
            @endforeach
        </div>
    @else
        <p class="mt-4">No places to eat are listed near here yet.</p>
    @endif
    <p class="mt-4"><a href="{{ $allUrl }}" class="font-semibold text-deep underline underline-offset-4">See all places to eat</a></p>
    @if ($places->isNotEmpty())
        @include('site.partials.osm-credit', ['class' => 'mt-2'])
    @endif
</section>
