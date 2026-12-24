{{-- The plain-text part of an issue: text/plain, so every value is printed raw ({!! !!}); escaping would break the links (&amp;) and the names (&#039;). --}}
@php($dayNames = ['friday' => 'Friday', 'saturday' => 'Saturday', 'sunday' => 'Sunday', 'next_week' => 'Next week'])
{!! $siteName !!} · {!! $c->home->name !!} edition · {!! $c->editionDate !!}

@foreach (array_filter([$c->noteForAll, $c->homeNote]) as $note)
{!! \App\Support\PlainText::fromHtml($note) !!}
(From the editor)

@endforeach
@if ($c->homeAd !== null)
SPONSORED: {!! $c->homeAd->headline !!}. {!! $c->homeAd->body !!}
{!! $links->to($c->homeAd->url, 'ad:'.$c->homeAd->houseAdId, $c->homeAd->houseAdId) !!}

@endif
@if ($c->events !== [])
EVENTS
@foreach ($c->events as $day => $rows)

{!! $dayNames[$day] !!}
@foreach ($rows as $row)
- {!! $row->timeLabel !!} · {!! $row->title !!} · {!! $row->townName !!}
  {!! $links->to($row->url, 'event:'.$row->id) !!}
@endforeach
@endforeach
@if ($c->hasMoreEvents())

See all {!! $c->totalEvents !!} events: {!! $links->to($c->eventsUrl, 'see-all') !!}
@endif

@endif
@if ($c->places !== [])
PLACES TO TRY
@foreach ($c->places as $place)
- {!! $place->name !!} · {!! $place->kindLabel !!} · {!! $place->townName !!}
  {!! $links->to($place->url, 'place:'.$place->id) !!}
@endforeach

@endif
@if ($c->activity !== null)
THINGS TO DO
- {!! $c->activity->title !!}{!! $c->activity->details !== '' ? ' · '.$c->activity->details : '' !!}
  {!! $links->to($c->activity->url, 'activity:'.$c->activity->id) !!}

@endif
@if ($c->outlook !== [])
BEACH & WEATHER
@foreach ($c->outlook as $day)
- {!! $day->label !!}: {!! $day->highF !!}°, {!! $day->shortForecast !!}{!! $day->rip !== null ? ', '.$day->rip->label().' rip risk' : '' !!}
@endforeach
Check the posted flag at the beach.

@endif
@foreach ($c->extraBlocks as $block)
YOUR {!! mb_strtoupper($block->areaName) !!} EXTRAS
@if ($block->noteHtml !== null)
{!! \App\Support\PlainText::fromHtml($block->noteHtml) !!}
(From the editor)
@endif
@if ($block->ad !== null)
SPONSORED: {!! $block->ad->headline !!}. {!! $block->ad->body !!}
{!! $links->to($block->ad->url, 'ad:'.$block->ad->houseAdId, $block->ad->houseAdId) !!}
@endif

@endforeach
---
You get the {!! $c->home->name !!} edition{!! $c->extras === [] ? '' : ' plus '.implode(', ', array_map(fn ($area) => $area->name, $c->extras)) !!}.
Change your areas: {!! $links->changeAreas() !!}
Unsubscribe: {!! $links->unsubscribe() !!}
{!! $siteName !!}{!! $postalAddress !== '' ? ' · '.$postalAddress : '' !!}
