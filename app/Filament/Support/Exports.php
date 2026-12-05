<?php

namespace App\Filament\Support;

use Illuminate\Support\Facades\Gate;
use pxlrbt\FilamentExcel\Actions\Tables\ExportAction;
use pxlrbt\FilamentExcel\Actions\Tables\ExportBulkAction;
use pxlrbt\FilamentExcel\Exports\ExcelExport;

/**
 * Excel export on every list (spec 7), shown to users with the "export" permission.
 */
class Exports
{
    /**
     * @param  class-string  $model
     */
    public static function header(string $model, string $filename): ExportAction
    {
        return ExportAction::make('export')
            ->label(__('Export to Excel'))
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->exports([ExcelExport::make()->fromTable()->withFilename($filename.'-'.now()->format('Y-m-d'))])
            ->visible(fn (): bool => Gate::allows('export', $model));
    }

    /**
     * @param  class-string  $model
     */
    public static function bulk(string $model, string $filename): ExportBulkAction
    {
        return ExportBulkAction::make('export_selected')
            ->label(__('Export selected'))
            ->exports([ExcelExport::make()->fromTable()->withFilename($filename.'-'.now()->format('Y-m-d'))])
            ->visible(fn (): bool => Gate::allows('export', $model));
    }
}
