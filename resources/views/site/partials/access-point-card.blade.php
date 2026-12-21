{{-- One beach access point: in the list under the map, and as its marker's popup. --}}
@php
    $chips = array_keys(array_filter([
        'Parking' => $point->has_parking === true && $point->parking_spaces === null,
        $point->parking_spaces.' spaces' => $point->parking_spaces !== null && $point->parking_spaces > 0,
        'Paid parking' => $point->parking_fee === true,
        'Restrooms' => $point->has_restrooms === true,
        'Showers' => $point->has_showers === true,
        'Walkover' => $point->has_walkover === true,
        'Wheelchair access' => $point->is_ada === true,
        'Lifeguard' => $point->has_lifeguard === true,
        'Dogs allowed' => $point->allows_dogs === true,
    ]));
    $lat = (float) $point->latitude;
    $lng = (float) $point->longitude;
@endphp
<li class="rounded-xl border border-line p-4" data-marker data-lat="{{ $lat }}" data-lng="{{ $lng }}" data-title="{{ $point->name }}">
    <div data-popup>
        <p class="font-bold">
            {{ $point->name }}@if (filled($point->access_number)) <span class="font-normal text-muted-text">#{{ $point->access_number }}</span>@endif
        </p>
        @if (filled($point->address))
            <p class="mt-1 text-sm text-muted-text">{{ $point->address }}</p>
        @endif
        @if ($chips !== [])
            <ul class="mt-2 flex flex-wrap gap-1.5" aria-label="Amenities">
                @foreach ($chips as $chip)
                    <li class="rounded-full bg-band px-2.5 py-0.5 text-xs font-semibold text-deeper">{{ $chip }}</li>
                @endforeach
            </ul>
        @endif
        <p class="mt-3 text-sm">
            <a href="https://www.google.com/maps/dir/?api=1&amp;destination={{ $lat }},{{ $lng }}" target="_blank" rel="noopener" aria-label="Directions to {{ $point->name }}" class="font-semibold text-deep underline">Directions</a>
        </p>
    </div>
</li>
