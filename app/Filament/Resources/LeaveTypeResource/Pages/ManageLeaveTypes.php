<?php

namespace App\Filament\Resources\LeaveTypeResource\Pages;

use App\Filament\Resources\LeaveTypeResource;
use App\Models\User;
use App\Services\Leaves\LeaveService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\HtmlString;

class ManageLeaveTypes extends ManageRecords
{
    protected static string $resource = LeaveTypeResource::class;

    public function getSubheading(): HtmlString
    {
        return LeaveTypeResource::leaveYearHintHtml();
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->renewLeaveYearAction(),
            CreateAction::make(),
        ];
    }

    /**
     * Opens the next leave year: every active employee gets the balances of the new year.
     * Company admin accounts only see their own employees, so the button is not theirs.
     */
    private function renewLeaveYearAction(): Action
    {
        $nextYear = fn (): int => app(LeaveService::class)->currentLeaveYear() + 1;

        return Action::make('renew_leave_year')
            ->label(__('Renew yearly leaves'))
            ->icon('heroicon-o-arrow-path')
            ->color('gray')
            ->visible(fn (): bool => ($user = User::current()) !== null
                && $user->scopedCompanyId() === null
                && $user->can('leave_balances.create'))
            ->modalHeading(fn (): string => __('Renew yearly leaves for :year', ['year' => $nextYear()]))
            ->modalDescription(fn (): string => __('Every active employee gets the balances of :year (1 January – 31 December :year). Employees hired during :year get only the part left from their hire date.', ['year' => $nextYear()]))
            ->modalSubmitActionLabel(__('Renew'))
            ->form([
                TextInput::make('carry')->label(__('Annual leave days carried over (at most)'))
                    ->helperText(__('Unused annual leave days moved to the new year, up to this number. 0 carries nothing over.'))
                    ->numeric()->minValue(0)->default(0)->required(),
            ])
            ->mountUsing(function (Action $action, ?Form $form): void {
                $leaves = app(LeaveService::class);

                if ($leaves->canRenewLeaveYear()) {
                    $form?->fill();

                    return;
                }

                $this->notifyLeaveYearNotEnded($leaves);
                $action->cancel();
            })
            ->action(function (array $data, Action $action): void {
                $leaves = app(LeaveService::class);

                if (! $leaves->canRenewLeaveYear()) {
                    $this->notifyLeaveYearNotEnded($leaves);
                    $action->halt();
                }

                $result = $leaves->renewLeaveYear((float) $data['carry']);

                Notification::make()->success()
                    ->title(__('Yearly leaves renewed for :year', ['year' => $result['year']]))
                    ->body(__(':count balances created or updated.', ['count' => $result['balances']]))
                    ->send();
            });
    }

    /**
     * "You are still in 2026: the yearly leaves of 2027 can be renewed from 1 January 2027."
     */
    private function notifyLeaveYearNotEnded(LeaveService $leaves): void
    {
        $current = $leaves->currentLeaveYear();

        Notification::make()->danger()
            ->title(__('You are still in :year', ['year' => $current]))
            ->body(__('The yearly leaves of :next can be renewed from 1 January :next.', ['next' => $current + 1]))
            ->send();
    }
}
