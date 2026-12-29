<?php

namespace Tests\Unit;

use App\Models\Customer;
use Tests\TestCase;

class CustomerImageUrlTest extends TestCase
{
    public function test_customer_profile_path_uses_the_r2_public_url(): void
    {
        config([
            'filesystems.disks.r2.url' => 'https://images.example.test',
        ]);

        $customer = new Customer([
            'image' => 'customers/profile/photo.png',
        ]);

        $this->assertSame(
            'https://images.example.test/customers/profile/photo.png',
            $customer->image_url
        );
    }

    public function test_legacy_local_storage_url_is_rebased_on_r2(): void
    {
        config([
            'filesystems.disks.r2.url' => 'https://images.example.test',
        ]);

        $customer = new Customer([
            'image' => 'http://127.0.0.1:8000/storage/customers/profile/photo.png',
        ]);

        $this->assertSame(
            'https://images.example.test/customers/profile/photo.png',
            $customer->image_url
        );
    }
}
