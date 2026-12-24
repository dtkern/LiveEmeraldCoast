{{-- One event in a list: picture, date, title, time, and "{venue} · {town}"; an optional $note ("Through Sunday") below. --}}
@php
    $start = $event->starts_at->setTimezone(\App\Support\EventTimes::zone());
    $sourceImage = $event->image === null ? \App\Support\SafeLink::web($event->image_url) : null;
    $place = collect([filled($event->venue_name) ? $event->venue_name : null, $event->town->name])->filter()->implode(' · ');
@endphp
<article class="flex gap-4 rounded-2xl border border-line bg-white p-4">
    <a href="{{ route('events.show', $event->slug) }}" tabindex="-1" aria-hidden="true" class="block h-20 w-20 shrink-0 overflow-hidden rounded-xl bg-band sm:h-24 sm:w-32">
        @if ($event->image)
            <x-site.picture :media="$event->image" sizes="128px" class="h-full w-full object-cover" />
        @elseif ($sourceImage)
            <img src="{{ $sourceImage }}" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer" class="h-full w-full object-cover">
        @else
            <span class="flex h-full w-full flex-col items-center justify-center bg-gradient-to-b from-teal to-deeper text-white">
                <span class="text-xs font-bold uppercase tracking-widest">{{ $start->format('M') }}</span>
                <span class="text-2xl font-extrabold leading-none">{{ $start->format('j') }}</span>
            </span>
        @endif
    </a>
    <div class="min-w-0 flex-1">
        <p class="text-xs font-bold uppercase tracking-widest text-deep">
            <time datetime="{{ $event->is_all_day ? $start->format('Y-m-d') : $start->toIso8601String() }}">{{ $start->format('D, M j') }}</time>
        </p>
        <h3 class="mt-1 text-lg font-bold leading-snug"><a href="{{ route('events.show', $event->slug) }}" class="hover:underline">{{ $event->title }}</a></h3>
        <p class="mt-1 text-sm text-muted-text">
            {{ $event->time_tba ? 'Time TBA' : ($event->is_all_day ? 'All day' : $start->format('g:i A')) }}
            <span aria-hidden="true">·</span>
            {{ $place }}
        </p>
        @if (! empty($note))
            <p class="mt-1 text-sm font-semibold text-deep">{{ $note }}</p>
        @endif
    </div>
</article>
