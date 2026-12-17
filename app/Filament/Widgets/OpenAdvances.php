<?php

namespace App\Filament\Widgets;

use App\Enums\LoanStatus;
use App\Filament\Resources\LoanResource;
use App\Filament\Support\Fields;
use App\Models\Loan;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\Gate;

class OpenAdvances extends TableWidget
{
    protected static ?int $sort = 8;

    public function getTableHeading(): string
    {
        return __('Open advances');
    }

    public static function canView(): bool
    {
        return Gate::allows('loans.view') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Loan::query()->with('employee')->where('status', LoanStatus::Active)->orderByDesc('remaining_amount'))
            ->paginated([5])
            ->recordUrl(fn (Loan $record): string => LoanResource::getUrl('view', ['record' => $record]))
            ->columns([
                Fields::employeeColumn(),
                TextColumn::make('remaining_amount')->label(__('Remaining'))->numeric(2),
                TextColumn::make('monthly_installment')->label(__('Monthly installment'))->numeric(2),
            ])
            ->emptyStateHeading(__('No open advances'));
    }
}
