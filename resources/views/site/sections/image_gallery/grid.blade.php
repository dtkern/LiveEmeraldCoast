@inject('mediaRepository', 'App\Repositories\MediaRepository')
@php($ids = array_values(array_filter(is_array($data['media_ids']) ? $data['media_ids'] : [], 'is_numeric')))
@php($pictures = array_values(array_filter(array_map(fn ($id) => $mediaRepository->find((int) $id), $ids))))
@if ($pictures || $data['caption'])
    <figure class="mx-auto mt-12 max-w-7xl px-4 md:px-6">
        @if ($pictures)
            <div class="grid grid-cols-2 gap-3 md:grid-cols-3">
                @foreach ($pictures as $media)
                    <div><x-site.picture :media="$media" sizes="(min-width: 768px) 33vw, 50vw" class="aspect-[4/3] w-full rounded-lg object-cover" /></div>
                @endforeach
            </div>
        @endif
        @if ($data['caption'])
            <figcaption class="mt-3 text-sm text-muted-text">{{ $data['caption'] }}</figcaption>
        @endif
    </figure>
@endif
