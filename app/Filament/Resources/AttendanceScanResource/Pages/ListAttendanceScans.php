<?php

namespace App\Filament\Resources\AttendanceScanResource\Pages;

use App\Filament\Resources\AttendanceScanResource;
use App\Models\AttendanceSite;
use Filament\Resources\Pages\ListRecords;

class ListAttendanceScans extends ListRecords
{
    protected static string $resource = AttendanceScanResource::class;

    /**
     * Shown beside the table's total: the distance from the company a scan is accepted within
     * (the chosen company's, or every company's when they differ).
     *
     * @return array<string, string>
     */
    public function getTableToolbarNotes(): array
    {
        $siteId = $this->tableFilters['site_id']['value'] ?? null;

        $radii = AttendanceSite::query()
            ->when(filled($siteId), fn ($query) => $query->whereKey($siteId))
            ->pluck('radius_meters')
            ->unique()
            ->sort()
            ->values();

        if ($radii->isEmpty()) {
            return [];
        }

        $distance = $radii->count() === 1 ? (string) $radii->first() : "{$radii->first()}–{$radii->last()}";

        return [__('Allowed distance') => $distance.' '.__('m')];
    }
}
