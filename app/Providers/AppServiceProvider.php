<?php

namespace App\Providers;

use App\Repositories\BankRepository;
use App\Repositories\BrandRepository;
use App\Repositories\CategoryRepository;
use App\Repositories\CustomerRepository;
use App\Repositories\GoodsReceiptRepository;
use App\Repositories\InvoiceRepository;
use App\Repositories\Interfaces\BankRepositoryInterface;
use App\Repositories\Interfaces\BrandRepositoryInterface;
use App\Repositories\Interfaces\CategoryRepositoryInterface;
use App\Repositories\Interfaces\CustomerRepositoryInterface;
use App\Repositories\Interfaces\GoodsReceiptRepositoryInterface;
use App\Repositories\Interfaces\InvoiceRepositoryInterface;
use App\Repositories\Interfaces\OrderItemRepositoryInterface;
use App\Repositories\Interfaces\OrderPaymentMethodRepositoryInterface;
use App\Repositories\Interfaces\OrderRepositoryInterface;
use App\Repositories\Interfaces\ProductRepositoryInterface;
use App\Repositories\Interfaces\PurchaseItemRepositoryInterface;
use App\Repositories\Interfaces\PurchaseRepositoryInterface;
use App\Repositories\Interfaces\SaleRepositoryInterface;
use App\Repositories\Interfaces\StockmovementRepositoryInterface;
use App\Repositories\Interfaces\StockTransferRepositoryInterface;
use App\Repositories\Interfaces\SupplierRepositoryInterface;
use App\Repositories\Interfaces\UniteRepositoryInterface;
use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Repositories\Interfaces\WarehouseRepositoryInterface;
use App\Repositories\OrderItemRepository;
use App\Repositories\OrderPaymentMethodRepository;
use App\Repositories\OrderRepository;
use App\Repositories\ProductRepository;
use App\Repositories\PurchaseItemRepository;
use App\Repositories\PurchaseRepository;
use App\Repositories\SaleRepository;
use App\Repositories\StockmovementRepository;
use App\Repositories\StockTransferRepository;
use App\Repositories\SupplierRepository;
use App\Repositories\UniteRepository;
use App\Repositories\UserRepository;
use App\Repositories\WarehouseRepository;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
        $this->app->bind(
            UserRepositoryInterface::class,
            UserRepository::class
        );
        $this->app->bind(
            BrandRepositoryInterface::class,
            BrandRepository::class,
        );
        $this->app->bind(
            CategoryRepositoryInterface::class,
            CategoryRepository::class,
        );
        $this->app->bind(
            ProductRepositoryInterface::class,
            ProductRepository::class,
        );
        $this->app->bind(
            SupplierRepositoryInterface::class,
            SupplierRepository::class,
        );
        $this->app->bind(
            PurchaseRepositoryInterface::class,
            PurchaseRepository::class,
        );
        $this->app->bind(
            PurchaseItemRepositoryInterface::class,
            PurchaseItemRepository::class,
        );
        $this->app->bind(
            SaleRepositoryInterface::class,
            SaleRepository::class,
        );
        $this->app->bind(
            GoodsReceiptRepositoryInterface::class,
            GoodsReceiptRepository::class,
        );
        $this->app->bind(
            InvoiceRepositoryInterface::class,
            InvoiceRepository::class,
        );
        $this->app->bind(
            StockmovementRepositoryInterface::class,
            StockmovementRepository::class,
        );
        $this->app->bind(
            StockTransferRepositoryInterface::class,
            StockTransferRepository::class,
        );
        $this->app->bind(
            WarehouseRepositoryInterface::class,
            WarehouseRepository::class,
        );
        $this->app->bind(
            CustomerRepositoryInterface::class,
            CustomerRepository::class,
        );
        $this->app->bind(
            OrderRepositoryInterface::class,
            OrderRepository::class,
        );
        $this->app->bind(
            OrderItemRepositoryInterface::class,
            OrderItemRepository::class,
        );
        $this->app->bind(
            UniteRepositoryInterface::class,
            UniteRepository::class,
        );
        $this->app->bind(
            OrderPaymentMethodRepositoryInterface::class,
            OrderPaymentMethodRepository::class,
        );
        $this->app->bind(
            BankRepositoryInterface::class,
            BankRepository::class,
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        ResetPassword::createUrlUsing(function ($user, string $token) {
            $query = http_build_query([
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ]);

            return rtrim(config('app.frontend_url'), '/').'/reset-password?'.$query;
        });

        RateLimiter::for('products', function ($request){
            return Limit::perMinute(300) ->by
            ( $request->user()?->id ?? $request->ip());
        });
    }
}
