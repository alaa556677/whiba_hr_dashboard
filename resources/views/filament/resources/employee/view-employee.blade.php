<x-filament-panels::page
    @class([
        'fi-resource-view-record-page',
        'fi-resource-' . str_replace('/', '-', $this->getResource()::getSlug()),
        'fi-resource-record-' . $record->getKey(),
    ])
>
    {{ $this->infolist }}

    @php
        $relationManagers = $this->getRelationManagers();
        $firstManager = (string) array_key_first($relationManagers);
    @endphp

    @if (count($relationManagers))
        {{--
            Tabs switch with Alpine only: each list is its own lazy Livewire component and loads the first time its tab is shown.
            A loader covers the list area until the list's table has actually appeared (and, on a switch, for at least
            two seconds), then the list fades in, so the page never jumps while a table is loading.
        --}}
        <div
            class="fi-resource-relation-managers flex flex-col gap-y-6"
            x-data="{
                activeManager: @js($firstManager),
                isLoading: true,
                loadingToken: 0,
                switchTo(managerKey) {
                    if (managerKey === this.activeManager) {
                        return
                    }

                    this.activeManager = managerKey
                    this.showLoaderUntilListAppears(2000)
                },
                showLoaderUntilListAppears(minimumMilliseconds) {
                    const token = ++this.loadingToken
                    const startedAt = Date.now()
                    this.isLoading = true

                    let readySince = null

                    const check = () => {
                        if (token !== this.loadingToken) {
                            return
                        }

                        const elapsed = Date.now() - startedAt
                        const table = this.$refs['panel' + this.activeManager]?.querySelector('.fi-ta')

                        {{-- The table is ready once its records are in and its own script has started it (tables with filters start a little later). --}}
                        const isTableReady = table
                            && table._x_dataStack
                            && ! table.classList.contains('animate-pulse')
                            && table.querySelector('.fi-ta-ctn')

                        readySince = isTableReady ? (readySince ?? Date.now()) : null

                        {{-- Wait a short moment after it is ready so it has settled, and give up after 20 seconds so a failed load never leaves the loader on forever. --}}
                        if ((readySince && Date.now() - readySince >= 400 && elapsed >= minimumMilliseconds) || elapsed >= 20000) {
                            this.isLoading = false

                            return
                        }

                        setTimeout(check, 100)
                    }

                    check()
                },
            }"
            x-init="showLoaderUntilListAppears(0)"
        >
            @if (count($relationManagers) > 1)
                <x-filament::tabs>
                    @foreach ($relationManagers as $managerKey => $manager)
                        <x-filament::tabs.item
                            :alpine-active="'activeManager === ' . \Illuminate\Support\Js::from((string) $managerKey)"
                            x-on:click="switchTo({{ \Illuminate\Support\Js::from((string) $managerKey) }})"
                            :badge="$manager::getBadge($record, static::class)"
                            :badge-color="$manager::getBadgeColor($record, static::class)"
                            :icon="$manager::getIcon($record, static::class)"
                        >
                            {{ $manager::getTitle($record, static::class) }}
                        </x-filament::tabs.item>
                    @endforeach
                </x-filament::tabs>
            @endif

            <div class="whiba-relation-panels is-loading" x-bind:class="{ 'is-loading': isLoading }">
                <div
                    x-show="isLoading"
                    x-transition:enter="whiba-fade"
                    x-transition:enter-start="whiba-fade-out"
                    x-transition:leave="whiba-fade"
                    x-transition:leave-end="whiba-fade-out"
                    class="whiba-relation-loader"
                    role="status"
                >
                    <x-filament::loading-indicator class="whiba-relation-loader-icon" />
                    <span>{{ __('Loading...') }}</span>
                </div>

                <div class="whiba-relation-content" x-bind:class="{ 'whiba-fade-out': isLoading }">
                    @foreach ($relationManagers as $managerKey => $manager)
                        <div
                            x-show="activeManager === {{ \Illuminate\Support\Js::from((string) $managerKey) }}"
                            @if ((string) $managerKey !== $firstManager) x-cloak @endif
                            x-ref="panel{{ $managerKey }}"
                            role="tabpanel"
                            wire:key="{{ $this->getId() }}.relation-managers.{{ $managerKey }}"
                            class="flex flex-col gap-y-4"
                        >
                            @livewire(
                                $manager,
                                ['ownerRecord' => $record, 'pageClass' => static::class, ...$manager::getDefaultProperties()],
                                key($manager),
                            )
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif
</x-filament-panels::page>
