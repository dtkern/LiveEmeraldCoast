{{-- Events near the page, as cards: picture, date, title, time and place; then a link to more. --}}
<section class="mx-auto mt-12 max-w-7xl px-4 md:px-6">
    <h2 class="text-2xl font-extrabold tracking-tight">{{ $heading }}</h2>
    @if ($events->isNotEmpty())
        <ul class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($events as $event)
                <li data-area-event>@include('site.partials.event-card', ['event' => $event])</li>
            @endforeach
        </ul>
    @else
        <p class="mt-4">
            No upcoming events are listed for this area yet.
            <a href="{{ route('filament.account.resources.events.create') }}" class="font-semibold text-deep underline underline-offset-4">Know of an event? Share it</a>
        </p>
    @endif
    <p class="mt-4"><a href="{{ $footer['url'] }}" class="font-semibold text-deep underline underline-offset-4">{{ $footer['label'] }}</a></p>
</section>
