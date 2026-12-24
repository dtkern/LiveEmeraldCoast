{{-- The signed "change your areas" page linked from every issue: the home area and the extra ones, for a subscribed address only. --}}
@php($extra = array_map('strval', (array) old('extra_area_ids', $subscriber->extraAreas->pluck('id')->all())))
@php($home = (string) old('home_area_id', $subscriber->home_area_id))
<x-site::app title="Your newsletter areas" :seo="$seo">
    <div class="mx-auto max-w-2xl px-4 pt-10 md:px-6">
        <h1 class="text-3xl font-extrabold tracking-tight md:text-5xl">Your newsletter areas</h1>

        @if (! $subscribed)
            <p class="mt-3">{{ "This address isn't getting the newsletter." }}</p>
            <p class="mt-3"><a href="{{ route('newsletter.show') }}" class="font-semibold text-deep underline">Sign up again</a></p>
        @else
            <p class="mt-3 text-muted-text">The newsletter for <strong class="text-navy">{{ $subscriber->email }}</strong>.</p>

            @if ($saved)
                <p role="status" class="mt-6 rounded-lg bg-band px-4 py-3 font-semibold">Saved. Your next issue uses these areas.</p>
            @endif

            <form method="POST" action="{{ $action }}" class="mt-8 space-y-6">
                @csrf
                <div>
                    <label for="areas-home" class="block font-bold">Your area</label>
                    <select id="areas-home" name="home_area_id" class="mt-1 w-full rounded-lg border border-line px-3 py-2"
                        @error('home_area_id') aria-invalid="true" aria-describedby="areas-home-error" @enderror>
                        @foreach ($areas as $area)
                            <option value="{{ $area->id }}" @selected($home === (string) $area->id)>{{ $area->name }}</option>
                        @endforeach
                    </select>
                    @error('home_area_id')
                        <p id="areas-home-error" class="mt-1 text-sm font-semibold text-red-800">{{ $message }}</p>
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

                <button type="submit" class="rounded-full bg-teal px-6 py-3 font-bold text-navy hover:bg-seafoam">Save my areas</button>
            </form>
        @endif
    </div>
</x-site::app>
