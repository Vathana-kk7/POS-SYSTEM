<?php

namespace App\DTO\Invoice;

class RecordInvoicePaymentDTO
{
    public function __construct(
        public string $amount,
        public string $payment_method,
        public ?string $reference_no = null,
        public ?string $notes = null,
    ) {}
}
