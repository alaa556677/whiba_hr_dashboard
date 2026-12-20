{{--
    The phone field's prefix: the country's flag and calling code. Clicking it opens a list of countries under the
    field (with a search box); choosing one sets the hidden country field. The list is moved to <body> so the
    field's box does not clip it.

    An empty field starts on the country the admin is in, read from the device's time zone (or the browser
    language's region) without asking any outside service. This happens once per field, so it never overrides
    a country the admin chose or the one of a saved number.
--}}
@php
    /** @var string $countryStatePath */
    /** @var string $currentCountry */
    /** @var list<array{code: string, flag: string, name: string, otherName: string, dial: string}> $countries */
    /** @var array<string, string> $timeZoneCountries */
    /** @var bool $detectsCountry */
    $current = collect($countries)->firstWhere('code', $currentCountry);
@endphp

<span
    x-data="{
        isOpen: false,
        search: '',
        top: 0,
        left: 0,
        width: 0,
        countries: @js($countries),
        init() {
            window.whibaPhoneCountryDetected ??= new Set()
            const fieldKey = `${$wire.$id}:` + @js($countryStatePath)

            if (! @js($detectsCountry) || window.whibaPhoneCountryDetected.has(fieldKey)) {
                return
            }

            window.whibaPhoneCountryDetected.add(fieldKey)

            const country = this.deviceCountry()

            if (country && country !== @js($currentCountry)) {
                $wire.set(@js($countryStatePath), country)
            }
        },
        deviceCountry() {
            const known = (code) => this.countries.some((country) => country.code === code) ? code : null
            const timeZone = Intl.DateTimeFormat().resolvedOptions().timeZone
            const fromTimeZone = @js($timeZoneCountries)[timeZone]

            if (fromTimeZone) {
                return fromTimeZone
            }

            for (const language of navigator.languages ?? [navigator.language]) {
                const region = (language.split('-')[1] ?? '').toUpperCase()

                if (known(region)) {
                    return region
                }
            }

            return null
        },
        get filteredCountries() {
            const query = this.search.trim().toLowerCase()

            if (! query) {
                return this.countries
            }

            return this.countries.filter((country) => `${country.name} ${country.otherName} +${country.dial} ${country.code}`.toLowerCase().includes(query))
        },
        toggle() {
            if (this.isOpen) {
                this.close()

                return
            }

            const box = this.$root.closest('.fi-input-wrp').getBoundingClientRect()
            this.top = box.bottom + 6
            this.left = box.left
            this.width = box.width
            this.search = ''
            this.isOpen = true
            this.$nextTick(() => this.$refs.search.focus())
        },
        close() {
            this.isOpen = false
        },
        choose(code) {
            this.close()
            $wire.set(@js($countryStatePath), code)
        },
    }"
    x-on:click="toggle()"
    x-on:keydown.enter.prevent="toggle()"
    x-on:keydown.escape.window="close()"
    x-on:resize.window="close()"
    x-on:scroll.window="close()"
    role="button"
    tabindex="0"
    aria-haspopup="listbox"
    x-bind:aria-expanded="isOpen"
    title="{{ __('Change country') }}"
    class="whiba-phone-country"
>
    <span class="whiba-phone-country-flag">{{ $current['flag'] }}</span>
    <span>+{{ $current['dial'] }}</span>
    <x-filament::icon icon="heroicon-m-chevron-down" class="whiba-phone-country-arrow" x-bind:class="{ 'is-open': isOpen }" />

    <template x-teleport="body">
        <div
            x-show="isOpen"
            x-cloak
            x-transition:enter="whiba-fade"
            x-transition:enter-start="whiba-fade-out"
            x-on:click.outside="if (! $root.contains($event.target)) close()"
            x-bind:style="`top: ${top}px; left: ${left}px; width: ${width}px`"
            class="whiba-phone-country-panel"
            role="listbox"
        >
            <div class="whiba-phone-country-search">
                <x-filament::icon icon="heroicon-m-magnifying-glass" class="h-4 w-4 text-gray-400" />
                <input
                    x-ref="search"
                    x-model="search"
                    x-on:keydown.enter.prevent="filteredCountries.length && choose(filteredCountries[0].code)"
                    type="search"
                    placeholder="{{ __('Search for a country') }}"
                    autocomplete="off"
                />
            </div>

            <ul class="whiba-phone-country-list">
                <template x-for="country in filteredCountries" x-bind:key="country.code">
                    <li>
                        <button
                            type="button"
                            x-on:click="choose(country.code)"
                            x-bind:class="{ 'is-active': country.code === @js($currentCountry) }"
                            role="option"
                            x-bind:aria-selected="country.code === @js($currentCountry)"
                        >
                            <span class="whiba-phone-country-flag" x-text="country.flag"></span>
                            <span class="whiba-phone-country-name" x-text="country.name"></span>
                            <span class="whiba-phone-country-dial" dir="ltr" x-text="'+' + country.dial"></span>
                        </button>
                    </li>
                </template>

                <li x-show="! filteredCountries.length" class="whiba-phone-country-empty">{{ __('No countries found') }}</li>
            </ul>
        </div>
    </template>
</span>
