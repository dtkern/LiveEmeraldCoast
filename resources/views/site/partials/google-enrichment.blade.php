{{-- Google's live "open now" and rating for a place ($google from GooglePlacesClient::forPlace), credited to Google; never stored, never on our map. --}}
<div class="rounded-2xl border border-line p-4 text-sm">
    <p class="flex flex-wrap items-center gap-x-3 gap-y-1">
        @if ($google['open_now'] !== null)
            <span class="font-bold {{ $google['open_now'] ? 'text-deep' : 'text-navy' }}">{{ $google['open_now'] ? 'Open now' : 'Closed now' }}</span>
        @endif
        @if ($google['rating'] !== null && $google['rating_count'] !== null)
            @if ($google['url'])
                <a href="{{ $google['url'] }}" target="_blank" rel="noopener nofollow" class="font-semibold text-deep underline underline-offset-4">★ {{ number_format($google['rating'], 1) }} ({{ number_format($google['rating_count']) }}) on Google</a>
            @else
                <span class="font-semibold">★ {{ number_format($google['rating'], 1) }} ({{ number_format($google['rating_count']) }}) on Google</span>
            @endif
        @endif
    </p>
    <p class="mt-1 text-xs text-muted-text">Information from Google</p>
</div>
