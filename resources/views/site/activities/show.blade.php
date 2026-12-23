{{-- An activity page: its resolved picture (credited), title and town; rating, price and duration; the summary; "Book on Viator" with the affiliate note; more in the town. --}}
@php
    $duration = \App\Support\DurationLabel::of($activity->duration_minutes);
@endphp
<x-site::app :title="$activity->title" :seo="$seo">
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
                <h1 class="max-w-4xl text-4xl font-extrabold leading-tight tracking-tight md:text-5xl">{{ $activity->title }}</h1>
                <p class="mt-3 text-base font-semibold md:text-lg">
                    In <a href="{{ route('towns.show', $activity->town->slug) }}" class="underline underline-offset-4 hover:text-foam">{{ $activity->town->name }}</a>
                    <span aria-hidden="true">·</span> {{ $activity->category->label() }}
                </p>
            </div>
        </section>
    </x-slot:hero>

    <div class="mx-auto mt-8 grid max-w-7xl gap-8 px-4 md:grid-cols-3 md:px-6">
        <div class="md:col-span-2">
            @if ($paragraphs !== [])
                <div class="space-y-4 text-base leading-relaxed">
                    @foreach ($paragraphs as $paragraph)
                        <p>{!! nl2br(e($paragraph)) !!}</p>
                    @endforeach
                </div>
            @endif
        </div>

        <aside class="rounded-2xl border border-line p-5" aria-labelledby="activity-book">
            <h2 id="activity-book" class="sr-only">Booking</h2>
            <dl class="space-y-2">
                @if ($activity->rating !== null)
                    <div><dt class="sr-only">Rating</dt><dd><span class="font-bold">{{ $activity->rating }} ★</span> ({{ number_format($activity->review_count) }} reviews)</dd></div>
                @endif
                @if ($activity->price_from !== null)
                    <div><dt class="sr-only">Price</dt><dd class="text-lg font-bold">From ${{ rtrim(rtrim(number_format((float) $activity->price_from, 2), '0'), '.') }}</dd></div>
                @endif
                @if ($duration)
                    <div><dt class="sr-only">Duration</dt><dd>{{ $duration }}</dd></div>
                @endif
            </dl>
            @if ($bookingUrl)
                <p class="mt-5">
                    <a href="{{ $bookingUrl }}" rel="nofollow sponsored noopener" target="_blank"
                       class="inline-block w-full rounded-full bg-deep px-6 py-3 text-center font-bold text-white hover:bg-deeper">Book on {{ $activity->source->label() }}</a>
                </p>
                @include('site.partials.affiliate-note', ['class' => 'mt-3'])
            @endif
        </aside>
    </div>

    @if ($more->isNotEmpty())
        <section class="mx-auto mt-12 max-w-7xl px-4 md:px-6" aria-labelledby="more-heading">
            <h2 id="more-heading" class="text-2xl font-extrabold text-navy">More things to do in {{ $activity->town->name }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($more as $other)
                    @include('site.partials.activity-card', ['activity' => $other])
                @endforeach
            </div>
        </section>
    @endif
</x-site::app>
