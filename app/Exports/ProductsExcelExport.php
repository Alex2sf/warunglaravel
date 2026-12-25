<?php

namespace App\Exports;

use App\Models\Product;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class ProductsExcelExport implements FromCollection, WithHeadings, WithMapping
{
    public function collection(): Collection
    {
        return Product::with('inventory')
            ->orderBy('name')
            ->get();
    }

    public function headings(): array
    {
        return [
            'sku',
            'name',
            'product_type',
            'unit',
            'price',
            'cogs',
            'stock',
            'is_enabled',
            'is_favorite',
            'description',
        ];
    }

    public function map($product): array
    {
        return [
            (string) $product->sku,
            (string) $product->name,
            (string) $product->product_type,
            (string) $product->unit,
            (int) $product->price,
            (int) $product->cogs,
            (int) ($product->inventory?->quantity ?? 0),
            $product->is_enabled ? 'Ya' : 'Tidak',
            $product->is_favorite ? 'Ya' : 'Tidak',
            (string) ($product->description ?? ''),
        ];
    }
}
