{{-- An event page: picture, title and time; notices; where (with a map); price, text, link and credit. --}}
<x-site::app :title="$event->title" :seo="$seo">
    <x-slot:hero>
        @if ($event->image || $sourceImage)
            <div class="bg-navy pt-16">
                @if ($event->image)
                    <x-site.picture :media="$event->image" :eager="true" class="mx-auto max-h-[28rem] w-full max-w-7xl object-cover" />
                @else
                    <img src="{{ $sourceImage }}" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer" class="mx-auto max-h-[28rem] w-full max-w-7xl object-cover">
                @endif
            </div>
        @endif
        <section class="relative isolate overflow-hidden {{ $event->image || $sourceImage ? 'bg-navy pt-8' : 'bg-gradient-to-b from-foam via-teal to-deeper pt-24' }} pb-12 text-white">
            @unless ($event->image || $sourceImage)
                <div class="absolute inset-0 -z-10 bg-gradient-to-t from-navy/60 via-navy/10 to-transparent" aria-hidden="true"></div>
            @endunless
            <div class="mx-auto w-full max-w-7xl px-4 md:px-6">
                <h1 class="max-w-4xl text-4xl font-extrabold leading-tight tracking-tight md:text-5xl">{{ $event->title }}</h1>
                <p class="mt-3 text-base font-semibold md:text-lg">{{ $when }}</p>
            </div>
        </section>
    </x-slot:hero>

    <div class="mx-auto mt-8 grid max-w-7xl gap-8 px-4 md:grid-cols-3 md:px-6">
        <div class="md:col-span-2">
            @if ($ended)
                <div class="rounded-2xl border border-line bg-band p-4" role="status">
                    <p class="font-bold">This event has ended.</p>
                    <p class="mt-1 text-sm">
                        <a href="{{ route('events.index', $endedArea === null ? ['area' => 'all'] : ['area' => $endedArea->slug]) }}" class="font-semibold text-deep underline underline-offset-4">Upcoming events in {{ $event->town->name }}</a>
                    </p>
                </div>
            @endif
            @if ($notice)
                <p class="mt-4 rounded-2xl border border-line bg-band p-4 font-bold first:mt-0" role="status">{{ $notice }}</p>
            @endif

            @if (filled($event->price_text))
                <p class="mt-6 text-lg font-bold first:mt-0">{{ $event->price_text }}</p>
            @endif

            @if ($paragraphs !== [])
                <div class="mt-6 space-y-4 text-base leading-relaxed first:mt-0">
                    @foreach ($paragraphs as $paragraph)
                        <p>{!! nl2br(e($paragraph)) !!}</p>
                    @endforeach
                </div>
            @endif

            @if ($link)
                <p class="mt-8">
                    <a href="{{ $link }}" @if ($linkRel) rel="{{ $linkRel }}" @endif target="_blank"
                       class="inline-block rounded-full bg-deep px-6 py-3 font-bold text-white hover:bg-deeper">Event details</a>
                </p>
            @endif

            @if ($credit)
                <p class="mt-6 text-sm text-muted-text">{{ $credit }}</p>
            @endif
        </div>

        <aside class="rounded-2xl border border-line p-5" aria-labelledby="event-where">
            <h2 id="event-where" class="text-lg font-extrabold text-navy">Where</h2>
            <ul id="event-place" class="mt-2">
                <li data-marker data-lat="{{ (float) $event->latitude }}" data-lng="{{ (float) $event->longitude }}" data-title="{{ $event->venue_name ?: $event->town->name }}">
                    <div data-popup>
                        @if (filled($event->venue_name))
                            <p class="font-bold">{{ $event->venue_name }}</p>
                        @endif
                        @if (filled($event->address))
                            <p class="mt-1 text-sm text-muted-text">{{ $event->address }}</p>
                        @endif
                        <p class="mt-1 text-sm">
                            @if ($event->town->is_visible)
                                <a href="{{ route('towns.show', $event->town->slug) }}" class="font-semibold text-deep underline underline-offset-4">{{ $event->town->name }}</a>
                            @else
                                {{ $event->town->name }}
                            @endif
                        </p>
                    </div>
                </li>
            </ul>
            <x-site.map class="mt-4" :label="'Map of '.($event->venue_name ?: $event->town->name)" :lat="$event->latitude" :lng="$event->longitude" list="event-place" />
        </aside>
    </div>
</x-site::app>
