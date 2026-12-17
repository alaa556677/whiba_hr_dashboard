<?php

namespace App\Filament\Pages;

use App\Filament\Resources\ShiftResource;
use App\Models\Setting;
use App\Support\Settings as AppSettings;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Tabs;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\InteractsWithFormActions;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Gate;

/**
 * Company settings (spec 7.18): company, currency, timezone, pay day, policy numbers
 * (spec 4.9) and integration keys. Tax brackets have their own page.
 *
 * @property Form $form
 */
class Settings extends Page implements HasForms
{
    use InteractsWithFormActions;
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?int $navigationSort = 90;

    protected static string $view = 'filament.pages.settings';

    /** Secret keys are never sent back to the browser; empty input keeps the saved value. */
    private const Secrets = ['sms_api_key', 'fcm_credentials'];

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function getNavigationGroup(): ?string
    {
        return __('Administration');
    }

    public static function getNavigationLabel(): string
    {
        return __('Settings');
    }

    public function getTitle(): string
    {
        return __('Settings');
    }

    public static function canAccess(): bool
    {
        return Gate::allows('viewAny', Setting::class) ?? false;
    }

    public function mount(): void
    {
        $values = AppSettings::withDefaults();

        foreach (self::Secrets as $key) {
            $values[$key] = null;
        }

        $values['work_days'] = array_map('strval', (array) $values['work_days']);
        $values['advance_installment_choices'] = array_map('strval', (array) $values['advance_installment_choices']);

        $this->form->fill($values);
    }

