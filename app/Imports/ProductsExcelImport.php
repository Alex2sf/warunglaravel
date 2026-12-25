<?php

namespace App\Imports;

use App\Enums\MovementReason;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class ProductsExcelImport implements ToCollection, WithHeadingRow
{
    public int $createdCount = 0;
    public int $updatedCount = 0;
    public int $skippedCount = 0;
    public array $errors = [];

    public function collection(Collection $rows): void
    {
        if ($rows->isEmpty()) {
            return;
        }

        // Kumpulkan semua SKU agar tidak N+1 query di dalam loop
        $skus = $rows->map(fn ($row) => trim((string) $this->pick($row, ['sku', 'kode', 'barcode'], '')))
            ->filter(fn ($sku) => $sku !== '')
            ->unique()
            ->values()
            ->all();

        $existingBySku = Product::with('inventory')
            ->whereIn('sku', $skus)
            ->get()
            ->keyBy(fn (Product $p) => mb_strtolower(trim($p->sku)));

        $userId = Auth::id();

        DB::transaction(function () use ($rows, &$existingBySku, $userId) {
            foreach ($rows as $index => $row) {
                $rowNum = $index + 2; // +2 karena baris 1 adalah header
                $sku = trim((string) $this->pick($row, ['sku', 'kode', 'barcode'], ''));
                $name = trim((string) $this->pick($row, ['name', 'nama', 'nama_produk'], ''));

                // Lewati baris kosong
                if ($sku === '' && $name === '') {
                    continue;
                }

                if ($sku === '') {
                    $this->skippedCount++;
                    $this->errors[] = "Baris {$rowNum}: Kolom SKU/Kode kosong.";
                    continue;
                }

                $skuKey = mb_strtolower($sku);
                $existing = $existingBySku->get($skuKey);

                $rawPrice = $this->pick($row, ['price', 'harga', 'harga_jual', 'harga_ecer']);
                $rawPackPrice = $this->pick($row, ['pack_price', 'harga_pack', 'harga_grosir']);
                $rawPackSize = $this->pick($row, ['pack_size', 'isi_pack', 'isi_per_pack']);
                $rawPackUnit = $this->pick($row, ['pack_unit', 'satuan_pack']);
                $rawPackSku = $this->pick($row, ['pack_sku', 'barcode_pack', 'sku_pack']);
                $rawCogs = $this->pick($row, ['cogs', 'hpp', 'modal']);
                $rawPackCogs = $this->pick($row, ['pack_cogs', 'hpp_pack', 'modal_pack']);
                $rawStock = $this->pick($row, ['stock', 'stok', 'quantity', 'qty']);
                $rawType = $this->pick($row, ['product_type', 'tipe_produk', 'kategori']);
                $rawUnit = $this->pick($row, ['unit', 'satuan']);
                $rawEnabled = $this->pick($row, ['is_enabled', 'aktif', 'status']);
                $rawFavorite = $this->pick($row, ['is_favorite', 'favorit']);
                $rawDesc = $this->pick($row, ['description', 'deskripsi', 'keterangan']);

                if ($existing) {
                    $updateData = [];
                    if ($name !== '') {
                        $updateData['name'] = $name;
                    }
                    if ($rawType !== null && trim((string) $rawType) !== '') {
                        $updateData['product_type'] = trim((string) $rawType);
                    }
                    if ($rawUnit !== null && trim((string) $rawUnit) !== '') {
                        $updateData['unit'] = trim((string) $rawUnit);
                    }
                    if ($rawPrice !== null && $rawPrice !== '') {
                        $updateData['price'] = $this->parseMoney($rawPrice);
                    }
                    if ($rawCogs !== null && $rawCogs !== '') {
                        $updateData['cogs'] = $this->parseMoney($rawCogs);
                    }
                    if ($rawPackUnit !== null) {
                        $updateData['pack_unit'] = trim((string) $rawPackUnit) ?: null;
                    }
                    if ($rawPackSize !== null) {
                        $ps = $this->parseMoney($rawPackSize);
                        $updateData['pack_size'] = $ps > 1 ? $ps : null;
                    }
                    if ($rawPackPrice !== null) {
                        $pp = $this->parseMoney($rawPackPrice);
                        $updateData['pack_price'] = $pp > 0 ? $pp : null;
                    }
                    if ($rawPackCogs !== null) {
                        $pc = $this->parseMoney($rawPackCogs);
                        $updateData['pack_cogs'] = $pc > 0 ? $pc : null;
                    }
                    if ($rawPackSku !== null) {
                        $updateData['pack_sku'] = trim((string) $rawPackSku) ?: null;
                    }
                    if ($rawEnabled !== null && $rawEnabled !== '') {
                        $updateData['is_enabled'] = $this->parseBool($rawEnabled, true);
                    }
                    if ($rawFavorite !== null && $rawFavorite !== '') {
                        $updateData['is_favorite'] = $this->parseBool($rawFavorite, false);
                    }
                    if ($rawDesc !== null) {
                        $updateData['description'] = trim((string) $rawDesc) ?: null;
                    }

                    if (!empty($updateData)) {
                        $existing->update($updateData);
                    }

                    $this->syncStock($existing, $rawStock, $userId);
                    $this->updatedCount++;
                } else {
                    if ($name === '') {
                        $this->skippedCount++;
                        $this->errors[] = "Baris {$rowNum} (SKU {$sku}): Nama produk wajib diisi untuk produk baru.";
                        continue;
                    }

                    $ps = $rawPackSize !== null ? $this->parseMoney($rawPackSize) : 0;
                    $pp = $rawPackPrice !== null ? $this->parseMoney($rawPackPrice) : 0;
                    $pc = $rawPackCogs !== null ? $this->parseMoney($rawPackCogs) : 0;

                    $product = Product::create([
                        'sku' => $sku,
                        'pack_sku' => ($rawPackSku !== null && trim((string) $rawPackSku) !== '') ? trim((string) $rawPackSku) : null,
                        'name' => $name,
                        'image_url' => 'products/default.png',
                        'product_type' => ($rawType !== null && trim((string) $rawType) !== '')
                            ? trim((string) $rawType)
                            : 'CONSUMABLE',
                        'unit' => ($rawUnit !== null && trim((string) $rawUnit) !== '')
                            ? trim((string) $rawUnit)
                            : 'pcs',
                        'pack_unit' => ($rawPackUnit !== null && trim((string) $rawPackUnit) !== '') ? trim((string) $rawPackUnit) : null,
                        'pack_size' => $ps > 1 ? $ps : null,
                        'price' => $this->parseMoney($rawPrice ?? 0),
                        'pack_price' => $pp > 0 ? $pp : null,
                        'cogs' => $this->parseMoney($rawCogs ?? 0),
                        'pack_cogs' => $pc > 0 ? $pc : null,
                        'is_enabled' => $rawEnabled !== null && $rawEnabled !== ''
                            ? $this->parseBool($rawEnabled, true)
                            : true,
                        'is_favorite' => $rawFavorite !== null && $rawFavorite !== ''
                            ? $this->parseBool($rawFavorite, false)
                            : false,
                        'description' => $rawDesc !== null && trim((string) $rawDesc) !== ''
                            ? trim((string) $rawDesc)
                            : null,
                    ]);

                    $this->syncStock($product, $rawStock ?? 0, $userId, true);
                    $existingBySku->put($skuKey, $product->load('inventory'));
                    $this->createdCount++;
                }
            }
        });
    }

    private function syncStock(Product $product, mixed $rawStock, ?int $userId, bool $forceCreate = false): void
    {
        if ($rawStock === null || $rawStock === '') {
            if ($forceCreate && !$product->inventory) {
                Inventory::create([
                    'product_id' => $product->id,
                    'quantity' => 0,
                    'low_stock_threshold' => 5,
                ]);
            }
            return;
        }

        $newQty = max(0, $this->parseMoney($rawStock));
        $inventory = $product->inventory;

        if (!$inventory) {
            $inventory = Inventory::create([
                'product_id' => $product->id,
                'quantity' => $newQty,
                'low_stock_threshold' => 5,
            ]);
            if ($newQty > 0) {
                InventoryMovement::create([
                    'product_id' => $product->id,
                    'user_id' => $userId,
                    'quantity_before' => 0,
                    'quantity_change' => $newQty,
                    'quantity_after' => $newQty,
                    'reason' => MovementReason::ADJUSTMENT,
                    'notes' => 'Stok awal dari Import Excel Produk',
                ]);
            }
            return;
        }

        $before = (int) $inventory->quantity;
        if ($before !== $newQty) {
            $inventory->update(['quantity' => $newQty]);
            InventoryMovement::create([
                'product_id' => $product->id,
                'user_id' => $userId,
                'quantity_before' => $before,
                'quantity_change' => $newQty - $before,
                'quantity_after' => $newQty,
                'reason' => MovementReason::ADJUSTMENT,
                'notes' => 'Update stok dari Import Excel Produk',
            ]);
        }
    }

    private function pick(Collection $row, array $keys, mixed $default = null): mixed
    {
        foreach ($keys as $key) {
            if ($row->has($key)) {
                return $row->get($key);
            }
        }
        return $default;
    }

    private function parseMoney(mixed $value): int
    {
        if (is_int($value) || is_float($value)) {
            return (int) round($value);
        }
        $cleaned = preg_replace('/[^0-9\-]/', '', (string) $value);
        return $cleaned === '' || $cleaned === '-' ? 0 : (int) $cleaned;
    }

    private function parseBool(mixed $value, bool $default): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        $str = mb_strtolower(trim((string) $value));
        if (in_array($str, ['1', 'true', 'ya', 'yes', 'y', 'aktif'], true)) {
            return true;
        }
        if (in_array($str, ['0', 'false', 'tidak', 'no', 'n', 'nonaktif'], true)) {
            return false;
        }
        return $default;
    }
}
