@inject('mediaRepository', 'App\Repositories\MediaRepository')
@php($items = array_values(array_filter(is_array($data['items']) ? $data['items'] : [], fn ($item) => is_array($item) && filled($item['title'] ?? null))))
@if ($items)
    <section class="mx-auto mt-12 max-w-7xl px-4 md:px-6">
        @if ($data['heading'])
            <h2 class="text-2xl font-extrabold tracking-tight">{{ $data['heading'] }}</h2>
        @endif
        <ul class="mt-4 grid gap-x-6 gap-y-8 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($items as $item)
                @php($media = $mediaRepository->find(is_numeric($item['image_media_id'] ?? null) ? (int) $item['image_media_id'] : null))
                <li>
                    @if ($media)
                        <x-site.picture :media="$media" sizes="(min-width: 1024px) 33vw, 50vw" class="aspect-[16/10] w-full rounded-lg object-cover" />
                    @else
                        <div class="aspect-[16/10] w-full rounded-lg bg-gradient-to-br from-seafoam to-deeper" aria-hidden="true"></div>
                    @endif
                    <h3 class="mt-3 text-lg font-bold">
                        @if (filled($item['url'] ?? null))
                            <a href="{{ $item['url'] }}"@if ($rel = App\Support\SafeLink::rel($item['url'], $context->sponsored)) rel="{{ $rel }}"@endif class="hover:underline">{{ $item['title'] }}</a>
                        @else
                            {{ $item['title'] }}
                        @endif
                    </h3>
                    @if (filled($item['text'] ?? null))
                        <p class="mt-1 text-sm text-muted-text">{{ $item['text'] }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
@endif
