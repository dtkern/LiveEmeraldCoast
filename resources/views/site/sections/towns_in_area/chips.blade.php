@php($links = Route::has('towns.show'))
@if ($area && $towns)
    <section class="mx-auto mt-12 max-w-7xl px-4 md:px-6">
        <h2 class="text-lg font-bold">Nearby in the {{ $area->name }} area</h2>
        <ul class="mt-3 flex flex-wrap gap-2">
            @foreach ($towns as $row)
                <li>
                    @if ($links)
                        <a href="{{ route('towns.show', $row['town']->slug) }}" class="inline-block rounded-full bg-band px-3 py-1.5 text-sm font-semibold hover:bg-foam">{{ $row['town']->name }}@if ($row['miles'] !== null)<span class="text-muted-text"> · {{ $row['miles'] }} mi</span>@endif</a>
                    @else
                        <span class="inline-block rounded-full bg-band px-3 py-1.5 text-sm font-semibold">{{ $row['town']->name }}@if ($row['miles'] !== null)<span class="text-muted-text"> · {{ $row['miles'] }} mi</span>@endif</span>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
@endif
