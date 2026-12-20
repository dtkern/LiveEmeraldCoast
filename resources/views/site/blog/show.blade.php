{{-- A post: category, title, date, sponsor label, cover and body. --}}
<x-site::app :title="$post->title" :seo="$seo">
    <article class="mx-auto max-w-3xl px-4 pt-10 md:px-6">
        <p class="text-xs font-bold uppercase tracking-widest text-deep">
            <a href="{{ route('blog.index') }}" class="hover:underline">Blog</a>
            @if ($post->category)
                <span aria-hidden="true">·</span>
                <a href="{{ route('blog.category', $post->category->slug) }}" class="hover:underline">{{ $post->category->name }}</a>
            @endif
        </p>
        <h1 class="mt-2 text-3xl font-extrabold leading-tight tracking-tight md:text-5xl">{{ $post->title }}</h1>
        <p class="mt-3 text-sm text-muted-text">
            @if ($post->published_at)
                <time datetime="{{ $post->published_at->toIso8601String() }}">{{ $post->published_at->timezone(config('lec.display_timezone'))->format('F j, Y') }}</time>
            @else
                Not published yet
            @endif
        </p>
        @if ($post->sponsored_by)
            <p class="mt-4 text-xs font-bold uppercase tracking-widest text-muted-text">Sponsored by {{ $post->sponsored_by }}</p>
        @endif
        @if ($post->cover)
            <figure class="mt-6">
                <x-site.picture :media="$post->cover" sizes="(min-width: 768px) 48rem, 100vw" :eager="true" class="w-full rounded-2xl object-cover" />
                @if ($post->cover->requiresCredit())
                    <figcaption class="mt-2 text-xs text-muted-text">{{ $post->cover->credit }}</figcaption>
                @endif
            </figure>
        @endif
        <div class="prose-coast mt-8 text-lg">{!! $post->body_html !!}</div>
    </article>
</x-site::app>
