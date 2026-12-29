<?php

namespace Tests\Unit;

use App\DTO\Customer\CreateCustomerDTO;
use App\DTO\Customer\UpdateCustomerDTO;
use App\Repositories\Interfaces\CustomerRepositoryInterface;
use App\Services\CustomerService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class CustomerServiceTest extends TestCase
{
    public function test_create_stores_customer_profile_images_on_r2(): void
    {
        Storage::fake('r2');
        config(['cache.default' => 'array']);
        $imagePath = null;
        $repository = Mockery::mock(CustomerRepositoryInterface::class);
        $repository->shouldReceive('create')
            ->once()
            ->with(Mockery::on(function (array $data) use (&$imagePath) {
                $imagePath = $data['image'] ?? null;
                return str_starts_with((string) $imagePath, 'customers/profile/');
            }))
            ->andReturn((object) ['id' => 1]);

        $service = new CustomerService($repository);
        $service->create(new CreateCustomerDTO(
            'Customer',
            '123456',
            null,
            image: UploadedFile::fake()->create('profile.png', 100, 'image/png'),
        ));

        $this->assertNotEmpty($imagePath);
        Storage::disk('r2')->assertExists($imagePath);
    }

    public function test_update_stores_customer_profile_images_on_r2(): void
    {
        Storage::fake('public');
        Storage::fake('r2');
        config(['cache.default' => 'array']);
        $oldImagePath = 'customers/profile/old.png';
        Storage::disk('public')->put($oldImagePath, 'old image');
        $imagePath = null;
        $repository = Mockery::mock(CustomerRepositoryInterface::class);
        $repository->shouldReceive('findById')
            ->once()
            ->with('1')
            ->andReturn((object) ['image' => $oldImagePath]);
        $repository->shouldReceive('update')
            ->once()
            ->with('1', Mockery::on(function (array $data) use (&$imagePath) {
                $imagePath = $data['image'] ?? null;
                return str_starts_with((string) $imagePath, 'customers/profile/');
            }))
            ->andReturn((object) ['id' => 1]);

        $service = new CustomerService($repository);
        $service->update('1', new UpdateCustomerDTO(
            'Customer',
            '123456',
            null,
            image: UploadedFile::fake()->create('profile.png', 100, 'image/png'),
        ));

        $this->assertNotEmpty($imagePath);
        Storage::disk('r2')->assertExists($imagePath);
        Storage::disk('public')->assertMissing($oldImagePath);
    }

    public function test_customer_stats_use_the_configured_cache_store(): void
    {
        config([
            'cache.default' => 'array',
            'cache.stores.redis.driver' => 'unsupported',
        ]);

        $stats = [
            'total_customers' => 4,
            'active_customers' => 3,
            'inactive_customers' => 1,
            'total_sales' => 125.5,
        ];

        $repository = Mockery::mock(CustomerRepositoryInterface::class);
        $repository->shouldReceive('stats')
            ->twice()
            ->andReturn($stats);

        $service = new CustomerService($repository);

        $this->assertSame($stats, $service->stats());
        $this->assertSame($stats, $service->stats());

        $service->clearStatsCache();

        $this->assertSame($stats, $service->stats());
    }
}
