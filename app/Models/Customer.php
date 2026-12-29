<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use HasFactory;

    protected $table = "customers";

    protected $fillable = [
        "name",
        "email",
        "phone",
        "address",
        "group",
        "status",
        "image",
    ];

    protected $appends = [
        'image_url',
    ];

    public function getImageUrlAttribute(): ?string
    {
        $path = $this->image;
        if (!$path) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            $localStoragePath = preg_replace('#^https?://[^/]+/(?:public/)?storage/#', '', $path);
            if ($localStoragePath === $path) {
                return $path;
            }
            $path = $localStoragePath;
        }

        $path = ltrim(preg_replace('#^(?:public/)?storage/#', '', $path), '/');
        $baseUrl = rtrim(
            config('filesystems.disks.r2.url')
                ?: env('R2_PUBLIC_URL', 'https://pub-8f3f766f3f35427da03f412a30e5df8b.r2.dev'),
            '/'
        );

        return "{$baseUrl}/{$path}";
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }
}
