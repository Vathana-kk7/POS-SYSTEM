<?php

namespace Tests\Unit;

use App\Repositories\Interfaces\CustomerRepositoryInterface;
use App\Services\CustomerService;
use Mockery;
use Tests\TestCase;

class CustomerServiceTest extends TestCase
{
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
