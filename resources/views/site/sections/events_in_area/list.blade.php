{{-- Events near the page, as a compact list: date, title, time and place; then a link to more. --}}
@php($zone = \App\Support\EventTimes::zone())
<section class="mx-auto mt-12 max-w-7xl px-4 md:px-6">
    <h2 class="text-2xl font-extrabold tracking-tight">{{ $heading }}</h2>
    @if ($events->isNotEmpty())
        <ul class="mt-4 divide-y divide-line rounded-2xl border border-line bg-white">
            @foreach ($events as $event)
                @php($start = $event->starts_at->setTimezone($zone))
                <li class="flex gap-4 p-4" data-area-event>
                    <p class="w-14 shrink-0 text-center">
                        <span class="block text-xs font-bold uppercase tracking-widest text-deep">{{ $start->format('M') }}</span>
                        <span class="block text-2xl font-extrabold leading-none text-navy">{{ $start->format('j') }}</span>
                    </p>
                    <div class="min-w-0">
                        <h3 class="font-bold leading-snug"><a href="{{ route('events.show', $event->slug) }}" class="hover:underline">{{ $event->title }}</a></h3>
                        <p class="mt-1 text-sm text-muted-text">
                            {{ $start->format('D') }} · {{ $event->is_all_day ? 'All day' : $start->format('g:i A') }} · {{ collect([filled($event->venue_name) ? $event->venue_name : null, $event->town->name])->filter()->implode(' · ') }}
                        </p>
                    </div>
                </li>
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
