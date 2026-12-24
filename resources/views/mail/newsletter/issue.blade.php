{{--
    One subscriber's newsletter issue, layout B (docs/superpowers/specs/mockups/newsletter-email-layout.html):
    tables with inline styles, 600 px wide, system fonts, the site's palette. Every link goes through
    $links (tracked for subscribers, direct for previews). Empty parts render nothing. Keep it lean:
    Gmail clips an email past about 102 KB (IssueEmailTest keeps it under 90 KB).
--}}
@php
    $font = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
    $h = 'margin:0 0 8px;font-size:13px;letter-spacing:.06em;text-transform:uppercase;color:#0a6f73;';
    $muted = 'color:#557079;';
    $link = 'color:#0a6f73;font-weight:600;';
    $dayNames = ['friday' => 'Friday', 'saturday' => 'Saturday', 'sunday' => 'Sunday', 'next_week' => 'Next week'];
    $ripColors = ['low' => '#2e9e4f', 'moderate' => '#c98a00', 'high' => '#c0392b'];
    $extrasNames = array_map(fn ($area) => $area->name, $c->extras);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="light">
<title>{{ $siteName }} · {{ $c->home->name }} edition</title>
</head>
<body style="margin:0;padding:0;background:#eef7f6;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#eef7f6;">
<tr><td align="center" style="padding:16px 8px;">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:10px;font-family:{{ $font }};font-size:15px;line-height:1.45;color:#0c2d3a;">
<tr><td style="background:#0c2d3a;border-radius:10px 10px 0 0;padding:16px 20px;">
<div style="font-size:18px;font-weight:700;color:#ffffff;">{{ $siteName }}</div>
<div style="font-size:13px;color:#a8ece3;">{{ $c->home->name }} edition · {{ $c->editionDate }}</div>
</td></tr>
@if ($c->noteForAll !== null)
@include('mail.newsletter.partials.note', ['html' => $c->noteForAll, 'image' => $c->noteForAllImage])
@endif
@if ($c->homeNote !== null)
@include('mail.newsletter.partials.note', ['html' => $c->homeNote, 'image' => $c->homeNoteImage])
@endif
@if ($c->homeAd !== null)
@include('mail.newsletter.partials.ad', ['ad' => $c->homeAd])
@endif
@if ($c->events !== [])
<tr><td style="padding:16px 20px 4px;">
<h2 style="{{ $h }}">Events</h2>
@foreach ($c->events as $day => $rows)
<h3 style="margin:14px 0 4px;font-size:16px;color:#0c2d3a;">{{ $dayNames[$day] }}</h3>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
@foreach ($rows as $row)
@if ($row->withThumb)
<tr><td width="76" style="padding:6px 0;border-bottom:1px solid #e6efef;vertical-align:top;">
@if ($row->imageUrl !== null)
<img src="{{ $row->imageUrl }}" width="64" height="52" alt="" style="display:block;border-radius:6px;">
@else
<div style="width:64px;height:52px;border-radius:6px;background:#0a6f73;color:#ffffff;text-align:center;font-size:11px;line-height:1.2;"><div style="padding-top:8px;">{{ $row->tileWeekday }}</div><div style="font-size:18px;font-weight:700;">{{ $row->tileDay }}</div></div>
@endif
</td><td style="padding:6px 0;border-bottom:1px solid #e6efef;vertical-align:top;"><a href="{{ $links->to($row->url, 'event:'.$row->id) }}" style="color:#0c2d3a;font-weight:700;text-decoration:none;">{{ $row->title }}</a><div style="font-size:13px;{{ $muted }}">{{ $row->timeLabel }} · {{ $row->townName }}</div></td></tr>
@else
<tr><td colspan="2" style="padding:5px 0;border-bottom:1px solid #e6efef;font-size:14px;"><span style="{{ $muted }}">{{ $row->timeLabel }}</span> · <a href="{{ $links->to($row->url, 'event:'.$row->id) }}" style="color:#0c2d3a;text-decoration:none;">{{ $row->title }}</a> <span style="{{ $muted }}">· {{ $row->townName }}</span></td></tr>
@endif
@endforeach
</table>
@endforeach
@if ($c->hasMoreEvents())
<p style="margin:10px 0 0;"><a href="{{ $links->to($c->eventsUrl, 'see-all') }}" style="{{ $link }}">See all {{ $c->totalEvents }} events →</a></p>
@endif
</td></tr>
@endif
@if ($c->places !== [])
<tr><td style="padding:16px 20px 4px;">
<h2 style="{{ $h }}">Places to try</h2>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
@foreach ($c->places as $place)
<td width="33%" style="vertical-align:top;padding:0 {{ $loop->last ? 0 : 8 }}px 0 0;">
<a href="{{ $links->to($place->url, 'place:'.$place->id) }}" style="color:#0c2d3a;text-decoration:none;">
@if ($place->imageUrl !== null)
<img src="{{ $place->imageUrl }}" width="180" alt="" style="display:block;width:100%;height:auto;border-radius:6px;">
<div style="font-size:14px;font-weight:700;margin-top:4px;">{{ $place->name }}</div>
<div style="font-size:12px;{{ $muted }}">{{ $place->kindLabel }} · {{ $place->townName }}</div>
@else
<div style="background:#eef7f6;border-top:3px solid #13a89e;border-radius:6px;padding:10px;"><div style="font-size:14px;font-weight:700;">{{ $place->name }}</div><div style="font-size:12px;{{ $muted }}">{{ $place->kindLabel }} · {{ $place->townName }}</div></div>
@endif
</a></td>
@endforeach
</tr></table>
</td></tr>
@endif
@if ($c->activity !== null)
<tr><td style="padding:16px 20px 4px;">
<h2 style="{{ $h }}">Things to do</h2>
<a href="{{ $links->to($c->activity->url, 'activity:'.$c->activity->id) }}" style="color:#0c2d3a;text-decoration:none;">
@if ($c->activity->imageUrl !== null)
<img src="{{ $c->activity->imageUrl }}" width="560" alt="" style="display:block;width:100%;height:auto;border-radius:8px;">
@endif
<div style="font-size:16px;font-weight:700;margin-top:6px;">{{ $c->activity->title }}</div>
<div style="font-size:13px;{{ $muted }}">{{ $c->activity->details !== '' ? $c->activity->details.' · ' : '' }}{{ $c->activity->townName }}</div>
</a>
</td></tr>
@endif
@if ($c->outlook !== [])
<tr><td style="padding:16px 20px 4px;">
<h2 style="{{ $h }}">Beach &amp; weather</h2>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
@foreach ($c->outlook as $day)
<td width="33%" style="padding:0 {{ $loop->last ? 0 : 6 }}px 0 0;vertical-align:top;"><div style="background:#eef7f6;border-radius:8px;padding:8px;text-align:center;font-size:13px;">{{ $day->label }}<div style="font-size:18px;font-weight:700;">{{ $day->highF }}°</div>{{ $day->shortForecast }}@if ($day->rip !== null)<div style="margin-top:2px;"><span style="color:{{ $ripColors[$day->rip->value] }};">●</span> {{ $day->rip->label() }} rip risk</div>@endif</div></td>
@endforeach
</tr></table>
<p style="margin:8px 0 0;font-size:13px;{{ $muted }}">Check the posted flag at the beach.</p>
</td></tr>
@endif
@foreach ($c->extraBlocks as $block)
<tr><td style="padding:16px 20px 4px;background:#f7fbfb;">
<h2 style="{{ $h }}">Your {{ $block->areaName }} extras</h2>
</td></tr>
@if ($block->noteHtml !== null)
@include('mail.newsletter.partials.note', ['html' => $block->noteHtml, 'image' => $block->noteImageUrl, 'background' => '#f7fbfb'])
@endif
@if ($block->ad !== null)
@include('mail.newsletter.partials.ad', ['ad' => $block->ad, 'background' => '#f7fbfb'])
@endif
@endforeach
<tr><td style="background:#0c2d3a;border-radius:0 0 10px 10px;padding:14px 20px;font-size:12px;line-height:1.6;color:#a8ece3;">
You get the {{ $c->home->name }} edition{{ $extrasNames === [] ? '' : ' plus '.implode(', ', $extrasNames) }}.
<a href="{{ $links->changeAreas() }}" style="color:#ffffff;">Change your areas</a> · <a href="{{ $links->unsubscribe() }}" style="color:#ffffff;">Unsubscribe</a><br>
{{ $siteName }}@if ($postalAddress !== '') · {!! nl2br(e($postalAddress)) !!}@endif
</td></tr>
</table>
</td></tr>
</table>
@if ($links->openPixel() !== null)
<img src="{{ $links->openPixel() }}" width="1" height="1" alt="" style="display:block;border:0;">
@endif
</body>
</html>
