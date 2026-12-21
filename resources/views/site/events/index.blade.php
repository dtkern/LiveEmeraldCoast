{{-- The events list: area chips, then the listed events by day, 30 a page. --}}
<x-site::app :title="$area === null ? 'Events on the Emerald Coast' : 'Events in '.$area->name" :seo="$seo">
    <x-slot:hero>
        <section class="relative isolate overflow-hidden bg-gradient-to-b from-foam via-teal to-deeper pt-24 pb-12 text-white">
            <div class="absolute inset-0 -z-10 bg-gradient-to-t from-navy/60 via-navy/10 to-transparent" aria-hidden="true"></div>
            <div class="mx-auto w-full max-w-7xl px-4 md:px-6">
                <h1 class="max-w-3xl text-4xl font-extrabold leading-tight tracking-tight md:text-5xl">
                    {{ $area === null ? 'Events on the Emerald Coast' : 'Events in '.$area->name }}
                </h1>
            </div>
        </section>
    </x-slot:hero>

    <nav class="mx-auto mt-6 max-w-7xl px-4 md:px-6" aria-label="Areas">
        <ul class="flex flex-wrap gap-2">
            <li>
                <a href="{{ route('events.index', ['area' => 'all']) }}" @if ($area === null) aria-current="page" @endif
                   class="inline-block rounded-full px-4 py-2 text-sm font-semibold {{ $area === null ? 'bg-navy text-white' : 'bg-band text-deeper hover:bg-foam' }}">All areas</a>
            </li>
            @foreach ($areas as $chip)
                <li>
                    <a href="{{ route('events.index', ['area' => $chip->slug]) }}" @if ($area?->is($chip)) aria-current="page" @endif
                       class="inline-block rounded-full px-4 py-2 text-sm font-semibold {{ $area?->is($chip) ? 'bg-navy text-white' : 'bg-band text-deeper hover:bg-foam' }}">{{ $chip->name }}</a>
                </li>
            @endforeach
        </ul>
    </nav>

    @if ($days === [])
        <p class="mx-auto mt-10 max-w-7xl px-4 text-muted-text md:px-6">
            No upcoming events are listed here yet.
            <a href="{{ route('filament.account.resources.events.create') }}" class="font-semibold text-deep underline underline-offset-4">Know of an event? Share it</a>
        </p>
    @else
        <div class="mx-auto mt-8 max-w-4xl px-4 md:px-6">
            @foreach ($days as $heading => $dayEvents)
                <section class="mt-8 first:mt-0" aria-labelledby="day-{{ $loop->index }}">
                    <h2 id="day-{{ $loop->index }}" class="text-xl font-extrabold text-navy">{{ $heading }}</h2>
                    <div class="mt-3 grid gap-3">
                        @foreach ($dayEvents as $event)
                            @include('site.partials.event-card', ['event' => $event])
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
        @if ($events->hasPages())
            <nav class="mx-auto mt-10 flex max-w-4xl items-center justify-between px-4 text-sm font-semibold md:px-6" aria-label="Pages">
                @if ($events->previousPageUrl())
                    <a href="{{ $events->previousPageUrl() }}" rel="prev" class="rounded-full bg-band px-4 py-2 hover:bg-foam">← Earlier events</a>
                @else
                    <span></span>
                @endif
                <span class="text-muted-text">Page {{ $events->currentPage() }} of {{ $events->lastPage() }}</span>
                @if ($events->nextPageUrl())
                    <a href="{{ $events->nextPageUrl() }}" rel="next" class="rounded-full bg-band px-4 py-2 hover:bg-foam">Later events →</a>
                @else
                    <span></span>
                @endif
            </nav>
        @endif
        <p class="mx-auto mt-10 max-w-4xl px-4 md:px-6">
            <a href="{{ route('filament.account.resources.events.create') }}" class="font-semibold text-deep underline underline-offset-4">Know of an event? Share it</a>
        </p>
    @endif
</x-site::app>
