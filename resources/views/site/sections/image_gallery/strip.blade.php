@inject('mediaRepository', 'App\Repositories\MediaRepository')
@php($ids = array_values(array_filter(is_array($data['media_ids']) ? $data['media_ids'] : [], 'is_numeric')))
@php($pictures = array_values(array_filter(array_map(fn ($id) => $mediaRepository->find((int) $id), $ids))))
@if ($pictures || $data['caption'])
    <figure class="mt-12">
        @if ($pictures)
            <div role="region" aria-label="{{ $data['caption'] ?: 'Pictures' }}" tabindex="0" class="flex snap-x gap-3 overflow-x-auto px-4 pb-2 md:px-6">
                @foreach ($pictures as $media)
                    <div class="w-72 shrink-0 snap-start md:w-96"><x-site.picture :media="$media" sizes="24rem" class="aspect-[4/3] w-full rounded-lg object-cover" /></div>
                @endforeach
            </div>
        @endif
        @if ($data['caption'])
            <figcaption class="mx-auto mt-3 max-w-7xl px-4 text-sm text-muted-text md:px-6">{{ $data['caption'] }}</figcaption>
        @endif
    </figure>
@endif
