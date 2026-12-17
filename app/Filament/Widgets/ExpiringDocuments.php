<?php

namespace App\Filament\Widgets;

use App\Filament\Support\Fields;
use App\Models\EmployeeDocument;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\Gate;

class ExpiringDocuments extends TableWidget
{
    protected static ?int $sort = 7;

    public function getTableHeading(): string
    {
        return __('Documents expiring soon');
    }

    public static function canView(): bool
    {
        return Gate::allows('documents.view') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => EmployeeDocument::query()
                ->with('employee')
                ->whereNotNull('expires_at')
                ->whereDate('expires_at', '<=', now()->addDays((int) config('hr.documents_expiry_alert_days', 30)))
                ->orderBy('expires_at'))
            ->paginated([5])
            ->columns([
                Fields::employeeColumn(),
                TextColumn::make(EmployeeDocument::localizedColumn('title'))->label(__('Document')),
                TextColumn::make('expires_at')->label(__('Expires at'))->date()
                    ->color(fn (EmployeeDocument $record): string => $record->expires_at->isPast() ? 'danger' : 'warning'),
            ])
            ->emptyStateHeading(__('No documents expire soon'));
    }
}
