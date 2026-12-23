{{-- Activities and the tours partner's link (with the affiliate note) then attractions (with the OSM credit) around the page; a line when there are none. --}}
<section class="mx-auto mt-12 max-w-7xl px-4 md:px-6">
    <h2 class="text-2xl font-extrabold tracking-tight">Things to do nearby</h2>
    @if ($activities->isNotEmpty())
        <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($activities as $activity)
                @include('site.partials.activity-card', ['activity' => $activity])
            @endforeach
        </div>
    @endif
    @if ($places->isNotEmpty())
        <div class="mt-4 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($places as $place)
                @include('site.partials.place-card', ['place' => $place])
            @endforeach
        </div>
    @endif
    @if ($activities->isEmpty() && $places->isEmpty())
        <p class="mt-4">Nothing is listed near here yet.</p>
    @endif
    @include('site.partials.tours-link', ['link' => $toursLink ?? null])
    <p class="mt-4"><a href="{{ $allUrl }}" class="font-semibold text-deep underline underline-offset-4">See all things to do</a></p>
    @if ($activities->isNotEmpty() || ($toursLink ?? null) !== null)
        @include('site.partials.affiliate-note', ['class' => 'mt-2'])
    @endif
    @if ($places->isNotEmpty())
        @include('site.partials.osm-credit', ['class' => 'mt-2'])
    @endif
</section>
