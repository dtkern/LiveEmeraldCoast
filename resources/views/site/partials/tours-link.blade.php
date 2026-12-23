{{-- The switched-on tours partner's link ($link from AffiliateLinks::forTown, or null for nothing). --}}
@if ($link !== null)
    <p class="mt-4">
        <a href="{{ $link['url'] }}" target="_blank" rel="nofollow sponsored noopener" class="font-semibold text-deep underline underline-offset-4">{{ $link['label'] }}</a>
    </p>
@endif