    public function form(Form $form): Form
    {
        $number = fn (string $key, string $label, ?string $suffix = null): TextInput => TextInput::make($key)->label(__($label))->numeric()->minValue(0)->required()->suffix($suffix ? __($suffix) : null);

        return $form
            ->statePath('data')
            ->disabled(fn (): bool => ! Gate::allows('settings.update'))
            ->schema([
                Tabs::make('settings')->persistTabInQueryString()->tabs([
                    Tabs\Tab::make(__('Company'))->icon('heroicon-o-building-office')->columns(2)->schema([
                        TextInput::make('company_name_ar')->label(__('Company name (Arabic)'))->required(),
                        TextInput::make('company_name_en')->label(__('Company name (English)'))->required(),
                        TextInput::make('privacy_policy_url')->label(__('Privacy policy URL'))->url()->maxLength(255)->columnSpanFull(),
                        FileUpload::make('company_logo')->label(__('Logo'))->image()->disk('public')->directory('company')->maxSize(2048),
                        Select::make('currency')->label(__('Currency'))->required()
                            ->options(['EGP' => 'EGP', 'SAR' => 'SAR', 'AED' => 'AED', 'KWD' => 'KWD', 'QAR' => 'QAR', 'USD' => 'USD', 'EUR' => 'EUR']),
                        Select::make('timezone')->label(__('Timezone'))->searchable()->required()
                            ->options(fn (): array => array_combine(timezone_identifiers_list(), timezone_identifiers_list())),
                        $number('pay_day', 'Pay day (day of the following month)')->maxValue(28),
                    ]),
                    Tabs\Tab::make(__('Attendance'))->icon('heroicon-o-clock')->columns(2)->schema([
                        CheckboxList::make('work_days')->label(__('Default work days'))->options(fn (): array => array_map('strval', ShiftResource::dayOptions()))->columns(4)->columnSpanFull(),
                        $number('late_allowance_minutes', 'Monthly late allowance', 'minutes'),
                        $number('qr_max_age_seconds', 'QR code max age', 'seconds'),
                        $number('max_location_error_meters', 'Max GPS error', 'meters'),
                        $number('scan_ignore_seconds', 'Ignore repeated scans within', 'seconds'),
                        $number('correction_deadline_days', 'Punch correction deadline (days after month end)'),
                        $number('penalty_repeat_window_months', 'Penalty repeat window', 'months'),
                    ]),
                    Tabs\Tab::make(__('Leaves & permissions'))->icon('heroicon-o-sun')->columns(2)->schema([
                        $number('annual_leave_days', 'Annual leave days'),
                        $number('annual_leave_notice_days', 'Annual leave notice', 'days'),
                        $number('casual_leave_days', 'Casual leave days'),
                        $number('sick_leave_days', 'Sick leave days'),
                        $number('permissions_per_month', 'Permissions per month'),
                        $number('permission_max_hours', 'Permission max length', 'hours'),
                    ]),
                    Tabs\Tab::make(__('Payroll & advances'))->icon('heroicon-o-banknotes')->columns(2)->schema([
                        $number('salary_days_per_month', 'Salary days per month'),
                        $number('social_insurance_employee_percent', 'Social insurance (employee share)', '%'),
                        $number('overtime_multiplier', 'Overtime multiplier'),
                        $number('overtime_hour_rate', 'Fixed overtime hour rate (0 = from salary)'),
                        $number('advance_max_amount', 'Maximum advance'),
                        TagsInput::make('advance_installment_choices')->label(__('Installment choices'))->placeholder('3, 6, 10, 12')->required(),
                    ]),
                    Tabs\Tab::make(__('Integrations'))->icon('heroicon-o-key')->schema([
                        Section::make(__('SMS'))->columns(2)->schema([
                            Select::make('sms_driver')->label(__('Driver'))->options(['log' => __('Log only (testing)'), 'http' => 'HTTP API'])->required(),
                            TextInput::make('sms_sender')->label(__('Sender name')),
                            TextInput::make('sms_api_url')->label(__('API URL'))->url(),
                            TextInput::make('sms_api_key')->label(__('API key'))->password()->revealable()
                                ->placeholder(fn (): string => AppSettings::get('sms_api_key') ? __('Saved · leave empty to keep') : ''),
                        ]),
                        Section::make(__('Push notifications (Firebase)'))->schema([
                            TextInput::make('fcm_project_id')->label(__('Firebase project ID')),
                            Textarea::make('fcm_credentials')->label(__('Service account JSON'))->rows(4)
                                ->placeholder(fn (): string => AppSettings::get('fcm_credentials') ? __('Saved · leave empty to keep') : '')
                                ->rule('nullable')->rule('json'),
                        ]),
                    ]),
                ]),
            ]);
    }

    protected function getFormActions(): array
    {
        return [
            Action::make('save')->label(__('Save'))->submit('save')->visible(fn (): bool => Gate::allows('settings.update')),
        ];
    }

    public function save(): void
    {
        abort_unless(Gate::allows('settings.update'), 403);

        $values = $this->form->getState();

        foreach (self::Secrets as $key) {
            if (blank($values[$key] ?? null)) {
                unset($values[$key]);
            }
        }

        $values['work_days'] = array_map('intval', (array) ($values['work_days'] ?? []));
        $values['advance_installment_choices'] = collect($values['advance_installment_choices'] ?? [])
            ->map(fn ($value): int => (int) $value)->filter()->unique()->sort()->values()->all();

        foreach (['pay_day', 'late_allowance_minutes', 'qr_max_age_seconds', 'max_location_error_meters', 'scan_ignore_seconds',
            'correction_deadline_days', 'penalty_repeat_window_months', 'permissions_per_month', 'salary_days_per_month'] as $key) {
            $values[$key] = (int) $values[$key];
        }

        foreach (['annual_leave_days', 'annual_leave_notice_days', 'casual_leave_days', 'sick_leave_days', 'permission_max_hours',
            'social_insurance_employee_percent', 'overtime_multiplier', 'overtime_hour_rate', 'advance_max_amount'] as $key) {
            $values[$key] = (float) $values[$key];
        }

        AppSettings::set($values);

        Notification::make()->success()->title(__('Settings saved'))->send();
    }
}
