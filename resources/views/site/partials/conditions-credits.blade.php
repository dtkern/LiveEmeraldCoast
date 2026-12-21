{{-- The sources of the conditions shown above. --}}
@if ($credits !== [])
    <p class="mt-4 text-xs text-muted-text">Sources: {{ implode(' · ', $credits) }}.</p>
@endif
