{{-- An area page: the intro page's hero or the automatic one, the intro page's sections, then the automatic sections. --}}
@inject('renderer', 'App\Services\Content\SectionRenderer')
<x-site::app :title="$area->name" :seo="$seo">
    <x-slot:hero>
        @if ($introHero)
            {{ $renderer->render([$introHero], $context) }}
        @else
            <section class="relative isolate flex min-h-[18rem] items-end overflow-hidden bg-gradient-to-b from-foam via-teal to-deeper pt-24 pb-16 text-white md:min-h-[24rem]">
                <div class="absolute inset-0 -z-10 bg-gradient-to-t from-navy/60 via-navy/10 to-transparent" aria-hidden="true"></div>
                <div class="mx-auto w-full max-w-7xl px-4 md:px-6">
                    <p class="text-xs font-bold uppercase tracking-widest text-white/80"><a href="{{ route('areas.index') }}" class="hover:underline">Emerald Coast areas</a></p>
                    <h1 class="mt-1 max-w-3xl text-4xl font-extrabold leading-tight tracking-tight md:text-6xl">{{ $area->name }}</h1>
                    @if ($area->description)
                        <p class="mt-3 max-w-2xl text-base md:text-lg">{{ $area->description }}</p>
                    @endif
                </div>
            </section>
        @endif
    </x-slot:hero>

    @if ($sponsoredBy)
        <p class="mx-auto mt-6 max-w-7xl px-4 text-xs font-bold uppercase tracking-widest text-muted-text md:px-6">Sponsored by {{ $sponsoredBy }}</p>
    @endif

    {{ $renderer->render($introSections, $context) }}
    {{ $renderer->render($automaticSections, $context) }}
</x-site::app>
