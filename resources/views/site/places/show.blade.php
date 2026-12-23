{{-- A place page: name and "{kind} in {town}"; a place to stay's booking buttons (switched-on programs, with the affiliate note); cuisines, address and directions, phone, website and hours; a map; the description; reporting; the credit. --}}
<x-site::app :title="$place->name" :seo="$seo">
    <x-slot:hero>
        @if ($picture)
            <figure class="bg-navy pt-16">
                <x-site.resolved-picture :picture="$picture" :eager="true" class="mx-auto max-h-[28rem] w-full max-w-7xl object-cover" />
                <figcaption class="mx-auto max-w-7xl px-4 pt-2 text-right text-xs text-white/80 md:px-6"><x-site.credit-line :picture="$picture" class="inline" /></figcaption>
            </figure>
        @endif
        <section class="relative isolate overflow-hidden {{ $picture ? 'bg-navy pt-8' : 'bg-gradient-to-b from-foam via-teal to-deeper pt-24' }} pb-20 text-white">
            @unless ($picture)
                <div class="absolute inset-0 -z-10 bg-gradient-to-t from-navy/60 via-navy/10 to-transparent" aria-hidden="true"></div>
            @endunless
            <div class="mx-auto w-full max-w-7xl px-4 md:px-6">
                <h1 class="max-w-4xl text-4xl font-extrabold leading-tight tracking-tight md:text-5xl">{{ $place->name }}</h1>
                <p class="mt-3 text-base font-semibold md:text-lg">
                    {{ $place->kind->label() }} in
                    <a href="{{ route('towns.show', $place->town->slug) }}" class="underline underline-offset-4 hover:text-foam">{{ $place->town->name }}</a>
                </p>
            </div>
        </section>
    </x-slot:hero>

    <div class="mx-auto mt-8 grid max-w-7xl gap-8 px-4 md:grid-cols-3 md:px-6">
        <div class="md:col-span-2">
            @if ($bookingLinks !== [])
                <div class="mb-8 rounded-2xl bg-band p-5">
                    <div class="flex flex-wrap gap-3">
                        @foreach ($bookingLinks as $link)
                            <a href="{{ $link['url'] }}" target="_blank" rel="nofollow sponsored noopener"
                               class="inline-block rounded-full bg-deep px-5 py-2.5 font-bold text-white hover:bg-deeper">{{ $link['label'] }}</a>
                        @endforeach
                    </div>
                    @include('site.partials.affiliate-note', ['class' => 'mt-3'])
                </div>
            @endif

            @if (! empty($place->cuisine))
                <ul class="flex flex-wrap gap-2" aria-label="Cuisine">
                    @foreach ($place->cuisine as $cuisine)
                        <li class="rounded-full bg-band px-3 py-1 text-sm font-semibold text-deeper">{{ $cuisine }}</li>
                    @endforeach
                </ul>
            @endif

            <dl class="mt-6 grid gap-4 first:mt-0 sm:grid-cols-2">
                <div>
                    <dt class="text-xs font-bold uppercase tracking-widest text-deep">Where</dt>
                    <dd class="mt-1">
                        @if (filled($place->address))
                            <span class="block">{{ $place->address }}</span>
                        @endif
                        <span class="block">{{ $place->town->name }}, Florida</span>
                        <a href="{{ $directions }}" target="_blank" rel="noopener" aria-label="Directions to {{ $place->name }}" class="mt-1 inline-block font-semibold text-deep underline underline-offset-4">Directions</a>
                    </dd>
                </div>
                @if ($phoneHref || $website)
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-widest text-deep">Contact</dt>
                        <dd class="mt-1">
                            @if ($phoneHref)
                                <a href="{{ $phoneHref }}" class="block font-semibold text-deep underline underline-offset-4">{{ $place->phone }}</a>
                            @endif
                            @if ($website)
                                <a href="{{ $website }}" target="_blank" rel="nofollow noopener" class="mt-1 block font-semibold text-deep underline underline-offset-4">Website</a>
                            @endif
                        </dd>
                    </div>
                @endif
                @if (filled($place->opening_hours))
                    <div class="sm:col-span-2">
                        <dt class="sr-only">Hours</dt>
                        <dd>
                            <span class="block font-semibold">Hours: {{ $place->opening_hours }}</span>
                            <span class="block text-sm text-muted-text">Hours can change; check with the business.</span>
                        </dd>
                    </div>
                @endif
            </dl>

            @if ($google)
                <div class="mt-6">
                    @include('site.partials.google-enrichment', ['google' => $google])
                </div>
            @endif

            @if ($paragraphs !== [])
                <div class="mt-8 space-y-4 text-base leading-relaxed">
                    @foreach ($paragraphs as $paragraph)
                        <p>{!! nl2br(e($paragraph)) !!}</p>
                    @endforeach
                </div>
            @endif

            <div class="mt-10 border-t border-line pt-6">
                @include('site.places.report', ['place' => $place])
            </div>

            @if ($place->osm_id !== null)
                @include('site.partials.osm-credit', ['class' => 'mt-6'])
            @endif
        </div>

        <aside class="rounded-2xl border border-line p-5" aria-labelledby="place-map">
            <h2 id="place-map" class="text-lg font-extrabold text-navy">Map</h2>
            <ul id="place-marker" class="sr-only">
                <li data-marker data-lat="{{ (float) $place->latitude }}" data-lng="{{ (float) $place->longitude }}" data-title="{{ $place->name }}">
                    <div data-popup>
                        <p class="font-bold">{{ $place->name }}</p>
                        @if (filled($place->address))
                            <p class="mt-1 text-sm text-muted-text">{{ $place->address }}</p>
                        @endif
                    </div>
                </li>
            </ul>
            <x-site.map class="mt-4" :label="'Map of '.$place->name" :lat="$place->latitude" :lng="$place->longitude" list="place-marker" />
        </aside>
    </div>
</x-site::app>
