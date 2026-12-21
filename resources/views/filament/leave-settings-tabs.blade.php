{{--
    Leave types and public holidays share one sidebar entry: these tabs, first on the page so they never move,
    switch between the two pages. Below them a loader stands in for the page until it is ready (fonts loaded,
    table drawn), then the content fades in, so nothing jumps on a refresh or a switch.
    $onHolidays comes from the page class, not the URL: Livewire updates (opening a dialog) run on another route.
--}}
<div class="whiba-page-tabs">
    <x-filament::tabs>
        <x-filament::tabs.item :active="! $onHolidays" icon="heroicon-o-tag" tag="a" :href="\App\Filament\Resources\LeaveTypeResource::getUrl()" wire:navigate>
            {{ __('Leaves') }}
        </x-filament::tabs.item>
        <x-filament::tabs.item :active="$onHolidays" icon="heroicon-o-sparkles" tag="a" :href="\App\Filament\Resources\PublicHolidayResource::getUrl()" wire:navigate>
            {{ __('Public holidays') }}
        </x-filament::tabs.item>
    </x-filament::tabs>
</div>

<div class="whiba-page-loader" role="status">
    <x-filament::loading-indicator class="whiba-relation-loader-icon" />
    <span>{{ __('Loading...') }}</span>
</div>

<script>
    (() => {
        const page = document.currentScript.closest('.fi-page')

        if (! page) {
            return
        }

        page.classList.add('whiba-page-loading')

        const minimumDelay = new Promise((resolve) => setTimeout(resolve, 250))
        const fontsReady = document.fonts ? document.fonts.ready : Promise.resolve()

        Promise.all([minimumDelay, fontsReady]).then(() => requestAnimationFrame(() => {
            page.classList.remove('whiba-page-loading')
            page.classList.add('whiba-page-ready')
        }))
    })()
</script>
