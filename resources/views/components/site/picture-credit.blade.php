@props(['media', 'tone' => 'text-muted-text'])
{{-- A library picture's credit line: the author (linked to the source when known) and the license. --}}
<small class="block text-xs {{ $tone }}">
    Photo:
    @if ($media->credit_url)
        <a href="{{ $media->credit_url }}" rel="noopener nofollow" class="underline">{{ $media->credit }}</a>
    @else
        {{ $media->credit }}
    @endif
    @if ($media->license && ! str_contains($media->credit, $media->license))
        · {{ $media->license }}
    @endif
</small>
