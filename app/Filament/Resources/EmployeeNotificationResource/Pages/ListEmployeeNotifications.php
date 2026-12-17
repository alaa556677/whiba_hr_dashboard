<?php

namespace App\Filament\Resources\EmployeeNotificationResource\Pages;

use App\Enums\NotificationCategory;
use App\Filament\Resources\EmployeeNotificationResource;
use App\Filament\Support\Fields;
use App\Models\Department;
use App\Models\EmployeeNotification;
use App\Services\Notifications\NotificationService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class ListEmployeeNotifications extends ListRecords
{
    protected static string $resource = EmployeeNotificationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('send')
                ->label(__('Send notification'))
                ->icon('heroicon-o-paper-airplane')
                ->visible(fn (): bool => Gate::allows('create', EmployeeNotification::class))
                ->form([
                    Select::make('audience')->label(__('Send to'))->live()->required()->default('all')
                        ->options(['all' => __('All employees'), 'department' => __('A department'), 'employee' => __('One employee')]),
                    Select::make('department_id')->label(__('Department'))
                        ->options(fn (): array => Department::query()->pluck(Department::localizedColumn(), 'id')->all())
                        ->visible(fn (Get $get): bool => $get('audience') === 'department')->required(fn (Get $get): bool => $get('audience') === 'department'),
                    Fields::employeePicker()
                        ->visible(fn (Get $get): bool => $get('audience') === 'employee')->required(fn (Get $get): bool => $get('audience') === 'employee'),
                    Select::make('category')->label(__('Category'))->options(NotificationCategory::options())->default(NotificationCategory::General->value)->required(),
                    TextInput::make('title_ar')->label(__('Title (Arabic)'))->required()->maxLength(150),
                    TextInput::make('title_en')->label(__('Title (English)'))->required()->maxLength(150),
                    Textarea::make('body_ar')->label(__('Text (Arabic)'))->maxLength(1000),
                    Textarea::make('body_en')->label(__('Text (English)'))->maxLength(1000),
                ])
                ->action(function (array $data): void {
                    $count = app(NotificationService::class)->sendToAudience(
                        $data['audience'],
                        match ($data['audience']) {
                            'department' => (int) $data['department_id'],
                            'employee' => (int) $data['employee_id'],
                            default => null,
                        },
                        NotificationCategory::from($data['category']),
                        [
                            'title_ar' => $data['title_ar'],
                            'title_en' => $data['title_en'],
                            'body_ar' => $data['body_ar'] ?? null,
                            'body_en' => $data['body_en'] ?? null,
                        ],
                        Auth::id(),
                    );

                    Notification::make()->success()
                        ->title($data['audience'] === 'all' ? __('Sent to all employees') : __('Sent to :count employees', ['count' => $count]))
                        ->send();
                }),
        ];
    }
}
