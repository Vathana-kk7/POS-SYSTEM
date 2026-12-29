<?php

namespace Tests\Unit;

use App\Models\Customer;
use Tests\TestCase;

class CustomerImageUrlTest extends TestCase
{
    public function test_customer_profile_path_uses_the_public_storage_url(): void
    {
        config([
            'filesystems.disks.public.url' => 'https://api.example.test/storage',
            'filesystems.disks.r2.url' => 'https://images.example.test',
        ]);

        $customer = new Customer([
            'image' => 'customers/profile/photo.png',
        ]);

        $this->assertSame(
            'https://api.example.test/storage/customers/profile/photo.png',
            $customer->image_url
        );
    }

    public function test_legacy_local_storage_url_is_rebased_on_public_storage(): void
    {
        config([
            'filesystems.disks.public.url' => 'https://api.example.test/storage',
        ]);

        $customer = new Customer([
            'image' => 'http://127.0.0.1:8000/storage/customers/profile/photo.png',
        ]);

        $this->assertSame(
            'https://api.example.test/storage/customers/profile/photo.png',
            $customer->image_url
        );
    }
}
