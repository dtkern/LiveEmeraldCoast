@inject('mediaRepository', 'App\Repositories\MediaRepository')
@php($media = $mediaRepository->find(is_numeric($data['image_media_id']) ? (int) $data['image_media_id'] : null))
<section class="bg-navy pt-24 pb-20 text-white">
    <div class="mx-auto grid max-w-7xl items-center gap-8 px-4 md:grid-cols-2 md:px-6">
        <div>
            @if ($data['headline'])
                <h1 class="text-4xl font-extrabold leading-tight tracking-tight md:text-5xl">{{ $data['headline'] }}</h1>
            @endif
            @if ($data['subheadline'])
                <p class="mt-3 text-base text-white/90 md:text-lg">{{ $data['subheadline'] }}</p>
            @endif
            @if ($data['cta_label'] && $data['cta_url'])
                <a href="{{ $data['cta_url'] }}"@if ($rel = App\Support\SafeLink::rel($data['cta_url'], $context->sponsored)) rel="{{ $rel }}"@endif class="mt-6 inline-block rounded-full bg-teal px-5 py-2.5 text-sm font-bold text-navy hover:bg-seafoam">{{ $data['cta_label'] }}</a>
            @endif
        </div>
        @if ($media)
            <div>
                <x-site.picture :media="$media" sizes="(min-width: 768px) 50vw, 100vw" :eager="true" class="aspect-[4/3] w-full rounded-xl object-cover" />
            </div>
        @else
            <div class="aspect-[4/3] w-full rounded-xl bg-gradient-to-br from-seafoam to-deeper" aria-hidden="true"></div>
        @endif
    </div>
</section>
