@props(['town'])
{{-- One row across the bottom of the hero; nothing when the provider has no snapshot. --}}
@inject('conditions', 'App\Contracts\ConditionsProvider')
@if ($snapshot = $conditions->forTown($town))
    <div data-conditions-strip class="absolute inset-x-0 bottom-0 bg-navy/55 text-white">
        <ul class="mx-auto flex max-w-7xl items-center gap-6 overflow-x-auto whitespace-nowrap px-4 py-2.5 text-sm md:px-6" aria-label="Conditions in {{ $snapshot->townName }}">
            @foreach ($snapshot->items as $item)
                <li @class(['font-bold text-flag-green' => $item->tone === 'good', 'font-bold text-amber-300' => $item->tone === 'caution', 'font-bold text-red-300' => $item->tone === 'danger'])>
                    <span class="sr-only">{{ $item->label }}:</span> {{ $item->value }}
                </li>
            @endforeach
        </ul>
    </div>
@endif
