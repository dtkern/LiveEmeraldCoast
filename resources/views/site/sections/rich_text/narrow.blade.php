@if ($data['html'])
    <section @if ($data['anchor']) id="{{ $data['anchor'] }}" @endif class="mx-auto mt-12 max-w-2xl px-4">
        <div class="prose-coast text-lg">{!! $data['html'] !!}</div>
    </section>
@endif
