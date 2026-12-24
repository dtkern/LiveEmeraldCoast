{{--
    A Leaflet map (resources/js/map.js) with one marker per
    `#{list} [data-marker][data-lat][data-lng]`; each marker's popup is that
    item's [data-popup] content. The list itself is the accessible version.
    Markers that would touch merge into a numbered cluster named
    "{count} {clusterNoun} here. Zoom in."
--}}
@props(['label', 'lat', 'lng', 'zoom' => 15, 'list', 'clusterNoun' => 'places'])
<div
    data-map
    data-lat="{{ (float) $lat }}"
    data-lng="{{ (float) $lng }}"
    data-zoom="{{ (int) $zoom }}"
    data-list="{{ $list }}"
    data-cluster-noun="{{ $clusterNoun }}"
    data-tile-url="{{ config('lec.maps.tile_url') }}"
    data-attribution="{{ config('lec.maps.attribution') }}"
    data-max-zoom="{{ (int) config('lec.maps.max_zoom') }}"
    role="region"
    aria-label="{{ $label }}"
    {{ $attributes->class('relative z-0 h-72 w-full overflow-hidden rounded-2xl border border-line bg-band md:h-96') }}
></div>
