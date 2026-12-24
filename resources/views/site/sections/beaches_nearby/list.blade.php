{{-- The beaches nearest the page, as a compact list. --}}
<section class="mx-auto mt-12 max-w-7xl px-4 md:px-6">
    <h2 class="text-2xl font-extrabold tracking-tight">Beaches nearby</h2>
    @if ($rows !== [])
        <ul class="mt-4 grid gap-x-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($rows as $row)
                <li class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 border-b border-line py-3" data-nearby-beach>
                    <span>
                        <a href="{{ route('beaches.show', $row['beach']->slug) }}" class="font-bold hover:underline">{{ $row['beach']->name }}</a>
                        <span class="text-sm text-muted-text">· {{ $row['beach']->town->name }}</span>
                    </span>
                    <span class="flex items-center gap-2 text-sm text-muted-text">
                        @include('site.partials.rip-chip', ['rip' => $row['rip']])
                        @if ($row['miles'] !== null)<span>{{ $row['miles'] }}</span>@endif
                    </span>
                </li>
            @endforeach
        </ul>
        @include('site.partials.rip-credit', ['rows' => $rows])
    @else
        <p class="mt-4">No beaches to show here.</p>
    @endif
</section>
