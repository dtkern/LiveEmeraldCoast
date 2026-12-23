{{-- Inside "Read reports" on the owner's Reports list: each open report on the place, newest first, with what the visitor wrote. --}}
<ul class="divide-y divide-gray-200 dark:divide-white/10">
    @foreach ($reports as $report)
        <li class="py-3">
            <p class="font-medium">{{ $report->reason->label() }}</p>
            <p class="mt-1 text-sm">{{ $report->note ?? 'No note' }}</p>
            <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">{{ $report->created_at->timezone((string) config('lec.display_timezone'))->format('M j, Y g:i A') }}</p>
        </li>
    @endforeach
</ul>
