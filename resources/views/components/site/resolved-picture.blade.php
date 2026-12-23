@props(['picture', 'sizes' => '100vw', 'eager' => false])
{{-- A picture PictureResolver chose: a library picture with its srcset, or a partner's picture URL; the caller shows the credit (credit-line). --}}
@if ($picture->media)
    <x-site.picture :media="$picture->media" :sizes="$sizes" :eager="$eager" :credit="false" {{ $attributes }} />
@else
    <img src="{{ $picture->url }}" alt="" referrerpolicy="no-referrer"
        @if ($eager) loading="eager" fetchpriority="high" @else loading="lazy" decoding="async" @endif
        {{ $attributes }}>
@endif
