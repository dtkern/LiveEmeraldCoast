@props(['picture'])
{{-- "Photo: {credit}" for a resolved picture that needs one, linked to its source page when it has one. --}}
@if ($picture?->credit)
    <span {{ $attributes->merge(['class' => 'block text-xs']) }}>Photo: @if ($picture->creditUrl)<a href="{{ $picture->creditUrl }}" rel="noopener nofollow" class="underline">{{ $picture->credit }}</a>@else{{ $picture->credit }}@endif</span>
@endif
