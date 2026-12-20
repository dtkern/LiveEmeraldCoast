{{-- One post in a list: cover, category, title, excerpt, date. --}}
<article class="flex flex-col overflow-hidden rounded-2xl border border-line bg-white">
    @if ($post->cover)
        <a href="{{ route('blog.show', $post->slug) }}" tabindex="-1" aria-hidden="true">
            <x-site.picture :media="$post->cover" sizes="(min-width: 1024px) 33vw, (min-width: 640px) 50vw, 100vw" class="aspect-[3/2] w-full object-cover" />
        </a>
    @endif
    <div class="flex flex-1 flex-col p-5">
        @if ($post->category)
            <p class="text-xs font-bold uppercase tracking-widest text-deep">{{ $post->category->name }}</p>
        @endif
        <h2 class="mt-1 text-lg font-bold leading-snug"><a href="{{ route('blog.show', $post->slug) }}" class="hover:underline">{{ $post->title }}</a></h2>
        @if ($post->excerpt)
            <p class="mt-2 text-sm text-muted-text">{{ $post->excerpt }}</p>
        @endif
        <p class="mt-auto pt-4 text-xs text-muted-text">
            <time datetime="{{ $post->published_at?->toDateString() }}">{{ $post->published_at?->timezone(config('lec.display_timezone'))->format('F j, Y') }}</time>
            @if ($post->sponsored_by)
                · Sponsored
            @endif
        </p>
    </div>
</article>
