{{-- Who to credit for the rip current chips above, when any is shown. --}}
@if (collect($rows)->contains(fn (array $row): bool => $row['rip'] !== null))
    <p class="mt-4 text-xs text-muted-text">Rip current risk: {{ \App\Enums\ImportSource::NwsSurfZone->credit() }}.</p>
@endif
