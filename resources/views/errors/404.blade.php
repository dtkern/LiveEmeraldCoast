{{-- "Page not found", in the site layout, hidden from search. --}}
<x-site::app title="Page not found">
    <x-slot:head><meta name="robots" content="noindex, nofollow"></x-slot:head>

    <div class="mx-auto max-w-3xl px-4 py-16 text-center md:px-6">
        <p class="text-sm font-bold uppercase tracking-widest text-deep">404</p>
        <h1 class="mt-2 text-3xl font-extrabold tracking-tight md:text-5xl">Page not found</h1>
        <p class="mt-4 text-muted-text">This page may have moved, or the tide took it. Try one of these instead.</p>
        <ul class="mt-8 flex flex-wrap justify-center gap-3 text-sm font-semibold">
            <li><a href="{{ url('/') }}" class="inline-block rounded-full bg-navy px-5 py-2.5 text-white hover:bg-deeper">Home</a></li>
            <li><a href="{{ route('areas.index') }}" class="inline-block rounded-full bg-band px-5 py-2.5 hover:bg-foam">Areas and towns</a></li>
            <li><a href="{{ route('blog.index') }}" class="inline-block rounded-full bg-band px-5 py-2.5 hover:bg-foam">Blog</a></li>
        </ul>
    </div>
</x-site::app>
