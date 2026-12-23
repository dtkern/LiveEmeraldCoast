{{-- The note every affiliate or booking link sits next to; $class sets the spacing. --}}
<p class="{{ $class ?? 'mt-4' }} text-sm text-muted-text">
    We may earn a commission when you book through these links.
    <a href="{{ route('pages.show', 'affiliate-disclosure') }}" class="font-semibold text-deep underline underline-offset-4">How this works</a>
</p>
