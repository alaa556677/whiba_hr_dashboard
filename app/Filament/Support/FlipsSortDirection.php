<?php

namespace App\Filament\Support;

/**
 * For a list page sorted by one column: clicking that column only flips between descending and ascending,
 * never back to unsorted. The page sets its starting sort in $tableSortColumn and $tableSortDirection.
 */
trait FlipsSortDirection
{
    public function sortTable(?string $column = null, ?string $direction = null): void
    {
        if ($column === $this->tableSortColumn) {
            $direction ??= $this->tableSortDirection === 'desc' ? 'asc' : 'desc';
        }

        parent::sortTable($column, $direction);
    }
}
