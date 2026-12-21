{{-- Today's rip current risk as a small chip, when known. --}}
@if ($rip)
    @php($chipTones = ['good' => 'bg-emerald-50 text-emerald-800', 'caution' => 'bg-amber-50 text-amber-800', 'danger' => 'bg-red-50 text-red-800'])
    <span class="inline-block rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $chipTones[$rip->tone()] ?? 'bg-band text-deeper' }}">Rip current: {{ $rip->label() }}</span>
@endif
