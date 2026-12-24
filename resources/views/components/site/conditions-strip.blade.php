@props(['snapshot'])
{{-- One row across the bottom of the hero; nothing without a snapshot. --}}
@if ($snapshot)
    <div data-conditions-strip class="absolute inset-x-0 bottom-0 bg-navy/55 text-white">
        {{-- Scrolls sideways on narrow screens: focusable so keyboard users can scroll it too; relative so its sr-only labels stay clipped inside it instead of widening the page. --}}
        <div class="relative mx-auto flex max-w-7xl items-center gap-6 overflow-x-auto whitespace-nowrap px-4 py-2.5 text-sm focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-white md:px-6" tabindex="0" role="region" aria-label="Beach conditions">
            <p class="font-semibold text-white/90">Conditions at {{ $snapshot->placeName }}</p>
            <ul class="flex items-center gap-6" aria-label="Conditions at {{ $snapshot->placeName }}">
                @foreach ($snapshot->items as $item)
                    <li @class(['font-bold text-flag-green' => $item->tone === 'good', 'font-bold text-amber-300' => $item->tone === 'caution', 'font-bold text-red-300' => $item->tone === 'danger'])>
                        @unless (Str::startsWith(Str::lower($item->value), Str::lower($item->label)))<span class="sr-only">{{ $item->label }}:</span> @endunless{{ $item->value }}
                    </li>
                @endforeach
            </ul>
            @if ($snapshot->credits() !== [])
                <p class="text-xs text-white/80">Sources: {{ implode(' · ', $snapshot->credits()) }}</p>
            @endif
        </div>
    </div>
@endif
