@php($links = Route::has('towns.show'))
@if ($area && $towns)
    <section class="mx-auto mt-12 max-w-7xl px-4 md:px-6">
        <h2 class="text-2xl font-extrabold tracking-tight">Towns in the {{ $area->name }} area</h2>
        <ul class="mt-4 grid gap-x-6 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($towns as $row)
                <li class="flex items-baseline justify-between gap-3 border-b border-line py-3">
                    @if ($links)
                        <a href="{{ route('towns.show', $row['town']->slug) }}" class="font-bold hover:underline">{{ $row['town']->name }}</a>
                    @else
                        <span class="font-bold">{{ $row['town']->name }}</span>
                    @endif
                    @if ($row['miles'] !== null)
                        <span class="text-sm text-muted-text">{{ $row['miles'] }} mi</span>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
@endif
