{{-- The sponsored card of a slot, or nothing when no ad runs in it today. --}}
@if ($ad)
    @include('site.partials.sponsored-card', ['ad' => $ad, 'variant' => 'band'])
@endif
