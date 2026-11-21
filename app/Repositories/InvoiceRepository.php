<?php

namespace App\Repositories;

use App\Models\Invoice;
use App\Models\InvoiceEvent;
use App\Models\InvoicePayment;
use App\Repositories\Interfaces\InvoiceRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class InvoiceRepository implements InvoiceRepositoryInterface
{
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        $query = Invoice::query()->with(['sale', 'creator']);

        if (! empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(function ($query) use ($search) {
                $query->where('invoice_no', 'like', '%'.$search.'%')
                    ->orWhere('bill_to_name', 'like', '%'.$search.'%')
                    ->orWhere('bill_to_phone', 'like', '%'.$search.'%')
                    ->orWhereHas('sale', fn ($saleQuery) => $saleQuery->where('id', 'like', '%'.$search.'%'));
            });
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('invoice_date', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('invoice_date', '<=', $filters['date_to']);
        }

        if (! empty($filters['status'])) {
            $status = $filters['status'];
            if ($status === 'overdue') {
                $query->where('status', '!=', 'cancelled')
                    ->where('balance_due', '>', 0)
                    ->whereNotNull('due_date')
                    ->whereDate('due_date', '<', now()->toDateString());
            } elseif ($status === 'cancelled') {
                $query->where('status', 'cancelled');
            } elseif ($status === 'paid') {
                $query->where('status', '!=', 'cancelled')->where('balance_due', 0);
            } elseif ($status === 'partially_paid') {
                $query->where('status', '!=', 'cancelled')
                    ->where('amount_paid', '>', 0)
                    ->where('balance_due', '>', 0);
            } elseif ($status === 'unpaid') {
                $query->where('status', '!=', 'cancelled')
                    ->where('amount_paid', 0)
                    ->where('balance_due', '>', 0);
            } else {
                $query->where('status', $status);
            }
        }

        $sortBy = $filters['sort_by'] ?? 'invoice_date';
        $direction = $filters['sort_direction'] ?? 'desc';

        return $query->orderBy($sortBy, $direction)
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function findById(int $id): Invoice
    {
        return Invoice::query()
            ->with([
                'sale.items.product',
                'creator',
                'canceller',
                'payments.creator',
                'events.creator',
            ])
            ->findOrFail($id);
    }

    public function lockById(int $id): Invoice
    {
        return Invoice::query()->lockForUpdate()->findOrFail($id);
    }

    public function create(array $data): Invoice
    {
        return Invoice::query()->create($data);
    }

    public function createPayment(Invoice $invoice, array $data): InvoicePayment
    {
        return $invoice->payments()->create($data);
    }

    public function createEvent(Invoice $invoice, array $data): InvoiceEvent
    {
        return $invoice->events()->create($data);
    }
}
