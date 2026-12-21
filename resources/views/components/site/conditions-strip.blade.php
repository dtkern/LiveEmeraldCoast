@props(['snapshot'])
{{-- One row across the bottom of the hero; nothing without a snapshot. --}}
@if ($snapshot)
    <div data-conditions-strip class="absolute inset-x-0 bottom-0 bg-navy/55 text-white">
        <div class="mx-auto flex max-w-7xl items-center gap-6 overflow-x-auto whitespace-nowrap px-4 py-2.5 text-sm md:px-6">
            <p class="font-semibold text-white/90">Conditions at {{ $snapshot->placeName }}</p>
            <ul class="flex items-center gap-6" aria-label="Conditions at {{ $snapshot->placeName }}">
                @foreach ($snapshot->items as $item)
                    <li @class(['font-bold text-flag-green' => $item->tone === 'good', 'font-bold text-amber-300' => $item->tone === 'caution', 'font-bold text-red-300' => $item->tone === 'danger'])>
                        @unless (Str::startsWith(Str::lower($item->value), Str::lower($item->label)))<span class="sr-only">{{ $item->label }}:</span> @endunless{{ $item->value }}
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
@endif
