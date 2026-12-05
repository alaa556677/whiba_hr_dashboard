<?php

namespace App\Filament\Resources\EmployeeRequestResource\Pages;

use App\Filament\Resources\EmployeeRequestResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewEmployeeRequest extends ViewRecord
{
    protected static string $resource = EmployeeRequestResource::class;

    public function getTitle(): string
    {
        return __('Request #:id', ['id' => $this->record->id]).' · '.$this->record->type->label();
    }

    protected function getHeaderActions(): array
    {
        return [
            EmployeeRequestResource::approveAction(Action::class),
            EmployeeRequestResource::rejectAction(Action::class),
            ...EmployeeRequestResource::certificateActions(),
        ];
    }
}
