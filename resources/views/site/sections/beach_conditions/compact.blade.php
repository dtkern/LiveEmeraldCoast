{{-- One row of a beach's conditions, linking to its page, and the flag notice. --}}
@php($tones = ['good' => 'text-emerald-800', 'neutral' => '', 'caution' => 'text-amber-800', 'danger' => 'text-red-800'])
<section class="mx-auto mt-12 max-w-7xl px-4 md:px-6" data-beach-conditions>
    <div class="rounded-2xl border border-line p-5">
        @if ($beach)
            <h2 class="text-lg font-bold">
                @if (Route::has('beaches.show'))
                    <a href="{{ route('beaches.show', $beach->slug) }}" class="hover:underline">Conditions at {{ $beach->name }}</a>
                @else
                    Conditions at {{ $beach->name }}
                @endif
            </h2>
        @else
            <h2 class="text-lg font-bold">Beach conditions</h2>
        @endif

        @if ($sponsor)
            @include('site.partials.sponsored-card', ['ad' => $sponsor, 'variant' => 'inline'])
        @endif

        @if ($items !== [])
            <ul class="mt-3 flex flex-wrap gap-x-6 gap-y-2">
                @foreach ($items as $item)
                    <li class="font-semibold {{ $tones[$item->tone] ?? '' }}">@unless (Str::startsWith(Str::lower($item->value), Str::lower($item->label)))<span class="sr-only">{{ $item->label }}:</span> @endunless{{ $item->value }}</li>
                @endforeach
            </ul>
        @else
            <p class="mt-3">Conditions are not available right now.</p>
        @endif

        @include('site.sections.beach_conditions.flag-notice')
        @include('site.partials.conditions-credits')
    </div>
</section>
