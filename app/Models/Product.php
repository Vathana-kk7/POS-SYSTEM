<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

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

    public function getImageAttribute(): string
    {
        return $this->getImageUrlAttribute();
    }

    public function getImageUrlAttribute(): string
    {
        $value = $this->attributes['image'] ?? null;

        if (! $value) {
            return asset('no.png');
        }

        $value = preg_replace('#^https?://[^/]+/(?:public/)?storage/#', '', (string) $value);
        if (str_starts_with($value, 'http://') || str_starts_with($value, 'https://')) {
            return $value;
        }

        $value = ltrim((string) $value, '/');
        $value = preg_replace('#^(?:public/)?storage/#', '', $value);

        $path = str_contains($value, '/') ? $value : 'products/' . $value;
        $baseUrl = rtrim(
            config('filesystems.disks.r2.url')
                ?: env('R2_PUBLIC_URL', 'https://pub-8f3f766f3f35427da03f412a30e5df8b.r2.dev'),
            '/'
        );

        return "{$baseUrl}/{$path}";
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
