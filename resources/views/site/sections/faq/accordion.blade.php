@php($items = array_values(array_filter(is_array($data['items']) ? $data['items'] : [], fn ($item) => is_array($item) && filled($item['question'] ?? null))))
@if ($items)
    <section class="mx-auto mt-12 max-w-3xl px-4">
        @if ($data['heading'])
            <h2 class="text-2xl font-extrabold tracking-tight">{{ $data['heading'] }}</h2>
        @endif
        <div class="mt-4 divide-y divide-line border-y border-line">
            @foreach ($items as $item)
                <details class="group py-4">
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-bold [&::-webkit-details-marker]:hidden">
                        {{ $item['question'] }}
                        <span class="text-deep transition group-open:rotate-45" aria-hidden="true">+</span>
                    </summary>
                    <div class="prose-coast mt-2">{!! $item['answer_html'] ?? '' !!}</div>
                </details>
            @endforeach
        </div>
    </section>
@endif
