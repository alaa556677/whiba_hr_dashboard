<?php

namespace App\Filament\Resources\EmployeeNotificationResource\Pages;

use App\Enums\NotificationCategory;
use App\Filament\Resources\EmployeeNotificationResource;
use App\Filament\Support\Fields;
use App\Models\AttendanceSite;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeNotification;
use App\Services\Notifications\NotificationService;
use App\Support\WhatsApp;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Js;

class ListEmployeeNotifications extends ListRecords
{
    protected static string $resource = EmployeeNotificationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->sendNotificationAction(),
            $this->sendWhatsAppAction(),
        ];
    }

    /**
     * An app notification to everyone, one company, one department of a company, or one employee.
     */
    protected function sendNotificationAction(): Action
    {
        return Action::make('send')
            ->label(__('Send notification'))
            ->icon('heroicon-o-paper-airplane')
            ->slideOver()
            ->extraModalWindowAttributes(['class' => 'whiba-slide-over-third'])
            ->visible(fn (): bool => Gate::allows('create', EmployeeNotification::class))
            ->form([
                Select::make('audience')->label(__('Send to'))->live()->required()->default('all')->native(false)->selectablePlaceholder(false)
                    ->options([
                        'all' => __('All employees'),
                        'company' => __('A company'),
                        'department' => __('A department in a company'),
                        'employee' => __('One employee'),
                    ]),
                Select::make('company_id')->label(__('Company'))
                    ->options(fn (): array => AttendanceSite::query()->orderBy(AttendanceSite::localizedColumn())->pluck(AttendanceSite::localizedColumn(), 'id')->all())
                    ->searchable()->live()
                    ->afterStateUpdated(fn (Set $set) => $set('department_id', null))
                    ->visible(fn (Get $get): bool => in_array($get('audience'), ['company', 'department'], true))
                    ->required(fn (Get $get): bool => in_array($get('audience'), ['company', 'department'], true)),
                Select::make('department_id')->label(__('Department'))
                    ->options(fn (Get $get): array => Department::query()
                        ->whereHas('employees', fn (Builder $query) => $query->active()->where('attendance_site_id', $get('company_id')))
                        ->orderBy(Department::localizedColumn())
                        ->pluck(Department::localizedColumn(), 'id')
                        ->all())
                    ->searchable()
                    ->disabled(fn (Get $get): bool => blank($get('company_id')))
                    ->helperText(fn (Get $get): ?string => blank($get('company_id')) ? __('Choose the company first') : null)
                    ->visible(fn (Get $get): bool => $get('audience') === 'department')
                    ->required(fn (Get $get): bool => $get('audience') === 'department'),
                Fields::employeePicker()
                    ->visible(fn (Get $get): bool => $get('audience') === 'employee')
                    ->required(fn (Get $get): bool => $get('audience') === 'employee'),
                Select::make('category')->label(__('Category'))->options(NotificationCategory::options())->default(NotificationCategory::General->value)->required(),
                TextInput::make('title_ar')->label(__('Title (Arabic)'))->required()->maxLength(150),
                TextInput::make('title_en')->label(__('Title (English)'))->required()->maxLength(150),
                Textarea::make('body_ar')->label(__('Text (Arabic)'))->maxLength(1000),
                Textarea::make('body_en')->label(__('Text (English)'))->maxLength(1000),
            ])
            ->action(function (array $data): void {
                $count = app(NotificationService::class)->sendToAudience(
                    $data['audience'],
                    [
                        'company_id' => $data['company_id'] ?? null,
                        'department_id' => $data['department_id'] ?? null,
                        'employee_id' => $data['employee_id'] ?? null,
                    ],
                    NotificationCategory::from($data['category']),
                    [
                        'title_ar' => $data['title_ar'],
                        'title_en' => $data['title_en'],
                        'body_ar' => $data['body_ar'] ?? null,
                        'body_en' => $data['body_en'] ?? null,
                    ],
                    Auth::id(),
                );

                if ($data['audience'] !== 'all' && $count === 0) {
                    Notification::make()->warning()->title(__('No active employees to send to'))->send();

                    return;
                }

                Notification::make()->success()
                    ->title($data['audience'] === 'all' ? __('Sent to all employees') : __('Sent to :count employees', ['count' => $count]))
                    ->send();
            });
    }

    /**
     * Opens a WhatsApp chat with one employee, the message already written, so the admin only presses send.
     */
    protected function sendWhatsAppAction(): Action
    {
        return Action::make('whatsapp')
            ->label(__('Send on WhatsApp'))
            ->icon('heroicon-o-chat-bubble-left-right')
            ->slideOver()
            ->extraModalWindowAttributes(['class' => 'whiba-slide-over-third'])
            ->color('success')
            ->visible(fn (): bool => Gate::allows('create', EmployeeNotification::class))
            ->modalDescription(__('WhatsApp opens in a new tab with the message ready; press send there.'))
            ->modalSubmitActionLabel(__('Open WhatsApp'))
            ->form([
                Fields::employeePicker()->required()->live()
                    ->helperText(function (Get $get): ?string {
                        $employee = Employee::query()->find($get('employee_id'));

                        if ($employee === null) {
                            return null;
                        }

                        return WhatsApp::internationalNumber($employee->phone)
                            ? __('WhatsApp number: :phone', ['phone' => $employee->phone])
                            : __('This employee has no phone number');
                    }),
                Textarea::make('message')->label(__('Message'))->required()->rows(5)->maxLength(2000),
            ])
            ->action(function (array $data, Action $action): void {
                $employee = Employee::query()->findOrFail($data['employee_id']);
                $url = WhatsApp::chatUrl($employee->phone, $data['message']);

                if ($url === null) {
                    Notification::make()->danger()->title(__('This employee has no phone number'))->send();
                    $action->halt();
                }

                // A button to press as well, in case the browser blocks the tab opened below.
                Notification::make()->success()
                    ->title(__('WhatsApp chat with :name is ready', ['name' => $employee->full_name]))
                    ->actions([
                        NotificationAction::make('open')->label(__('Open WhatsApp'))->button()->url($url, shouldOpenInNewTab: true),
                    ])
                    ->duration(15000)
                    ->send();

                $this->js('window.open('.Js::from($url).", '_blank', 'noopener')");
            });
    }
}
