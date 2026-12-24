@inject('mediaRepository', 'App\Repositories\MediaRepository')
@php($media = $mediaRepository->find(is_numeric($data['image_media_id']) ? (int) $data['image_media_id'] : null))
<section class="relative isolate flex min-h-[22rem] items-end overflow-hidden bg-gradient-to-b from-foam via-teal to-deeper pt-24 pb-20 text-white md:min-h-[30rem]">
    @if ($media)
        <x-site.picture :media="$media" sizes="100vw" :eager="true" :credit="false" class="absolute inset-0 -z-10 h-full w-full object-cover" />
        @if ($media->requiresCredit())
            <div data-hero-credit class="absolute right-3 bottom-2 max-w-[60%] text-right">
                <x-site.picture-credit :media="$media" tone="text-white/85" />
            </div>
        @endif
    @endif
    <div class="absolute inset-0 -z-10 bg-gradient-to-t from-navy/70 via-navy/20 to-transparent" aria-hidden="true"></div>
    <div class="mx-auto w-full max-w-7xl px-4 md:px-6">
        @if ($data['headline'])
            <h1 class="max-w-3xl text-4xl font-extrabold leading-tight tracking-tight md:text-6xl">{{ $data['headline'] }}</h1>
        @endif
        @if ($data['subheadline'])
            <p class="mt-3 max-w-2xl text-base md:text-lg">{{ $data['subheadline'] }}</p>
        @endif
        @if ($data['cta_label'] && $data['cta_url'])
            <a href="{{ $data['cta_url'] }}"@if ($rel = App\Support\SafeLink::rel($data['cta_url'], $context->sponsored)) rel="{{ $rel }}"@endif class="mt-6 inline-block rounded-full bg-white px-5 py-2.5 text-sm font-bold text-navy hover:bg-foam">{{ $data['cta_label'] }}</a>
        @endif
    </div>
</section>
