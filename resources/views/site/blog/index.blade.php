<x-site::app title="Blog" :seo="$seo">
    <div class="mx-auto max-w-7xl px-4 pt-10 md:px-6">
        <h1 class="text-3xl font-extrabold tracking-tight md:text-5xl">Blog</h1>
        <p class="mt-3 max-w-2xl text-muted-text">Local stories, guides and news from the Emerald Coast.</p>
        @if ($categories->isNotEmpty())
            <ul class="mt-5 flex flex-wrap gap-2" aria-label="Categories">
                @foreach ($categories as $category)
                    <li><a href="{{ route('blog.category', $category->slug) }}" class="inline-block rounded-full bg-band px-3 py-1.5 text-sm font-semibold hover:bg-foam">{{ $category->name }}</a></li>
                @endforeach
            </ul>
        @endif
    </div>

    @include('site.blog._list', ['posts' => $posts])
</x-site::app>
