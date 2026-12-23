{{-- Members' photos of the place, as a grid of figures with caption and credit, and a link to share more. --}}
<section class="mx-auto mt-12 max-w-7xl px-4 md:px-6">
    <h2 class="text-2xl font-extrabold tracking-tight">{{ $heading }}</h2>
    @if ($photos->isNotEmpty())
        <div class="mt-4 grid grid-cols-2 gap-3 md:grid-cols-3 lg:grid-cols-4">
            @foreach ($photos as $photo)
                <figure class="overflow-hidden rounded-2xl border border-line bg-white">
                    <x-site.picture :media="$photo->media" :credit="false" sizes="(min-width: 1024px) 25vw, (min-width: 768px) 33vw, 50vw" class="aspect-[4/3] w-full object-cover" />
                    <figcaption class="p-3 text-sm">
                        @if (filled($photo->caption))
                            <span class="block font-semibold">{{ $photo->caption }}</span>
                        @endif
                        @if (filled($photo->media->credit))
                            <span class="block text-muted-text">Photo: {{ $photo->media->credit }}</span>
                        @endif
                    </figcaption>
                </figure>
            @endforeach
        </div>
        <p class="mt-4"><a href="{{ $shareUrl }}" class="font-semibold text-deep underline underline-offset-4">{{ $shareLabel }}</a></p>
    @else
        <p class="mt-4">
            No photos yet. Be the first to share one.
            <a href="{{ $shareUrl }}" class="font-semibold text-deep underline underline-offset-4">{{ $shareLabel }}</a>
        </p>
    @endif
</section>
