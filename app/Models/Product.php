<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use HasFactory;

    protected $table = "products";

    protected $fillable = [
        "name",
        "stock_qty",
        "cost_price",
        "description",
        "sku",
        "image",
        "min_stock_level",
        "status",
        "product_type",
        "selling_price",
        "brand_id",
        "category_id",
        "barcode",
    ];

    protected $appends = [
        'image_url',
    ];

    public function getImageUrlAttribute(): string
    {
        $value = $this->attributes['image'] ?? null;

        if (! $value) {
            return asset('no.png');
        }

        // សម្អាត URL ចាស់ដែលជាប់ 127.0.0.1:8000/storage/ ឬ /storage/
        $value = preg_replace('#^https?://127\.0\.0\.1:8000/storage/#', '', (string) $value);
        $value = ltrim((string) $value, '/');
        $value = preg_replace('#^storage/#', '', $value);

        if (str_starts_with($value, 'http://') || str_starts_with($value, 'https://')) {
            return $value;
        }

        $r2Url = rtrim((string) config('filesystems.disks.r2.url'), '/');

        if ($r2Url !== '') {
            $path = str_contains($value, '/') ? $value : 'products/' . $value;
            return $r2Url . '/' . $path;
        }

        return Storage::disk('r2')->url($value);
    }

    // Relationships
    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function stockMovements()
    {
        return $this->hasMany(StockMovement::class);
    }

    public function warehouseStocks()
    {
        return $this->hasMany(WarehouseStock::class);
    }

    public function purchaseItems()
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function suppliers()
    {
        return $this->belongsToMany(
            Supplier::class,
            'product_supplier',
            'product_id',
            'supplier_id'
        );
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class);
    }
}
