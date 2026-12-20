<x-filament-panels::page>
    @php($calendar = $this->calendar)
    <div class="whiba-toolbar">
        <x-filament::button color="gray" icon="heroicon-m-chevron-right" wire:click="previousMonth">{{ __('Previous') }}</x-filament::button>
        <div style="font-size: 1.125rem; font-weight: 800; padding: 0 .5rem">{{ $calendar['label'] }}</div>
        <x-filament::button color="gray" icon="heroicon-m-chevron-left" icon-position="after" wire:click="nextMonth">{{ __('Next') }}</x-filament::button>
        <div>
            <label for="calendar-department">{{ __('Department') }}</label>
            <x-filament::input.wrapper class="whiba-toolbar-field">
                <x-filament::input.select id="calendar-department" wire:model.live="departmentId">
                    <option value="">{{ __('All departments') }}</option>
                    @foreach ($this->departments as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </div>
        <span class="whiba-badge whiba-badge-success">{{ __('Approved leave') }}</span>
        <span class="whiba-badge whiba-badge-gray">{{ __('Pending leave') }}</span>
        <span class="whiba-badge whiba-badge-warning">{{ __('Public holiday') }}</span>
    </div>

    <div class="whiba-card whiba-scroll">
        <table class="whiba-calendar">
            <thead>
                <tr>
                    <th style="text-align: start">{{ __('Employee') }}</th>
                    @foreach ($calendar['days'] as $day)
                        <th title="{{ $calendar['holidays'][$day->toDateString()]?->name ?? '' }}">
                            <div>{{ $day->format('j') }}</div>
                            <div class="whiba-muted">{{ mb_substr($day->locale(app()->getLocale())->translatedFormat('D'), 0, 2) }}</div>
                        </th>
                    @endforeach
                    <th>{{ __('Days') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($calendar['rows'] as $row)
                    <tr>
                        <td class="name">{{ $row['employee']->full_name }}</td>
                        @foreach ($calendar['days'] as $day)
                            @php($cell = $row['cells'][$day->toDateString()])
                            @php($holiday = $calendar['holidays'][$day->toDateString()] ?? null)
                            <td @class(['weekend' => ! in_array($day->dayOfWeek, $calendar['workDays'], true)])>
                                @if ($cell)
                                    <span class="leave" title="{{ $cell['title'] }}" @if ($cell['pending']) style="background: var(--whiba-divider); color: var(--whiba-text-secondary)" @endif>{{ $cell['code'] }}</span>
                                @elseif ($holiday)
                                    <span class="holiday" title="{{ $holiday->name }}">★</span>
                                @endif
                            </td>
                        @endforeach
                        <td style="font-weight: 700">{{ $row['count'] ?: '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $calendar['days']->count() + 2 }}" class="whiba-muted" style="padding: 2rem">{{ __('No employees') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
