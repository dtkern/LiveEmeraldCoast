<x-site::app :title="$category->name" :seo="$seo">
    <div class="mx-auto max-w-7xl px-4 pt-10 md:px-6">
        <p class="text-xs font-bold uppercase tracking-widest text-deep"><a href="{{ route('blog.index') }}" class="hover:underline">Blog</a></p>
        <h1 class="mt-1 text-3xl font-extrabold tracking-tight md:text-5xl">{{ $category->name }}</h1>
        @if ($category->description)
            <p class="mt-3 max-w-2xl text-muted-text">{{ $category->description }}</p>
        @endif
    </div>

    @include('site.blog._list', ['posts' => $posts])
</x-site::app>
