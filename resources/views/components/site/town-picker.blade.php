@props(['overHero' => false])
{{-- The visitor's town. A <details> with a plain form, so it works without JavaScript; with it, choosing a town submits right away. --}}
@inject('currentTown', 'App\Services\Location\CurrentTown')
@inject('areaRepository', 'App\Repositories\AreaRepository')
@php($town = $currentTown->town())
@if ($town)
    <details class="relative" data-current-town="{{ $town->slug }}">
        <summary class="cursor-pointer list-none rounded-full px-3 py-1 text-sm font-semibold [&::-webkit-details-marker]:hidden {{ $overHero ? 'bg-white/20' : 'bg-band' }}">
            <span aria-hidden="true">📍</span> {{ $town->name }} <span aria-hidden="true">▾</span>
            <span class="sr-only">(change town)</span>
        </summary>
        <form method="POST" action="{{ route('town.choose') }}" class="absolute right-0 z-50 mt-2 w-64 rounded-lg bg-white p-3 text-navy shadow-lg" x-data>
            @csrf
            <label for="town-picker" class="block text-sm font-bold">Your town</label>
            <select id="town-picker" name="town" class="mt-1 w-full rounded border border-line px-2 py-1.5" x-on:change="$el.form.submit()">
                @foreach ($areaRepository->ordered() as $area)
                    <optgroup label="{{ $area->name }}">
                        @foreach ($area->towns as $option)
                            <option value="{{ $option->slug }}" @selected($option->is($town))>{{ $option->name }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
            <button type="submit" class="mt-2 w-full rounded-full bg-navy px-3 py-1.5 text-sm font-semibold text-white">Show this town</button>
        </form>
    </details>
@endif
