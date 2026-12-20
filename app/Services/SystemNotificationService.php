<?php

namespace App\Services;

use App\Models\Product;
use App\Models\User;
use App\Notifications\SystemAlert;
use Illuminate\Support\Facades\Notification;

class SystemNotificationService
{
    public function notifyAdminsAndManagers(
        ?int $actorId,
        string $title,
        string $message,
        string $category,
        string $url,
    ): void {
        $recipients = User::query()
            ->whereHas('role', fn ($query) => $query->whereIn('name', ['Admin', 'Super Admin', 'Manager']))
            ->when($actorId !== null, fn ($query) => $query->where('id', '!=', $actorId))
            ->get();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new SystemAlert($title, $message, $category, $url));
        }
    }

    public function notifyLowStockCrossing(Product $product, int $stockBefore, int $stockAfter, ?int $actorId): void
    {
        $minimum = max(0, (int) $product->min_stock_level);
        if ($stockBefore <= $minimum || $stockAfter > $minimum) {
            return;
        }

        $outOfStock = $stockAfter <= 0;
        $this->notifyAdminsAndManagers(
            $actorId,
            $outOfStock ? "Out of stock: {$product->name}" : "Low stock: {$product->name}",
            $outOfStock
                ? "{$product->name} is out of stock."
                : "{$product->name} has {$stockAfter} item(s) remaining; minimum is {$minimum}.",
            'low_stock',
            '/product',
        );
    }
}
