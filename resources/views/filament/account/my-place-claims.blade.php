{{-- Under "My places": the member's claims that wait for the editor or were not approved. --}}
@if ($claims->isNotEmpty())
    <section class="mt-6" aria-labelledby="my-claims">
        <h2 id="my-claims" class="text-base font-semibold">Your requests</h2>
        <ul class="mt-2 divide-y divide-gray-200 rounded-xl border border-gray-200 bg-white dark:divide-white/10 dark:border-white/10 dark:bg-gray-900">
            @foreach ($claims as $claim)
                <li class="px-4 py-3">
                    <span class="font-medium">{{ $claim->place->name }}</span>
                    <span class="text-sm text-gray-600 dark:text-gray-400">· {{ $claim->status->label() }}</span>
                    @if ($claim->review_note)
                        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Note from the editor: {{ $claim->review_note }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
@endif
