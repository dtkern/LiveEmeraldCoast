{{-- A beach's conditions in full: alerts, rip currents and surf, water, air, tides, UV, red tide, water quality, then the flag notice. --}}
@php($chip = ['good' => 'bg-emerald-100 text-emerald-900', 'neutral' => 'bg-band text-navy', 'caution' => 'bg-amber-100 text-amber-900', 'danger' => 'bg-red-100 text-red-900'])
<section class="mx-auto mt-12 max-w-7xl px-4 md:px-6" data-beach-conditions>
    <div class="rounded-2xl border border-line p-5 md:p-6">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="text-xl font-bold">{{ $beach ? "Conditions at {$beach->name}" : 'Beach conditions' }}</h2>
            @if ($conditions?->updatedAt)
                <p class="text-sm text-muted-text">Updated {{ $conditions->updatedAt->setTimezone($timezone)->format('g:i A') }}</p>
            @endif
        </div>

        @if ($sponsor)
            @include('site.partials.sponsored-card', ['ad' => $sponsor, 'variant' => 'inline'])
        @endif

        @if ($conditions === null || $conditions->isEmpty())
            <p class="mt-4">Conditions are not available right now.</p>
        @else
            @foreach ($conditions->alerts as $alert)
                <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-red-900" role="note">
                    <p class="font-bold">{{ $alert->event }}</p>
                    @if ($alert->headline !== '')
                        <p class="text-sm">{{ $alert->headline }}</p>
                    @endif
                    @if ($alert->endsAt)
                        <p class="text-sm">Until {{ $alert->endsAt->setTimezone($timezone)->format('D, M j, g:i A') }}</p>
                    @endif
                </div>
            @endforeach

            <dl class="mt-4 grid gap-4 md:grid-cols-2">
                @foreach (['Today' => $conditions->today, 'Tomorrow' => $conditions->tomorrow] as $day => $surf)
                    @if ($surf)
                        <div>
                            <dt class="text-sm font-semibold text-muted-text">{{ $day }}</dt>
                            <dd class="mt-1 flex flex-wrap items-center gap-2">
                                @if ($surf->rip)
                                    <span class="rounded-full px-2.5 py-0.5 text-sm font-bold {{ $chip[$surf->rip->tone()] }}">Rip current: {{ $surf->rip->label() }}</span>
                                @endif
                                @if ($surf->surf)
                                    <span>Surf {{ $surf->surf }}</span>
                                @endif
                            </dd>
                        </div>
                    @endif
                @endforeach

                @if ($conditions->water)
                    <div>
                        <dt class="text-sm font-semibold text-muted-text">Water</dt>
                        <dd class="mt-1">Water {{ round($conditions->water->fahrenheit) }}° at {{ $conditions->water->stationName }}@if ($conditions->today?->waterTemperature), forecast {{ $conditions->today->waterTemperature }}@endif</dd>
                    </div>
                @elseif ($conditions->today?->waterTemperature)
                    <div>
                        <dt class="text-sm font-semibold text-muted-text">Water</dt>
                        <dd class="mt-1">Forecast {{ $conditions->today->waterTemperature }}</dd>
                    </div>
                @endif

                @if ($weather = $conditions->weather)
                    <div>
                        <dt class="text-sm font-semibold text-muted-text">Air</dt>
                        <dd class="mt-1">
                            @if ($weather->temperatureF !== null)
                                {{ $weather->temperatureF }}° {{ $weather->description }}@if ($weather->windMph !== null) · Wind {{ $weather->windMph }} mph {{ $weather->windDirection }}@endif
                            @elseif ($weather->today)
                                {{ $weather->today->name }}: {{ $weather->today->temperatureF }}° {{ $weather->today->shortForecast }}
                            @endif
                        </dd>
                    </div>
                @endif

                @if ($conditions->nextTides !== [])
                    <div>
                        <dt class="text-sm font-semibold text-muted-text">Tides at {{ $conditions->tides?->stationName }}</dt>
                        <dd class="mt-1">
                            <ul>
                                @foreach ($conditions->nextTides as $tide)
                                    <li>{{ $tide->isHigh ? 'High' : 'Low' }} {{ number_format($tide->heightFt, 1) }} ft · {{ $tide->at->setTimezone($timezone)->format('g:i A') }}@if (! $tide->at->setTimezone($timezone)->isSameDay(now($timezone))) <span class="text-muted-text">{{ $tide->at->setTimezone($timezone)->format('D') }}</span>@endif</li>
                                @endforeach
                            </ul>
                        </dd>
                    </div>
                @endif

                @if ($conditions->uv)
                    <div>
                        <dt class="text-sm font-semibold text-muted-text">UV index</dt>
                        <dd class="mt-1"><span class="rounded-full px-2.5 py-0.5 text-sm font-bold {{ $chip[$conditions->uv->level()->tone()] }}">UV {{ $conditions->uv->index }} {{ $conditions->uv->level()->label() }}</span></dd>
                    </div>
                @endif
            </dl>

            @if ($conditions->redTide)
                <p class="mt-4">Red tide: {{ $conditions->redTide->level->label() }} (FWC sample {{ $conditions->redTide->sampledOn->format('M j') }}, {{ $conditions->redTide->location }})</p>
            @endif

            @if ($site = $conditions->waterQualitySite)
                @if (filled($site->results_url))
                    <p class="mt-2">Water quality is sampled at {{ $site->name }} by the Florida Department of Health: <a href="{{ $site->results_url }}" class="font-semibold text-deep underline underline-offset-2" target="_blank" rel="noopener">see the latest results</a></p>
                @else
                    <p class="mt-2">Water quality is sampled at {{ $site->name }} by the Florida Department of Health.</p>
                @endif
            @endif
        @endif

        @include('site.sections.beach_conditions.flag-notice')
        @include('site.partials.conditions-credits')
    </div>
</section>
