{{-- The newsletter signup above the footer of every public page: email, the visitor's area and a hidden field only bots fill. The visitor's area (their town's first, or the one they just sent) is preselected by being listed first: the page's town picker is the only list with a `selected` option. A page rendered without a session (an unrouted 404) has no CSRF token, so it links to the newsletter page instead of posting. --}}
@inject('currentTown', 'App\Services\Location\CurrentTown')
@inject('areaRepository', 'App\Repositories\AreaRepository')
@php($areas = $areaRepository->ordered())
@php($town = $currentTown->town())
@php($chosen = old('home_area_id', $town ? $areas->first(fn ($area) => $area->towns->contains('id', $town->id))?->id : null))
@php($areas = $areas->sortBy(fn ($area): int => (string) $area->id === (string) $chosen ? 0 : 1)->values())
@php($errors ??= new Illuminate\Support\ViewErrorBag)
@php($thanks = session('status') === App\Http\Controllers\Site\NewsletterController::THANKS)
<section id="newsletter" class="mt-16 bg-deeper text-white" aria-labelledby="newsletter-heading">
    <div class="mx-auto flex max-w-7xl flex-col gap-6 px-4 py-10 md:flex-row md:items-end md:justify-between md:px-6">
        <div class="md:max-w-md">
            <h2 id="newsletter-heading" class="text-2xl font-extrabold tracking-tight">The weekend, in your inbox</h2>
            <p class="mt-1 text-foam">Events, beach conditions and new places every Thursday.</p>
        </div>

        <div class="md:w-[34rem]">
            @if (! request()->hasSession())
                <a href="{{ route('newsletter.show') }}" class="inline-block rounded-full bg-teal px-5 py-2.5 font-bold text-navy hover:bg-seafoam">Sign up for the newsletter</a>
            @elseif ($thanks)
                <p role="status" class="rounded-lg bg-white px-4 py-3 font-semibold text-navy">{{ session('status') }}</p>
            @else
                <form method="POST" action="{{ route('newsletter.store') }}" class="grid gap-3 sm:grid-cols-[1fr_auto_auto] sm:items-end" novalidate>
                    @csrf
                    <div>
                        <label for="newsletter-email" class="block text-sm font-bold">Email</label>
                        <input id="newsletter-email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email"
                            class="mt-1 w-full rounded-lg border-0 bg-white px-3 py-2 text-navy"
                            @error('email') aria-invalid="true" aria-describedby="newsletter-email-error" @enderror>
                    </div>
                    <div>
                        <label for="newsletter-area" class="block text-sm font-bold">Your area</label>
                        <select id="newsletter-area" name="home_area_id" class="mt-1 w-full rounded-lg border-0 bg-white px-3 py-2 text-navy">
                            @foreach ($areas as $area)
                                <option value="{{ $area->id }}">{{ $area->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="absolute -left-[10000px] h-px w-px overflow-hidden" aria-hidden="true">
                        <label for="newsletter-website">Website</label>
                        <input id="newsletter-website" type="text" name="website" value="" tabindex="-1" autocomplete="off">
                    </div>
                    <button type="submit" class="rounded-full bg-teal px-5 py-2.5 font-bold text-navy hover:bg-seafoam">Sign me up</button>
                </form>
                @error('email')
                    <p id="newsletter-email-error" class="mt-2 text-sm font-semibold text-foam">{{ $message }}</p>
                @enderror
                @error('home_area_id')
                    <p class="mt-2 text-sm font-semibold text-foam">{{ $message }}</p>
                @enderror
            @endif
        </div>
    </div>
</section>
