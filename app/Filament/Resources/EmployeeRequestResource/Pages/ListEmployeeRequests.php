<?php

namespace App\Filament\Resources\EmployeeRequestResource\Pages;

use App\Enums\RequestCategory;
use App\Filament\Resources\EmployeeRequestResource;
use App\Filament\Support\FlipsSortDirection;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListEmployeeRequests extends ListRecords
{
    use FlipsSortDirection;

    protected static string $resource = EmployeeRequestResource::class;

    /**
     * Requests open sorted by when they were submitted, newest first.
     */
    public ?string $tableSortColumn = 'created_at';

    public ?string $tableSortDirection = 'desc';

    /**
     * "Unread" first (a request leaves it once opened), then one tab per category with its unread count.
     */
    public function getTabs(): array
    {
        $unread = EmployeeRequestResource::getEloquentQuery()
            ->whereNull('read_at')
            ->selectRaw('category, count(*) as aggregate')
            ->groupBy('category')
            ->pluck('aggregate', 'category');

        $tabs = [
            'unread' => Tab::make(__('Unread'))
                ->icon('heroicon-o-envelope')
                ->badge($unread->sum() ?: null)
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNull('read_at')),
        ];

        foreach (RequestCategory::cases() as $category) {
            $tabs[$category->value] = Tab::make($category->label())
                ->icon($category->icon())
                ->badge($unread[$category->value] ?? null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('category', $category));
        }

        return $tabs;
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'unread';
    }
}
