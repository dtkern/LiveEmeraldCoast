{{-- Always shown: the site never says which flag is flying. --}}
@php($flags = $conditions?->flags)
<div class="mt-4 rounded-lg border border-line bg-band px-4 py-3 text-sm">
    <p class="font-bold">Check the posted flag at the beach.</p>
    @if ($flags)
        <p class="mt-1">
            Flag updates:
            @if ($flags->url)
                <a href="{{ $flags->url }}" class="font-semibold text-deep underline underline-offset-2" target="_blank" rel="noopener">{{ $flags->agency }}</a>@else<span class="font-semibold">{{ $flags->agency }}</span>@endif
            @if ($flags->textAlert)
                <span aria-hidden="true">·</span> {{ $flags->textAlert }}
            @endif
        </p>
    @endif
</div>
