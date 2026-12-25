<?php

namespace App\Models;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use HasFactory;

    protected $table = 'products';

    protected $fillable = [
        'name',
        'sku',
        'pack_sku',
        'image_url',
        'product_type',
        'unit',
        'pack_unit',
        'pack_size',
        'price',
        'pack_price',
        'cogs',
        'pack_cogs',
        'description',
        'is_enabled',
        'is_favorite'
    ];

    /**
     * Get the image_url attribute
     */
    protected function imageUrl(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value 
                ? (filter_var($value, FILTER_VALIDATE_URL) ? $value : asset('storage/' . $value)) 
                : null,
        );
    }

    protected $casts = [
        'price' => 'integer',
        'pack_price' => 'integer',
        'pack_size' => 'integer',
        'cogs' => 'integer',
        'pack_cogs' => 'integer',
        'is_enabled' => 'boolean',
        'is_favorite' => 'boolean',
    ];

    /**
     * Hitung subtotal dengan harga grosir/pack otomatis untuk kelipatan pack_size.
     * Contoh: 1 pack isi 12 = Rp 10.000, eceran = Rp 1.000/pcs -> 12 pcs = 10.000, 13 pcs = 11.000.
     */
    public function calculateLineTotal(int $quantity): int
    {
        if ($quantity <= 0) {
            return 0;
        }
        if ($this->pack_size && $this->pack_size > 1 && $this->pack_price && $this->pack_price > 0 && $quantity >= $this->pack_size) {
            $packs = intdiv($quantity, $this->pack_size);
            $remainder = $quantity % $this->pack_size;
            return ($packs * $this->pack_price) + ($remainder * $this->price);
        }
        return $this->price * $quantity;
    }

    /**
     * Hitung HPP efektif per unit berdasarkan pack_cogs jika tersedia.
     */
    public function calculateEffectiveUnitCogs(int $quantity): int
    {
        if ($quantity <= 0) {
            return (int) $this->cogs;
        }
        if ($this->pack_size && $this->pack_size > 1 && $this->pack_cogs && $this->pack_cogs > 0) {
            $unitCogs = $this->cogs > 0 ? $this->cogs : (int) round($this->pack_cogs / $this->pack_size);
            $packs = intdiv($quantity, $this->pack_size);
            $remainder = $quantity % $this->pack_size;
            $totalCogs = ($packs * $this->pack_cogs) + ($remainder * $unitCogs);
            return (int) round($totalCogs / $quantity);
        }
        return (int) $this->cogs;
    }

    /**
     * Relasi ke master Tipe/Kategori Produk
     */
    public function productTypeRelation(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\ProductType::class, 'product_type', 'code');
    }

    /**
     * Mendapatkan data inventaris (stok) untuk Product ini.
     */
    public function inventory(): HasOne
    {
        return $this->hasOne(Inventory::class);
    }

    public function inventoryMovements()
    {
        return $this->hasMany(InventoryMovement::class)->latest();
    }

    public function orders()
    {
        return $this->belongsToMany(Order::class)
            ->using(OrderProduct::class)
            ->withPivot(...OrderProduct::PIVOT_COLUMNS)
            ->withTimestamps();
    }
}
