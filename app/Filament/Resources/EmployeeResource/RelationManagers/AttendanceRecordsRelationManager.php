<?php

namespace App\Filament\Resources\EmployeeResource\RelationManagers;

use App\Filament\Resources\AttendanceRecordResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class AttendanceRecordsRelationManager extends RelationManager
{
    protected static string $relationship = 'attendanceRecords';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Attendance');
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns(AttendanceRecordResource::columns(withEmployee: false))
            ->filters(AttendanceRecordResource::filters(withEmployee: false))
            ->defaultSort('date', 'desc');
    }
}
