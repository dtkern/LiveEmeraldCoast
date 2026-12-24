{{-- "Report a problem" on a place page (open after a report, with the thanks or the errors; other notices, such as the newsletter's, leave it closed), and the business's "Claim this page" link while nobody manages it. --}}
@php
    $reported = session()->has(\App\Http\Controllers\Site\PlaceReportController::REPORTED);
    $open = $reported || $errors->hasAny(['reason', 'note']);
@endphp
<div id="report" class="scroll-mt-24">
    @if ($reported && session('status'))
        <p class="mb-4 rounded-xl bg-band px-4 py-3 font-semibold text-deeper" role="status">{{ session('status') }}</p>
    @endif
    <details class="rounded-2xl border border-line p-4" @if ($open) open @endif>
        <summary class="cursor-pointer font-semibold text-deep">Report a problem</summary>
        <form method="POST" action="{{ route('places.report', $place->slug) }}" class="mt-4 space-y-4">
            @csrf
            <fieldset>
                <legend class="text-sm font-semibold">What's wrong?</legend>
                <div class="mt-2 space-y-2">
                    @foreach (\App\Enums\PlaceReportReason::cases() as $reason)
                        <label class="flex items-center gap-2">
                            <input type="radio" name="reason" value="{{ $reason->value }}" @checked(old('reason') === $reason->value) required class="text-deep">
                            <span>{{ $reason->label() }}</span>
                        </label>
                    @endforeach
                </div>
                @error('reason')
                    <p class="mt-1 text-sm font-semibold text-red-700">{{ $message }}</p>
                @enderror
            </fieldset>
            <div>
                <label for="report-note" class="text-sm font-semibold">Anything we should know? <span class="font-normal text-muted-text">(optional)</span></label>
                <textarea id="report-note" name="note" rows="3" maxlength="{{ \App\Actions\PlaceReport\ReportPlaceAction::NOTE_MAX }}" class="mt-1 block w-full rounded-xl border border-line p-3">{{ old('note') }}</textarea>
                @error('note')
                    <p class="mt-1 text-sm font-semibold text-red-700">{{ $message }}</p>
                @enderror
            </div>
            <div class="absolute -left-[10000px] h-px w-px overflow-hidden" aria-hidden="true">
                <label for="report-website">Website</label>
                <input id="report-website" type="text" name="website" value="" tabindex="-1" autocomplete="off">
            </div>
            <button type="submit" class="rounded-full bg-deep px-5 py-2.5 font-bold text-white hover:bg-deeper">Send report</button>
        </form>
    </details>
    @if ($place->claimed_by_id === null)
        <p class="mt-4 text-sm">
            Is this your business?
            <a href="{{ url('/account/places/claim/'.$place->slug) }}" class="font-semibold text-deep underline underline-offset-4">Claim this page</a>
            to keep its hours, phone and photo up to date.
        </p>
    @endif
</div>
