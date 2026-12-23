{{-- A one-time message after a post (e.g. the thanks for a report), when there is one. --}}
@if (session('status'))
    <p class="mx-auto mt-6 max-w-7xl px-4 md:px-6" role="status"><span class="block rounded-xl bg-band px-4 py-3 font-semibold text-deeper">{{ session('status') }}</span></p>
@endif
