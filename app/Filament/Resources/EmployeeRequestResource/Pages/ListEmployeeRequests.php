<?php

namespace App\Filament\Resources\EmployeeRequestResource\Pages;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Filament\Resources\EmployeeRequestResource;
use App\Models\User;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListEmployeeRequests extends ListRecords
{
    protected static string $resource = EmployeeRequestResource::class;

    public function getTabs(): array
    {
        $user = User::current();
        $pending = EmployeeRequestResource::getEloquentQuery()
            ->where('status', RequestStatus::Pending)
            ->selectRaw('type, count(*) as aggregate')
            ->groupBy('type')
            ->pluck('aggregate', 'type');

        $tabs = [
            'mine' => Tab::make(__('Awaiting me'))
                ->icon('heroicon-o-bell-alert')
                ->badge(fn (): ?int => EmployeeRequestResource::actionableBy(EmployeeRequestResource::getEloquentQuery(), $user)->count() ?: null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => EmployeeRequestResource::actionableBy($query, $user)),
            'all' => Tab::make(__('All')),
        ];

        foreach (RequestType::cases() as $type) {
            $tabs[$type->value] = Tab::make($type->label())
                ->badge($pending[$type->value] ?? null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('type', $type));
        }

        return $tabs;
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'mine';
    }
}
