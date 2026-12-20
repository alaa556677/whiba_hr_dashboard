<?php

namespace App\Filament\Resources\EmployeeResource\Pages;

use App\Filament\Resources\EmployeeResource;
use Filament\Actions;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\Actions\Action as InfolistAction;
use Filament\Resources\Pages\ViewRecord;
use Livewire\Attributes\Locked;

/**
 * The profile: every part of the employee's data in sections one under another, then the
 * lists (requests, attendance, custody...) in tabs that switch in the browser, so only the
 * list below reloads, never the whole page.
 */
class ViewEmployee extends ViewRecord
{
    protected static string $resource = EmployeeResource::class;

    protected static string $view = 'filament.resources.employee.view-employee';

    /**
     * Sensitive data (the app password, the salary section) stays hidden; every show asks
     * for the admin's own dashboard password again, while hiding happens at once.
     */
    #[Locked]
    public bool $isSalaryRevealed = false;

    #[Locked]
    public bool $isPasswordRevealed = false;

    public function getTitle(): string
    {
        return $this->record->full_name;
    }

    public function toggleSalaryAction(): InfolistAction
    {
        return $this->revealAction('toggle_salary', 'isSalaryRevealed', __('Enter your dashboard password to show the salary details.'))
            ->label(fn (): string => $this->isSalaryRevealed ? __('Hide') : __('Show'))
            ->button()->outlined()->size('sm');
    }

    public function togglePasswordAction(): InfolistAction
    {
        return $this->revealAction('toggle_password', 'isPasswordRevealed', __('Enter your dashboard password to show the employee\'s app password.'));
    }

    /**
     * A show / hide button for one of the reveal flags: every show asks for the admin's password, hiding does not.
     */
    private function revealAction(string $name, string $flag, string $description): InfolistAction
    {
        return InfolistAction::make($name)
            ->icon(fn (): string => $this->{$flag} ? 'heroicon-o-eye-slash' : 'heroicon-o-eye')
            ->tooltip(fn (): string => $this->{$flag} ? __('Hide') : __('Show'))
            ->color('gray')
            ->modalHidden(fn (): bool => $this->{$flag})
            ->modalHeading(__('Confirm your password'))
            ->modalDescription($description)
            ->modalSubmitActionLabel(__('Show'))
            ->modalWidth('sm')
            ->form(fn (): array => $this->{$flag} ? [] : [
                TextInput::make('password')->label(__('Password'))
                    ->password()->revealable()->required()
                    ->rule('current_password:'.Filament::getAuthGuard())
                    ->autocomplete('current-password'),
            ])
            ->action(function () use ($flag): void {
                $this->{$flag} = ! $this->{$flag};
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make(),
            Actions\ActionGroup::make(EmployeeResource::accountActions(Actions\Action::class)),
        ];
    }
}
