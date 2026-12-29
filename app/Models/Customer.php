<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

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

        if (preg_match('#^https?://#i', $path)) {
            $localStoragePath = preg_replace(
                '#^https?://[^/]+/(?:public/)?storage/#i',
                '',
                $path
            );
            if ($localStoragePath === $path) {
                return $path;
            }
            $path = $localStoragePath;
        }

        $path = ltrim(preg_replace('#^(?:public/)?storage/#i', '', $path), '/');

        return Storage::disk('public')->url($path);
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
