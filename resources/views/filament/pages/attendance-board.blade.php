<x-filament-panels::page>
    @php($board = $this->board)
    <div wire:poll.30s>
        <div class="whiba-toolbar">
            <div>
                <label for="board-date">{{ __('Date') }}</label>
                <x-filament::input.wrapper class="whiba-toolbar-field">
                    <x-filament::input id="board-date" type="date" wire:model.live="date" />
                </x-filament::input.wrapper>
            </div>
            <div>
                <label for="board-department">{{ __('Department') }}</label>
                <x-filament::input.wrapper class="whiba-toolbar-field">
                    <x-filament::input.select id="board-department" wire:model.live="departmentId">
                        <option value="">{{ __('All departments') }}</option>
                        @foreach ($this->departments as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
            @if ($board['isHoliday'])
                <span class="whiba-badge whiba-badge-warning">{{ __('Public holiday') }}</span>
            @endif
        </div>

        <div class="whiba-stats">
            @foreach ([
                'all' => [__('Employees'), $board['counts']['total']],
                'present' => [__('Present'), $board['counts']['present']],
                'late' => [__('Late'), $board['counts']['late']],
                'not_in' => [__('Not in yet'), $board['counts']['not_in']],
                'absent' => [__('Absent'), $board['counts']['absent']],
                'on_leave' => [__('On leave / mission'), $board['counts']['on_leave']],
            ] as $key => [$label, $value])
                <button type="button" wire:click="$set('filter', '{{ $key }}')" @class(['whiba-stat', 'is-active' => $this->filter === $key])>
                    <div class="label">{{ $label }}</div>
                    <div class="value">{{ $value }}</div>
                </button>
            @endforeach
        </div>

        <div class="whiba-card whiba-scroll">
            <table class="whiba-table">
                <thead>
                    <tr>
                        <th>{{ __('Employee') }}</th>
                        <th>{{ __('Department') }}</th>
                        <th>{{ __('Shift') }}</th>
                        <th>{{ __('Check in') }}</th>
                        <th>{{ __('Check out') }}</th>
                        <th>{{ __('Status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($board['rows'] as $row)
                        @php([$label, $class] = \App\Filament\Pages\AttendanceBoard::states()[$row['state']])
                        <tr wire:key="board-{{ $row['employee']->id }}">
                            <td>
                                <div style="font-weight: 700">{{ $row['employee']->full_name }}</div>
                                <div class="whiba-muted">{{ $row['employee']->employee_code }} · {{ $row['employee']->jobTitle?->translated('name') }}</div>
                            </td>
                            <td>{{ $row['employee']->department?->translated('name') }}</td>
                            <td>{{ $row['employee']->shift?->name }}</td>
                            <td>
                                {{ $row['check_in'] ?? '—' }}
                                @if ($row['late'] > 0)
                                    <div class="whiba-muted">{{ __(':minutes min late', ['minutes' => $row['late']]) }}</div>
                                @endif
                                @if ($row['site'])
                                    <div class="whiba-muted">{{ $row['site'] }}</div>
                                @endif
                            </td>
                            <td>{{ $row['check_out'] ?? '—' }}</td>
                            <td><span class="whiba-badge {{ $class }}">{{ $label }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="whiba-muted" style="text-align: center; padding: 2rem">{{ __('No employees') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
