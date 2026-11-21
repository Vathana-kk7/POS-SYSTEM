<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->unique()->constrained('sales')->restrictOnDelete();
            $table->string('invoice_no')->unique();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('bill_to_name');
            $table->string('bill_to_email')->nullable();
            $table->string('bill_to_phone')->nullable();
            $table->text('bill_to_address')->nullable();
            $table->string('ship_to_name')->nullable();
            $table->string('ship_to_email')->nullable();
            $table->string('ship_to_phone')->nullable();
            $table->text('ship_to_address')->nullable();
            $table->date('invoice_date');
            $table->date('due_date')->nullable();
            $table->string('payment_terms')->nullable();
            $table->string('salesperson_name')->nullable();
            $table->decimal('subtotal', 12, 2);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('tax', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2);
            $table->decimal('amount_paid', 12, 2)->default(0);
            $table->decimal('balance_due', 12, 2);
            $table->string('status')->default('unpaid');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['invoice_date', 'status']);
            $table->index(['customer_id', 'invoice_date']);
            $table->index(['due_date', 'status']);
        });

        Schema::create('invoice_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('payment_method');
            $table->string('reference_no')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('paid_at');
            $table->timestamps();

            $table->index(['invoice_id', 'paid_at']);
        });

        Schema::create('invoice_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type');
            $table->string('description');
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['invoice_id', 'created_at']);
        });

        $sales = DB::table('sales')
            ->leftJoin('customers', 'customers.id', '=', 'sales.customer_id')
            ->select([
                'sales.*',
                'customers.name as customer_name',
                'customers.email as customer_email',
                'customers.phone as customer_phone',
                'customers.address as customer_address',
            ])
            ->orderBy('sales.id')
            ->cursor();

        foreach ($sales as $sale) {
            $totalCents = $this->toCents((string) $sale->total);
            $paidCents = min($totalCents, $this->toCents((string) $sale->amount_paid));
            $balanceCents = max(0, $totalCents - $paidCents);
            $status = $balanceCents === 0 ? 'paid' : ($paidCents > 0 ? 'partially_paid' : 'unpaid');
            $invoiceId = DB::table('invoices')->insertGetId([
                'sale_id' => $sale->id,
                'invoice_no' => $sale->invoice_no,
                'customer_id' => $sale->customer_id,
                'bill_to_name' => $sale->customer_name ?? 'Walk-in customer',
                'bill_to_email' => $sale->customer_email,
                'bill_to_phone' => $sale->customer_phone,
                'bill_to_address' => $sale->customer_address,
                'invoice_date' => substr((string) $sale->sale_date, 0, 10),
                'subtotal' => $sale->subtotal,
                'discount' => $sale->discount,
                'tax' => $sale->tax,
                'total_amount' => $sale->total,
                'amount_paid' => $this->fromCents($paidCents),
                'balance_due' => $this->fromCents($balanceCents),
                'status' => $status,
                'notes' => $sale->notes,
                'created_by' => $sale->user_id,
                'created_at' => $sale->created_at,
                'updated_at' => $sale->updated_at,
            ]);

            DB::table('invoice_events')->insert([
                'invoice_id' => $invoiceId,
                'created_by' => $sale->user_id,
                'event_type' => 'invoice_created',
                'description' => 'Invoice created from completed sale.',
                'metadata' => json_encode(['sale_id' => $sale->id]),
                'created_at' => $sale->created_at,
                'updated_at' => $sale->created_at,
            ]);

            if ($paidCents > 0) {
                DB::table('invoice_payments')->insert([
                    'invoice_id' => $invoiceId,
                    'created_by' => $sale->user_id,
                    'amount' => $this->fromCents($paidCents),
                    'payment_method' => $sale->payment_method,
                    'reference_no' => null,
                    'notes' => 'Payment recorded with original sale.',
                    'paid_at' => $sale->sale_date,
                    'created_at' => $sale->created_at,
                    'updated_at' => $sale->created_at,
                ]);
                DB::table('invoice_events')->insert([
                    'invoice_id' => $invoiceId,
                    'created_by' => $sale->user_id,
                    'event_type' => 'payment_received',
                    'description' => 'Payment received with original sale.',
                    'metadata' => json_encode(['amount' => $this->fromCents($paidCents)]),
                    'created_at' => $sale->created_at,
                    'updated_at' => $sale->created_at,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_events');
        Schema::dropIfExists('invoice_payments');
        Schema::dropIfExists('invoices');
    }

    private function toCents(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    private function fromCents(int $amount): string
    {
        return intdiv($amount, 100).'.'.str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
    }
};
