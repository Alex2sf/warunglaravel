<?php

namespace App\Filament\Resources\Products\Pages;

use App\Exports\ProductsExcelExport;
use App\Filament\Resources\Products\ProductResource;
use App\Imports\ProductsExcelImport;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderWidgets(): array
    {
        return [
            \App\Filament\Resources\Products\Widgets\ProductStats::class,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportExcel')
                ->label('Export Excel')
                ->color('info')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(function () {
                    return Excel::download(
                        new ProductsExcelExport(),
                        'products-' . date('Y-m-d') . '.xlsx'
                    );
                }),
            Action::make('importExcel')
                ->label('Import / Update Excel')
                ->color('success')
                ->icon('heroicon-o-arrow-up-tray')
                ->modalHeading('Import & Update Produk dari Excel')
                ->modalDescription('Upload file .xlsx, .xls, atau .csv (bisa langsung pakai file hasil Export Excel). Jika SKU sudah ada, data harga/HPP/stok akan langsung diperbarui.')
                ->form([
                    FileUpload::make('file')
                        ->label('File Excel (.xlsx / .xls / .csv)')
                        ->disk('local')
                        ->directory('temp-imports')
                        ->acceptedFileTypes([
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            'application/vnd.ms-excel',
                            'text/csv',
                            'text/plain',
                        ])
                        ->required(),
                ])
                ->action(function (array $data) {
                    $filePath = Storage::disk('local')->path($data['file']);

                    try {
                        $importer = new ProductsExcelImport();
                        Excel::import($importer, $filePath);

                        $summary = "{$importer->updatedCount} produk diperbarui, {$importer->createdCount} produk baru ditambahkan.";
                        if ($importer->skippedCount > 0) {
                            $summary .= " ({$importer->skippedCount} baris dilewati)";
                        }

                        $notif = Notification::make()
                            ->title('Import Excel Selesai')
                            ->body($summary);

                        if (!empty($importer->errors)) {
                            $notif->warning()->body($summary . "\n" . implode("\n", array_slice($importer->errors, 0, 5)));
                        } else {
                            $notif->success();
                        }

                        $notif->send();
                    } catch (\Throwable $e) {
                        \Log::error('Product Excel import failed: ' . $e->getMessage(), ['exception' => $e]);
                        Notification::make()
                            ->title('Import Excel Gagal')
                            ->body('Terjadi kesalahan saat membaca file: ' . $e->getMessage())
                            ->danger()
                            ->send();
                    } finally {
                        Storage::disk('local')->delete($data['file']);
                    }
                }),
            CreateAction::make(),
        ];
    }
}
