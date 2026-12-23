<x-filament-panels::page>
    <x-filament::section>
        <p>Thanks for helping keep the coast's guide current.</p>
        <div class="mt-4 flex flex-wrap gap-3">
            <x-filament::button tag="a" :href="route('filament.account.resources.events.create')" icon="heroicon-o-calendar-days">
                Share an event
            </x-filament::button>
            <x-filament::button tag="a" :href="route('filament.account.resources.photos.upload')" icon="heroicon-o-photo" color="gray">
                Share photos
            </x-filament::button>
        </div>
    </x-filament::section>
</x-filament-panels::page>
