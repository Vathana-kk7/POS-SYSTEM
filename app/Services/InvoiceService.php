<?php

namespace App\Services;

use App\DTO\Invoice\RecordInvoicePaymentDTO;
use App\Models\Invoice;
use App\Models\Sale;
use App\Repositories\Interfaces\InvoiceRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvoiceService
{
    public function __construct(private InvoiceRepositoryInterface $repo) {}

    public function paginate(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        return $this->repo->paginate($filters, $perPage);
    }

    public function findById(int $id): Invoice
    {
        return $this->repo->findById($id);
    }

    public function payments(int $id): Invoice
    {
        return $this->repo->findById($id)->load('payments.creator');
    }

    public function timeline(int $id): Invoice
    {
        return $this->repo->findById($id)->load('events.creator');
    }

    public function createForSale(Sale $sale, ?iterable $payments = null): Invoice
    {
        $sale->loadMissing(['customer', 'cashier']);
        $totalCents = self::toCents((string) $sale->total);
        $paymentRows = $payments === null
            ? collect([[
                'amount' => self::fromCents(min($totalCents, self::toCents((string) $sale->amount_paid))),
                'payment_method' => $sale->payment_method,
                'reference_no' => null,
                'notes' => 'Payment recorded with original sale.',
                'paid_at' => $sale->sale_date,
                'created_by' => $sale->user_id,
            ]])
            : collect($payments);
        $remainingToApply = $totalCents;
        $appliedPayments = [];
        foreach ($paymentRows as $payment) {
            $paymentAmount = self::toCents((string) data_get($payment, 'amount', '0'));
            $appliedAmount = min($remainingToApply, $paymentAmount);
            if ($appliedAmount > 0) {
                $appliedPayments[] = [
                    'amount' => self::fromCents($appliedAmount),
                    'payment_method' => (string) data_get($payment, 'payment_method', $sale->payment_method),
                    'reference_no' => data_get($payment, 'reference_no') ?? data_get($payment, 'transaction_id'),
                    'notes' => data_get($payment, 'notes'),
                    'paid_at' => data_get($payment, 'paid_at') ?? $sale->sale_date,
                    'created_by' => $sale->user_id,
                ];
                $remainingToApply -= $appliedAmount;
            }
        }
        $paidCents = $totalCents - $remainingToApply;
        $balanceCents = max(0, $totalCents - $paidCents);
        $status = self::paymentStatus($paidCents, $balanceCents);

        $invoice = $this->repo->create([
            'sale_id' => $sale->id,
            'invoice_no' => $sale->invoice_no,
            'customer_id' => $sale->customer_id,
            'bill_to_name' => $sale->customer?->name ?? 'Walk-in customer',
            'bill_to_email' => $sale->customer?->email,
            'bill_to_phone' => $sale->customer?->phone,
            'bill_to_address' => $sale->customer?->address,
            'invoice_date' => $sale->sale_date,
            'salesperson_name' => $sale->cashier?->name,
            'subtotal' => $sale->subtotal,
            'discount' => $sale->discount,
            'tax' => $sale->tax,
            'total_amount' => $sale->total,
            'amount_paid' => self::fromCents($paidCents),
            'balance_due' => self::fromCents($balanceCents),
            'status' => $status,
            'notes' => $sale->notes,
            'created_by' => $sale->user_id,
        ]);

        $this->repo->createEvent($invoice, [
            'created_by' => $sale->user_id,
            'event_type' => 'invoice_created',
            'description' => 'Invoice created from completed sale.',
            'metadata' => ['sale_id' => $sale->id],
        ]);

        $runningPaidCents = 0;
        foreach ($appliedPayments as $payment) {
            $this->repo->createPayment($invoice, $payment);
            $runningPaidCents += self::toCents($payment['amount']);
            $this->repo->createEvent($invoice, [
                'created_by' => $payment['created_by'],
                'event_type' => $runningPaidCents >= $totalCents ? 'invoice_paid' : 'partial_payment_received',
                'description' => $runningPaidCents >= $totalCents
                    ? 'Invoice paid in full.'
                    : 'Partial payment received with original sale.',
                'metadata' => [
                    'amount' => $payment['amount'],
                    'balance_due' => self::fromCents(max(0, $totalCents - $runningPaidCents)),
                ],
            ]);
        }

        return $invoice;
    }

    public function recordPayment(int $invoiceId, int $userId, RecordInvoicePaymentDTO $dto): Invoice
    {
        return DB::transaction(function () use ($invoiceId, $userId, $dto) {
            $invoice = $this->repo->lockById($invoiceId);
            if ($invoice->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'invoice' => 'Payments cannot be recorded for a cancelled invoice.',
                ]);
            }

            $balanceCents = self::toCents((string) $invoice->balance_due);
            $paymentCents = self::toCents($dto->amount);
            if ($paymentCents > $balanceCents) {
                throw ValidationException::withMessages([
                    'amount' => 'Payment cannot exceed the invoice balance due.',
                ]);
            }

            $paidCents = self::toCents((string) $invoice->amount_paid) + $paymentCents;
            $remainingCents = $balanceCents - $paymentCents;
            $status = self::paymentStatus($paidCents, $remainingCents);

            $this->repo->createPayment($invoice, [
                'created_by' => $userId,
                'amount' => self::fromCents($paymentCents),
                'payment_method' => $dto->payment_method,
                'reference_no' => $dto->reference_no,
                'notes' => $dto->notes,
                'paid_at' => now(),
            ]);
            $invoice->update([
                'amount_paid' => self::fromCents($paidCents),
                'balance_due' => self::fromCents($remainingCents),
                'status' => $status,
            ]);
            $this->repo->createEvent($invoice, [
                'created_by' => $userId,
                'event_type' => $remainingCents === 0 ? 'invoice_paid' : 'partial_payment_received',
                'description' => $remainingCents === 0 ? 'Invoice paid in full.' : 'Partial payment received.',
                'metadata' => [
                    'amount' => self::fromCents($paymentCents),
                    'balance_due' => self::fromCents($remainingCents),
                ],
            ]);

            return $this->repo->findById($invoiceId);
        });
    }

    public function cancel(int $invoiceId, int $userId, string $reason): Invoice
    {
        return DB::transaction(function () use ($invoiceId, $userId, $reason) {
            $invoice = $this->repo->lockById($invoiceId);
            if ($invoice->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'invoice' => 'This invoice is already cancelled.',
                ]);
            }

            $invoice->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancelled_by' => $userId,
                'cancel_reason' => $reason,
            ]);
            $this->repo->createEvent($invoice, [
                'created_by' => $userId,
                'event_type' => 'invoice_cancelled',
                'description' => 'Invoice cancelled.',
                'metadata' => ['reason' => $reason],
            ]);

            return $this->repo->findById($invoiceId);
        });
    }

    private static function paymentStatus(int $paidCents, int $balanceCents): string
    {
        if ($balanceCents === 0) {
            return 'paid';
        }

        return $paidCents > 0 ? 'partially_paid' : 'unpaid';
    }

    private static function toCents(string $amount): int
    {
        if (! preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $amount, $matches)) {
            throw ValidationException::withMessages([
                'amount' => 'Amounts must be non-negative values with up to two decimal places.',
            ]);
        }

        return ((int) $matches[1] * 100) + (int) str_pad($matches[2] ?? '', 2, '0');
    }

    private static function fromCents(int $amount): string
    {
        return intdiv($amount, 100).'.'.str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
    }
}
