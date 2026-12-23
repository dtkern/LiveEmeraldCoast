{{-- The signed unsubscribe page: one button, posting to the signed one-click form. --}}
<x-site::app title="Unsubscribe" :seo="$seo">
    <div class="mx-auto max-w-2xl px-4 pt-10 md:px-6">
        <h1 class="text-3xl font-extrabold tracking-tight md:text-5xl">Unsubscribe from the newsletter</h1>
        <p class="mt-3">You'll stop getting the weekly LiveEmeraldCoast newsletter.</p>
        <form method="POST" action="{{ $action }}" class="mt-6">
            @csrf
            <button type="submit" class="rounded-full bg-navy px-6 py-3 font-bold text-white hover:bg-deeper">Unsubscribe</button>
        </form>
    </div>
</x-site::app>
