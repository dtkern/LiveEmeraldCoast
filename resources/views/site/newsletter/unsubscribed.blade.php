{{-- After the unsubscribe button. --}}
<x-site::app title="You're unsubscribed" :seo="$seo">
    <div class="mx-auto max-w-2xl px-4 pt-10 md:px-6">
        <h1 class="text-3xl font-extrabold tracking-tight md:text-5xl">{{ "You're unsubscribed." }}</h1>
        <p class="mt-3"><a href="{{ route('newsletter.show') }}" class="font-bold text-deep underline hover:no-underline">Changed your mind? Sign up again.</a></p>
    </div>
</x-site::app>
