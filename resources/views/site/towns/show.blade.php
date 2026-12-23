{{-- A town page: the intro page's hero or the automatic one, the intro page's sections, then the automatic sections. --}}
@inject('renderer', 'App\Services\Content\SectionRenderer')
<x-site::app :title="$town->name" :seo="$seo" :conditions="$conditions ?? false">
    <x-slot:hero>
        @if ($introHero)
            {{ $renderer->render([$introHero], $context) }}
        @else
            <section class="relative isolate flex min-h-[18rem] items-end overflow-hidden {{ $town->mainPhoto ? 'bg-navy' : 'bg-gradient-to-b from-foam via-teal to-deeper' }} pt-24 pb-16 text-white md:min-h-[24rem]">
                @if ($town->mainPhoto)
                    <x-site.picture :media="$town->mainPhoto" :eager="true" :credit="false" data-main-photo class="absolute inset-0 -z-20 h-full w-full object-cover" />
                    <div class="absolute inset-0 -z-10 bg-gradient-to-t from-navy/80 via-navy/30 to-navy/10" aria-hidden="true"></div>
                    @if (filled($town->mainPhoto->credit))
                        <p class="absolute right-3 bottom-2 text-xs text-white/90">Photo:
                            @if ($town->mainPhoto->credit_url)
                                <a href="{{ $town->mainPhoto->credit_url }}" rel="noopener nofollow" class="underline">{{ $town->mainPhoto->credit }}</a>
                            @else
                                {{ $town->mainPhoto->credit }}
                            @endif
                        </p>
                    @endif
                @else
                    <div class="absolute inset-0 -z-10 bg-gradient-to-t from-navy/60 via-navy/10 to-transparent" aria-hidden="true"></div>
                @endif
                <div class="mx-auto w-full max-w-7xl px-4 md:px-6">
                    <h1 class="max-w-3xl text-4xl font-extrabold leading-tight tracking-tight md:text-6xl">{{ $town->name }}</h1>
                    @if ($town->areas->isNotEmpty())
                        <p class="mt-3 text-base md:text-lg">
                            <span class="font-semibold">Part of:</span>
                            @foreach ($town->areas as $area)
                                <a href="{{ route('areas.show', $area->slug) }}" class="underline decoration-white/50 underline-offset-4 hover:decoration-white">{{ $area->name }}</a>@if (! $loop->last) <span aria-hidden="true">·</span> @endif
                            @endforeach
                        </p>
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
