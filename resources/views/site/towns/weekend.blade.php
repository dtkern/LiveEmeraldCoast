{{-- "This weekend in {town}": the weekend's events of the town and nearby towns, by day. --}}
<x-site::app :title="'This weekend in '.$town->name" :seo="$seo">
    <x-slot:hero>
        <section class="relative isolate overflow-hidden bg-gradient-to-b from-foam via-teal to-deeper pt-24 pb-12 text-white">
            <div class="absolute inset-0 -z-10 bg-gradient-to-t from-navy/60 via-navy/10 to-transparent" aria-hidden="true"></div>
            <div class="mx-auto w-full max-w-7xl px-4 md:px-6">
                <h1 class="max-w-3xl text-4xl font-extrabold leading-tight tracking-tight md:text-5xl">This weekend in {{ $town->name }}</h1>
                <p class="mt-3 text-base font-semibold md:text-lg">{{ $label }} · Events in {{ $town->name }} and nearby towns</p>
            </div>
        </section>
    </x-slot:hero>

    <div class="mx-auto mt-8 max-w-4xl px-4 md:px-6">
        @forelse ($days as $day => $rows)
            <section class="mt-8 first:mt-0" aria-labelledby="weekend-{{ strtolower($day) }}">
                <h2 id="weekend-{{ strtolower($day) }}" class="text-xl font-extrabold text-navy">{{ $day }}</h2>
                <div class="mt-3 grid gap-3">
                    @foreach ($rows as $row)
                        @include('site.partials.event-card', ['event' => $row['event'], 'note' => $row['through']])
                    @endforeach
                </div>
            </section>
        @empty
            <p class="text-muted-text">Nothing is listed for this weekend yet.</p>
        @endforelse

        <p class="mt-10"><a href="{{ $allEventsUrl }}" class="font-semibold text-deep underline underline-offset-4">All upcoming events</a></p>
    </div>
</x-site::app>
