<?php

namespace App\Filament\Support;

use App\Models\Department;
use App\Models\Employee;
use App\Support\PhoneNumber;
use App\Support\Settings;
use Closure;
use Filament\Forms\Components\Actions;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Split;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Form fields and columns repeated across resources.
 */
class Fields
{
    /**
     * A file upload whose only text is a clickable "Browse", with a button beside it that opens the file picker too.
     */
    public static function uploadWithButton(FileUpload $upload, string $buttonLabel): Split
    {
        $upload->placeholder('<span class="filepond--label-action">'.e(__('Browse')).'</span>');

        return Split::make([
            $upload,
            Actions::make([
                Action::make($upload->getName().'_browse')->label($buttonLabel)->icon('heroicon-o-arrow-up-tray')
                    ->button()->outlined()
                    ->alpineClickHandler("\$el.closest('.fi-fo-split').querySelector('input.filepond--browser').click()"),
            ])->grow(false),
        ])->verticallyAlignCenter()->from('sm');
    }

    /**
     * A phone field shown as country (flag + calling code, chosen from a list under the field) and national number,
     * saved in international form ("+201093203745") so WhatsApp and SMS always have the country code.
     * The country lives in a hidden "{name}_country" field that is not saved.
     *
     * @return array{0: Hidden, 1: TextInput}
     */
    public static function phoneFields(string $name = 'phone'): array
    {
        $countryField = "{$name}_country";

        return [
            Hidden::make($countryField)->default(PhoneNumber::DefaultCountry)->dehydrated(false),
            TextInput::make($name)
                ->label(__('Phone'))
                ->tel()
                ->maxLength(20)
                ->extraInputAttributes(['dir' => 'ltr'])
                ->extraAttributes(['dir' => 'ltr', 'class' => 'whiba-phone-field'])
                ->prefix(fn (Get $get, TextInput $component): HtmlString => new HtmlString(view('filament.forms.phone-country-prefix', [
                    'countryStatePath' => Str::beforeLast($component->getStatePath(), '.').".{$countryField}",
                    'currentCountry' => isset(PhoneNumber::Countries[$get($countryField) ?? '']) ? $get($countryField) : PhoneNumber::DefaultCountry,
                    'countries' => PhoneNumber::countryList(),
                    'timeZoneCountries' => PhoneNumber::TimeZoneCountries,
                    'detectsCountry' => blank($component->getState()),
                ])->render()))
                ->afterStateHydrated(function (TextInput $component, Set $set, ?string $state) use ($countryField): void {
                    if (blank($state)) {
                        return;
                    }

                    [$country, $national] = PhoneNumber::split($state);
                    $set($countryField, $country);
                    $component->state($national);
                })
                ->dehydrateStateUsing(fn (?string $state, Get $get): ?string => PhoneNumber::join($get($countryField), $state))
                ->rule(fn (Get $get, ?Model $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record, $countryField): void {
                    $phone = PhoneNumber::join($get($countryField), (string) $value);

                    $isTaken = $phone !== null && Employee::withTrashed()
                        ->where('phone', $phone)
                        ->when($record, fn (Builder $query) => $query->whereKeyNot($record->getKey()))
                        ->exists();

                    if ($isTaken) {
                        $fail(__('validation.unique', ['attribute' => __('Phone')]));
                    }
                }),
        ];
    }

    public static function employeeSelect(string $name = 'employee_id', string $relationship = 'employee'): Select
    {
        return Select::make($name)
            ->label(__('Employee'))
            ->relationship($relationship, 'first_name', fn ($query) => $query->orderBy('first_name'))
            ->getOptionLabelFromRecordUsing(fn (Employee $record): string => "{$record->full_name} · {$record->employee_code}")
            ->searchable(['first_name', 'last_name', 'employee_code', 'phone'])
            ->preload();
    }

    /**
     * Employee select without a model relationship (for action forms).
     */
    public static function employeePicker(string $name = 'employee_id', bool $onlyActive = true): Select
    {
        return Select::make($name)
            ->label(__('Employee'))
            ->options(fn (): array => Employee::query()
                ->when($onlyActive, fn ($query) => $query->active())
                ->orderBy('first_name')->get()
                ->mapWithKeys(fn (Employee $employee): array => [$employee->id => "{$employee->full_name} · {$employee->employee_code}"])
                ->all())
            ->searchable();
    }

    public static function employeeColumn(string $relationship = 'employee'): TextColumn
    {
        return TextColumn::make("{$relationship}.first_name")
            ->label(__('Employee'))
            ->formatStateUsing(fn ($state, $record): string => (string) $record->{$relationship}?->full_name)
            ->description(fn ($record): ?string => $record->{$relationship}?->employee_code)
            ->searchable(['first_name', 'last_name', 'employee_code'])
            ->sortable();
    }

    public static function employeeFilter(string $relationship = 'employee'): SelectFilter
    {
        return SelectFilter::make('employee_id')
            ->label(__('Employee'))
            ->relationship($relationship, 'first_name')
            ->getOptionLabelFromRecordUsing(fn (Employee $record): string => "{$record->full_name} · {$record->employee_code}")
            ->searchable()
            ->preload();
    }

    public static function departmentFilter(string $path = 'employee'): SelectFilter
    {
        return SelectFilter::make('department')
            ->label(__('Department'))
            ->options(fn (): array => Department::query()->pluck(Department::localizedColumn(), 'id')->all())
            ->query(fn ($query, array $data) => $query->when($data['value'] ?? null, fn ($query, $id) => $query->whereHas($path, fn ($query) => $query->where('department_id', $id))));
    }

    public static function money(string $name, ?string $label = null): TextColumn
    {
        return TextColumn::make($name)
            ->label($label ?? __(str($name)->headline()->toString()))
            ->numeric(2)
            ->suffix(' '.Settings::currency())
            ->sortable();
    }
}
