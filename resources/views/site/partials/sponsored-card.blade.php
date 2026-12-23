{{--
    An own ad (HouseAd) as a sponsored card, always labeled "Sponsored", every
    link `rel="nofollow sponsored noopener"` (whatever its host).
    `band`: a full-width band with the photo, the headline, the text and a button.
    `inline`: one line under a heading, with a 48 px thumbnail.
    `imageUrl` (the dashboard preview of a photo still being uploaded) replaces the library picture.
--}}
@php($rel = 'nofollow sponsored noopener')
@if (($variant ?? 'band') === 'inline')
    <p class="mt-3 flex items-center gap-3 rounded-xl bg-band px-3 py-2 text-sm text-navy" data-sponsored-card="inline">
        <x-site.picture :media="$ad->media" sizes="48px" :credit="false" class="size-12 shrink-0 rounded-lg object-cover" />
        <span>
            <span class="text-xs font-bold uppercase tracking-wider text-muted-text">Sponsored</span>
            <span aria-hidden="true">·</span>
            <a href="{{ $ad->url }}" rel="{{ $rel }}" class="font-semibold underline hover:no-underline">{{ $ad->headline }} — {{ $ad->button_label }}</a>
        </span>
    </p>
@else
    <section class="mt-12 bg-band text-navy" data-sponsored-card="band" aria-label="Sponsored">
        <div class="mx-auto flex max-w-7xl flex-col gap-5 px-4 py-8 md:flex-row md:items-center md:gap-8 md:px-6">
            <div class="md:w-2/5 md:shrink-0">
                @if (! empty($imageUrl))
                    <img src="{{ $imageUrl }}" alt="" class="aspect-video w-full rounded-xl object-cover">
                @else
                    <x-site.picture :media="$ad->media" sizes="(min-width: 768px) 40vw, 100vw" class="aspect-video w-full rounded-xl object-cover" />
                @endif
            </div>
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-muted-text">Sponsored</p>
                <h2 class="mt-1 text-2xl font-extrabold tracking-tight">{{ $ad->headline }}</h2>
                <p class="mt-2">{{ $ad->body }}</p>
                <a href="{{ $ad->url }}" rel="{{ $rel }}" class="mt-4 inline-block rounded-full bg-teal px-5 py-2.5 text-sm font-bold text-navy hover:bg-seafoam">
                    {{ $ad->button_label }}
                </a>
            </div>
        </div>
    </section>
@endif
