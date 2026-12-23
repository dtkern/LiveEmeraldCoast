{{-- The full newsletter signup: email, the home area, extra areas and the hidden field only bots fill. --}}
@inject('currentTown', 'App\Services\Location\CurrentTown')
@php($town = $currentTown->town())
@php($chosen = old('home_area_id', $town ? $areas->first(fn ($area) => $area->towns->contains('id', $town->id))?->id : null))
@php($extra = array_map('strval', (array) old('extra_area_ids', [])))
<x-site::app title="Newsletter" :seo="$seo">
    <div id="newsletter" class="mx-auto max-w-2xl px-4 pt-10 md:px-6">
        <h1 class="text-3xl font-extrabold tracking-tight md:text-5xl">The weekend, in your inbox</h1>
        <p class="mt-3 text-muted-text">This weekend's events, beach conditions and new places on the Emerald Coast, every Thursday. Free, and you can unsubscribe any time.</p>

        @if (session('status') === App\Http\Controllers\Site\NewsletterController::THANKS)
            <p role="status" class="mt-6 rounded-lg bg-band px-4 py-3 font-semibold">{{ session('status') }}</p>
        @endif

        <form method="POST" action="{{ route('newsletter.store') }}" class="mt-8 space-y-6" novalidate>
            @csrf
            <div>
                <label for="signup-email" class="block font-bold">Email</label>
                <input id="signup-email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email"
                    class="mt-1 w-full rounded-lg border border-line px-3 py-2"
                    @error('email') aria-invalid="true" aria-describedby="signup-email-error" @enderror>
                @error('email')
                    <p id="signup-email-error" class="mt-1 text-sm font-semibold text-red-800">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="signup-area" class="block font-bold">Your area</label>
                <select id="signup-area" name="home_area_id" class="mt-1 w-full rounded-lg border border-line px-3 py-2">
                    @foreach ($areas as $area)
                        <option value="{{ $area->id }}" @selected((string) $chosen === (string) $area->id)>{{ $area->name }}</option>
                    @endforeach
                </select>
                @error('home_area_id')
                    <p class="mt-1 text-sm font-semibold text-red-800">{{ $message }}</p>
                @enderror
            </div>

            <fieldset>
                <legend class="font-bold">Also send me</legend>
                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                    @foreach ($areas as $area)
                        <label class="flex items-center gap-2">
                            <input type="checkbox" name="extra_area_ids[]" value="{{ $area->id }}" @checked(in_array((string) $area->id, $extra, true)) class="size-4">
                            {{ $area->name }}
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div class="absolute -left-[10000px] h-px w-px overflow-hidden" aria-hidden="true">
                <label for="signup-website">Website</label>
                <input id="signup-website" type="text" name="website" value="" tabindex="-1" autocomplete="off">
            </div>

            <button type="submit" class="rounded-full bg-teal px-6 py-3 font-bold text-navy hover:bg-seafoam">Sign me up</button>
        </form>
    </div>
</x-site::app>
