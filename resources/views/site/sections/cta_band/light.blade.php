@if ($data['headline'])
    <section class="mt-12 bg-band">
        <div class="mx-auto flex max-w-7xl flex-col gap-4 px-4 py-10 md:flex-row md:items-center md:justify-between md:px-6">
            <div>
                <h2 class="text-2xl font-extrabold tracking-tight">{{ $data['headline'] }}</h2>
                @if ($data['text'])
                    <p class="mt-1 text-muted-text">{{ $data['text'] }}</p>
                @endif
            </div>
            @if ($data['cta_label'] && $data['cta_url'])
                <a href="{{ $data['cta_url'] }}"@if ($rel = App\Support\SafeLink::rel($data['cta_url'], $context->sponsored)) rel="{{ $rel }}"@endif class="inline-block shrink-0 rounded-full bg-navy px-5 py-2.5 text-sm font-bold text-white hover:bg-deeper">{{ $data['cta_label'] }}</a>
            @endif
        </div>
    </section>
@endif
