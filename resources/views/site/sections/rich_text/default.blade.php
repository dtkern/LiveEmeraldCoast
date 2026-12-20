@if ($data['html'])
    <section @if ($data['anchor']) id="{{ $data['anchor'] }}" @endif class="mx-auto mt-12 max-w-7xl px-4 md:px-6">
        <div class="prose-coast max-w-3xl">{!! $data['html'] !!}</div>
    </section>
@endif
