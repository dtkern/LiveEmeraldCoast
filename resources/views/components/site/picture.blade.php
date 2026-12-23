@props(['media', 'sizes' => '100vw', 'eager' => false, 'credit' => true])
{{-- A library picture with its srcset, and its credit line when it needs one (Media::requiresCredit()), unless `credit` is false because the caller shows it. The first eager picture of a page (its hero) is also preloaded from the head (the layout's `preload` stack). --}}
@if ($eager)
    @once
        @push('preload')
            <link rel="preload" as="image" href="{{ $media->url(960) }}" imagesrcset="{{ $media->srcset() }}" imagesizes="{{ $sizes }}" fetchpriority="high">
        @endpush
    @endonce
@endif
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
@if ($credit && $media->requiresCredit())
    <small class="block text-xs text-muted-text">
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
@endif
