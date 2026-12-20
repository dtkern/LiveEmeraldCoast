{{-- A page built from sections. A first `hero` section goes under the header (and the conditions strip); the rest follow. --}}
@inject('renderer', 'App\Services\Content\SectionRenderer')
@php($sections = $page->sections ?? [])
@php($leadsWithHero = ($sections[0]['type'] ?? null) === 'hero')
<x-site::app :title="$page->title" :seo="$seo ?? null">
    @if ($leadsWithHero)
        <x-slot:hero>{{ $renderer->render([$sections[0]], $context) }}</x-slot:hero>
    @else
        <div class="mx-auto max-w-7xl px-4 pt-10 md:px-6">
            <h1 class="text-3xl font-extrabold tracking-tight md:text-5xl">{{ $page->title }}</h1>
        </div>
    @endif

    @if ($page->sponsored_by)
        <p class="mx-auto mt-6 max-w-7xl px-4 text-xs font-bold uppercase tracking-widest text-muted-text md:px-6">Sponsored by {{ $page->sponsored_by }}</p>
    @endif

    {{ $renderer->render($leadsWithHero ? array_slice($sections, 1) : $sections, $context) }}
</x-site::app>
