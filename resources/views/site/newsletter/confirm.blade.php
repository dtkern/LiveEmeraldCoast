{{-- The signed confirmation link: one button, posting to the signed confirm form (a GET never confirms). --}}
<x-site::app title="Confirm your subscription" :seo="$seo">
    <div class="mx-auto max-w-2xl px-4 pt-10 md:px-6">
        <h1 class="text-3xl font-extrabold tracking-tight md:text-5xl">Confirm your subscription</h1>
        <p class="mt-3">One click and the weekly LiveEmeraldCoast newsletter is on its way: the weekend's events, beach conditions and new places, every Thursday.</p>
        <form method="POST" action="{{ $action }}" class="mt-6">
            @csrf
            <button type="submit" class="rounded-full bg-navy px-6 py-3 font-bold text-white hover:bg-deeper">Confirm my subscription</button>
        </form>
    </div>
</x-site::app>
