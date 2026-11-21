<?php

namespace App\Repositories\Interfaces;

use App\Models\Invoice;
use App\Models\InvoiceEvent;
use App\Models\InvoicePayment;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface InvoiceRepositoryInterface
{
    public function paginate(array $filters, int $perPage): LengthAwarePaginator;

    public function findById(int $id): Invoice;

    public function lockById(int $id): Invoice;

    public function create(array $data): Invoice;

    public function createPayment(Invoice $invoice, array $data): InvoicePayment;

    public function createEvent(Invoice $invoice, array $data): InvoiceEvent;
}
