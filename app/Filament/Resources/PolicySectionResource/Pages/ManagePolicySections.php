<?php

namespace App\Filament\Resources\PolicySectionResource\Pages;

use App\Filament\Resources\PolicySectionResource;
use App\Models\PolicySection;
use App\Support\Settings;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManagePolicySections extends ManageRecords
{
    protected static string $resource = PolicySectionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('publish_version')
                ->label(__('Publish new version'))
                ->icon('heroicon-o-megaphone')
                ->color('gray')
                ->visible(fn (): bool => auth()->user()->can('update', new PolicySection))
                ->form([
                    TextInput::make('version')->label(__('Version'))->required()
                        ->default(fn (): string => (string) ((int) Settings::get('policy_version') + 1)),
                ])
                ->action(function (array $data): void {
                    Settings::set(['policy_version' => (string) $data['version'], 'policy_updated_at' => now()->toDateString()]);
                    Notification::make()->success()->title(__('Policy version :version published', ['version' => $data['version']]))->send();
                }),
            CreateAction::make(),
        ];
    }
}
