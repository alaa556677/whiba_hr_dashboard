<?php

namespace App\Filament\Resources\LeaveBalanceResource\Pages;

use App\Filament\Resources\LeaveBalanceResource;
use App\Models\LeaveBalance;
use App\Services\Leaves\LeaveService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Gate;

class ManageLeaveBalances extends ManageRecords
{
    protected static string $resource = LeaveBalanceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('yearly_reset')
                ->label(__('Yearly reset'))
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->visible(fn (): bool => Gate::allows('update', new LeaveBalance))
                ->modalDescription(__('Creates the balances of the year for every active employee. Unused annual days can be carried over.'))
                ->form([
                    TextInput::make('year')->label(__('Year'))->numeric()->default(now()->month === 12 ? now()->year + 1 : now()->year)->required(),
                    TextInput::make('max_carry_over')->label(__('Maximum carry-over days (annual leave)'))->numeric()->minValue(0)->default(0)->required(),
                ])
                ->action(function (array $data): void {
                    $count = app(LeaveService::class)->yearlyReset((int) $data['year'], (float) $data['max_carry_over']);
                    Notification::make()->success()->title(__(':count balances created or updated', ['count' => $count]))->send();
                }),
            CreateAction::make(),
        ];
    }
}
