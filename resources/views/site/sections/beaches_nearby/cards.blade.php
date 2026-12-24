{{-- The beaches nearest the page, as cards: name, town, distance and today's rip current risk. --}}
<section class="mx-auto mt-12 max-w-7xl px-4 md:px-6">
    <h2 class="text-2xl font-extrabold tracking-tight">Beaches nearby</h2>
    @if ($rows !== [])
        <ul class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($rows as $row)
                <li class="rounded-2xl border border-line bg-white p-5" data-nearby-beach>
                    <h3 class="text-lg font-bold"><a href="{{ route('beaches.show', $row['beach']->slug) }}" class="hover:underline">{{ $row['beach']->name }}</a></h3>
                    <p class="mt-1 text-sm text-muted-text">{{ $row['beach']->town->name }}@if ($row['miles'] !== null) · {{ $row['miles'] }}@endif</p>
                    @if ($row['rip'])
                        <p class="mt-3">@include('site.partials.rip-chip', ['rip' => $row['rip']])</p>
                    @endif
                </li>
            @endforeach
        </ul>
        @include('site.partials.rip-credit', ['rows' => $rows])
    @else
        <p class="mt-4">No beaches to show here.</p>
    @endif
</section>
