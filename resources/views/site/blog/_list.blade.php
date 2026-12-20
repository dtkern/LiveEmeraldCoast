{{-- A page of posts with previous / next links. --}}
@if ($posts->isEmpty())
    <p class="mx-auto mt-10 max-w-7xl px-4 text-muted-text md:px-6">No posts yet. Check back soon.</p>
@else
    <div class="mx-auto mt-8 grid max-w-7xl gap-5 px-4 sm:grid-cols-2 lg:grid-cols-3 md:px-6">
        @foreach ($posts as $post)
            @include('site.blog._card', ['post' => $post])
        @endforeach
    </div>
    @if ($posts->hasPages())
        <nav class="mx-auto mt-10 flex max-w-7xl items-center justify-between px-4 text-sm font-semibold md:px-6" aria-label="Pages">
            @if ($posts->previousPageUrl())
                <a href="{{ $posts->previousPageUrl() }}" rel="prev" class="rounded-full bg-band px-4 py-2 hover:bg-foam">← Newer posts</a>
            @else
                <span></span>
            @endif
            <span class="text-muted-text">Page {{ $posts->currentPage() }} of {{ $posts->lastPage() }}</span>
            @if ($posts->nextPageUrl())
                <a href="{{ $posts->nextPageUrl() }}" rel="next" class="rounded-full bg-band px-4 py-2 hover:bg-foam">Older posts →</a>
            @else
                <span></span>
            @endif
        </nav>
    @endif
@endif
