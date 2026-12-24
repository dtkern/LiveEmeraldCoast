{{-- Every visible beach on one map, then by area: town, distance from the visitor's town and today's rip current risk. --}}
@php($drawn = [])
<x-site::app title="Emerald Coast beaches" :seo="$seo">
    <div class="mx-auto max-w-7xl px-4 pt-10 md:px-6">
        <h1 class="text-3xl font-extrabold tracking-tight md:text-5xl">Beaches</h1>
        <p class="mt-3 max-w-2xl text-muted-text">Rip current risk, water temperature and every public access, from Panama City to Pensacola.</p>

        <x-site.map class="mt-6" label="Map of Emerald Coast beaches" :lat="30.35" :lng="-86.45" :zoom="9" list="beach-list" cluster-noun="beaches" />
    </div>

    <div id="beach-list">
        @foreach ($groups as $group)
            <section class="mx-auto mt-10 max-w-7xl px-4 md:px-6" data-area="{{ $group['slug'] }}">
                <h2 class="text-2xl font-extrabold tracking-tight">{{ $group['name'] }}</h2>
                <ul class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($group['rows'] as $row)
                        @php($beach = $row['beach'])
                        @php($first = ! in_array($beach->id, $drawn, true))
                        @php($drawn[] = $beach->id)
                        <li class="rounded-2xl border border-line bg-white p-5" @if ($first) data-marker data-lat="{{ (float) $beach->latitude }}" data-lng="{{ (float) $beach->longitude }}" data-title="{{ $beach->name }}" @endif>
                            <div data-popup>
                                <h3 class="text-lg font-bold"><a href="{{ route('beaches.show', $beach->slug) }}" class="hover:underline">{{ $beach->name }}</a></h3>
                                <p class="mt-1 text-sm text-muted-text">{{ $beach->town->name }}@if ($row['miles'] !== null) · {{ $row['miles'] }}@endif</p>
                                @if ($row['rip'])
                                    <p class="mt-3">@include('site.partials.rip-chip', ['rip' => $row['rip']])</p>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
        <div class="mx-auto max-w-7xl px-4 md:px-6">
            @include('site.partials.rip-credit', ['rows' => collect($groups)->flatMap(fn (array $group): array => $group['rows'])->all()])
        </div>
    </div>
</x-site::app>
