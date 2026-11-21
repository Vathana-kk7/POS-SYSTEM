<?php

namespace App\Http\Resources;

use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var Invoice $invoice */
        $invoice = $this->resource;
        $status = $invoice->status;
        if ($status !== 'cancelled') {
            if (preg_match('/^0(?:\.0+)?$/', (string) $invoice->balance_due)) {
                $status = 'paid';
            } elseif ($invoice->due_date && $invoice->due_date->lt(now()->startOfDay())) {
                $status = 'overdue';
            } elseif (preg_match('/[1-9]/', (string) $invoice->amount_paid)) {
                $status = 'partially_paid';
            } else {
                $status = 'unpaid';
            }
        }

        return [
            'id' => $invoice->id,
            'invoice_no' => $invoice->invoice_no,
            'sale_id' => $invoice->sale_id,
            'sale_order_number' => 'Sale #'.$invoice->sale_id,
            'customer_id' => $invoice->customer_id,
            'customer_name' => $invoice->bill_to_name,
            'bill_to' => [
                'name' => $invoice->bill_to_name,
                'email' => $invoice->bill_to_email,
                'phone' => $invoice->bill_to_phone,
                'address' => $invoice->bill_to_address,
            ],
            'ship_to' => [
                'name' => $invoice->ship_to_name,
                'email' => $invoice->ship_to_email,
                'phone' => $invoice->ship_to_phone,
                'address' => $invoice->ship_to_address,
            ],
            'invoice_date' => $invoice->invoice_date?->toDateString(),
            'due_date' => $invoice->due_date?->toDateString(),
            'payment_terms' => $invoice->payment_terms,
            'salesperson' => $invoice->salesperson_name,
            'subtotal' => $invoice->subtotal,
            'discount' => $invoice->discount,
            'tax' => $invoice->tax,
            'total_amount' => $invoice->total_amount,
            'amount_paid' => $invoice->amount_paid,
            'balance_due' => $invoice->balance_due,
            'status' => $status,
            'notes' => $invoice->notes,
            'cancel_reason' => $invoice->cancel_reason,
            'created_by' => $invoice->creator?->name,
            'cancelled_by' => $invoice->canceller?->name,
            'items' => $this->when(
                $invoice->relationLoaded('sale') && $invoice->sale?->relationLoaded('items'),
                fn () => $invoice->sale->items->map(fn ($item) => [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'product_name' => $item->product_name,
                    'sku' => $item->sku,
                    'description' => $item->product?->description,
                    'image' => $item->product?->image,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'discount' => $item->discount,
                    'tax' => $item->tax,
                    'amount' => $item->subtotal,
                ])->values(),
            ),
            'payments' => $this->when(
                $invoice->relationLoaded('payments'),
                fn () => InvoicePaymentResource::collection($invoice->payments),
            ),
            'timeline' => $this->when(
                $invoice->relationLoaded('events'),
                fn () => InvoiceEventResource::collection($invoice->events),
            ),
            'created_at' => $invoice->created_at?->toISOString(),
            'cancelled_at' => $invoice->cancelled_at?->toISOString(),
        ];
    }
}
