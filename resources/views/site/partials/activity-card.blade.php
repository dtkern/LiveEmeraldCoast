{{-- One activity in a list: its resolved picture (the partner's, else the category's stock picture), title, rating and reviews, "From $X", the duration, and the partner's credit. --}}
@php
    $picture = app(\App\Services\Pictures\PictureResolver::class)->for($activity);
    $duration = \App\Support\DurationLabel::of($activity->duration_minutes);
@endphp
<article class="flex flex-col overflow-hidden rounded-2xl border border-line bg-white">
    <a href="{{ route('activities.show', $activity->slug) }}" tabindex="-1" aria-hidden="true" class="block aspect-[3/2] bg-band">
        @if ($picture)
            <x-site.resolved-picture :picture="$picture" sizes="(min-width: 1024px) 33vw, (min-width: 640px) 50vw, 100vw" class="h-full w-full object-cover" />
        @else
            <span class="flex h-full w-full items-center justify-center bg-gradient-to-b from-teal to-deeper text-xs font-bold uppercase tracking-widest text-white">{{ $activity->category->label() }}</span>
        @endif
    </a>
    <div class="flex flex-1 flex-col p-4">
        <h3 class="text-lg font-bold leading-snug"><a href="{{ route('activities.show', $activity->slug) }}" class="hover:underline">{{ $activity->title }}</a></h3>
        <p class="mt-1 text-sm text-muted-text">
            @if ($activity->rating !== null)
                <span class="font-semibold text-navy">{{ $activity->rating }} ★</span> ({{ number_format($activity->review_count) }} reviews) <span aria-hidden="true">·</span>
            @endif
            {{ $activity->town->name }}
        </p>
        <p class="mt-1 text-sm">
            @if ($activity->price_from !== null)
                <span class="font-semibold">From ${{ rtrim(rtrim(number_format((float) $activity->price_from, 2), '0'), '.') }}</span>
            @endif
            @if ($duration)
                @if ($activity->price_from !== null) <span aria-hidden="true">·</span> @endif
                {{ $duration }}
            @endif
        </p>
        <p class="mt-auto pt-2 text-xs text-muted-text">{{ $activity->source->label() }}</p>
        @if ($picture?->media)
            <x-site.credit-line :picture="$picture" class="mt-1 text-muted-text" />
        @endif
    </div>
</article>
