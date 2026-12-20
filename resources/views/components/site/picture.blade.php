@props(['media', 'sizes' => '100vw', 'eager' => false])
{{-- A library picture with its srcset, and its credit line when it needs one (Media::requiresCredit()). --}}
<img
    src="{{ $media->url(960) }}"
    srcset="{{ $media->srcset() }}"
    sizes="{{ $sizes }}"
    width="{{ $media->width }}"
    height="{{ $media->height }}"
    alt="{{ $media->alt ?? '' }}"
    @if ($eager) loading="eager" fetchpriority="high" @else loading="lazy" decoding="async" @endif
    {{ $attributes }}
>
@if ($media->requiresCredit())
    <small class="block text-xs text-muted-text">
        Photo:
        @if ($media->credit_url)
            <a href="{{ $media->credit_url }}" rel="noopener nofollow" class="underline">{{ $media->credit }}</a>
        @else
            {{ $media->credit }}
        @endif
        @if ($media->license)
            · {{ $media->license }}
        @endif
    </small>
@endif
