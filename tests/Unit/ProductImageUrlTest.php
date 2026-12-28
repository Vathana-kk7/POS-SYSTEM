<?php

namespace Tests\Unit;

use App\Models\Product;
use Tests\TestCase;

class ProductImageUrlTest extends TestCase
{
    public function test_legacy_localhost_image_is_exposed_as_an_r2_url(): void
    {
        $legacyPath = 'http://127.0.0.1:8000/storage/products/6aec6998ce6af_tus.jpg';
        $r2Url = 'https://pub-8f3f766f3f35427da03f412a30e5df8b.r2.dev/products/6aec6998ce6af_tus.jpg';

        config([
            'filesystems.disks.r2.url' => 'https://pub-8f3f766f3f35427da03f412a30e5df8b.r2.dev',
        ]);

        $product = new Product(['image' => $legacyPath]);

        $this->assertSame($r2Url, $product->image);
        $this->assertSame($r2Url, $product->image_url);
        $this->assertSame($r2Url, $product->toArray()['image']);
        $this->assertSame($legacyPath, $product->getAttributes()['image']);
    }
}
