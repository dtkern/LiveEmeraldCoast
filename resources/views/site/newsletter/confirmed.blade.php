{{-- After the confirmation link: subscribed. --}}
<x-site::app title="You're on the list" :seo="$seo">
    <div class="mx-auto max-w-2xl px-4 pt-10 md:px-6">
        <h1 class="text-3xl font-extrabold tracking-tight md:text-5xl">{{ "You're on the list." }}</h1>
        <p class="mt-3">The first newsletter arrives on a Thursday, with the weekend's events, beach conditions and new places.</p>
        <p class="mt-6"><a href="{{ route('home') }}" class="font-bold text-deep underline hover:no-underline">Back to the home page</a></p>
    </div>
</x-site::app>
