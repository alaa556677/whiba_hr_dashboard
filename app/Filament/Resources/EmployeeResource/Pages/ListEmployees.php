<?php

namespace App\Filament\Resources\EmployeeResource\Pages;

use App\Filament\Resources\EmployeeResource;
use App\Filament\Support\Fields;
use App\Models\Employee;
use App\Services\Employees\EmployeeImporter;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Notifications\Notification;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Maatwebsite\Excel\Facades\Excel;

class ListEmployees extends ListRecords
{
    protected static string $resource = EmployeeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')
                ->label(__('Import from Excel'))
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->visible(fn (): bool => Gate::allows('create', Employee::class))
                ->form([
                    Placeholder::make('columns')->label(__('Columns'))
                        ->content(new HtmlString(e(__('The Odoo employee export works as it is: اسم الموظف، البريد الإلكتروني للعمل، الشركة، القسم، المدير، المنصب الوظيفي، تاريخ أول عقد، رقم تسجيل الموظف، معرّف الشارة. English column names also work:')).'<br><code dir="ltr">employee_code, full_name, first_name, last_name, email, phone, company, department, job_title, manager, hire_date, badge_id, basic_salary, insured_wage, national_id, payment_method, bank_name, bank_account_last4, shift</code>')),
                    Fields::uploadWithButton(
                        FileUpload::make('file')->label(__('Excel file'))->disk('local')->directory('imports')
                            ->acceptedFileTypes([
                                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                                'application/vnd.ms-excel',
                                'text/csv',
                            ])->required(),
                        __('Choose file'),
                    ),
                ])
                ->action(function (array $data): void {
                    $importer = app(EmployeeImporter::class);
                    Excel::import($importer, $data['file'], 'local');
                    Storage::disk('local')->delete($data['file']);

                    $passwords = collect($importer->passwords)->map(fn (string $password, string $code): string => "{$code}: {$password}")->join('<br>');

                    Notification::make()
                        ->title(__('Import finished: :created created, :updated updated', ['created' => $importer->created, 'updated' => $importer->updated]))
                        ->body(new HtmlString(collect([
                            $importer->errors ? '<b>'.__('Errors').'</b><br>'.implode('<br>', array_map('e', $importer->errors)) : null,
                            $importer->createdCompanies ? '<b>'.__('New companies (inactive until you set their location)').'</b><br>'.implode('<br>', array_map('e', $importer->createdCompanies)) : null,
                            $passwords ? '<b>'.__('Employee passwords').'</b><br>'.$passwords : null,
                        ])->filter()->join('<br><br>')))
                        ->status($importer->errors ? 'warning' : 'success')
                        ->persistent()
                        ->send();
                }),
            CreateAction::make()->label(__('Add employee'))->icon('heroicon-o-user-plus'),
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make(__('All')),
            'active' => Tab::make(__('Active'))->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'active')->whereNull('deleted_at')),
            'suspended' => Tab::make(__('Suspended'))->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'suspended')),
            'terminated' => Tab::make(__('Terminated'))->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'terminated')),
        ];
    }
}
