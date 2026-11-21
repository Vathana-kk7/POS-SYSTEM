<?php

namespace App\Http\Controllers;

use App\DTO\Invoice\RecordInvoicePaymentDTO;
use App\Http\Requests\Invoice\CancelInvoiceRequest;
use App\Http\Requests\Invoice\IndexInvoiceRequest;
use App\Http\Requests\Invoice\RecordInvoicePaymentRequest;
use App\Http\Resources\InvoiceEventResource;
use App\Http\Resources\InvoicePaymentResource;
use App\Http\Resources\InvoiceResource;
use App\Services\InvoiceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;

class InvoiceController extends Controller
{
    public function __construct(private InvoiceService $invoiceService) {}

    public function index(IndexInvoiceRequest $request)
    {
        $filters = $request->validated();
        $perPage = (int) ($filters['per_page'] ?? 20);
        unset($filters['page'], $filters['per_page']);

        return InvoiceResource::collection($this->invoiceService->paginate($filters, $perPage));
    }

    public function show(int $id): InvoiceResource
    {
        return new InvoiceResource($this->invoiceService->findById($id));
    }

    public function payments(int $id): JsonResponse
    {
        $invoice = $this->invoiceService->payments($id);

        return response()->json([
            'data' => InvoicePaymentResource::collection($invoice->payments),
        ]);
    }

    public function timeline(int $id): JsonResponse
    {
        $invoice = $this->invoiceService->timeline($id);

        return response()->json([
            'data' => InvoiceEventResource::collection($invoice->events),
        ]);
    }

    public function download(int $id)
    {
        $invoice = $this->invoiceService->findById($id);
        $data = (new InvoiceResource($invoice))->resolve();
        $pdf = Pdf::loadView('invoices.pdf', ['invoice' => $data])->setPaper('a4');

        return $pdf->download($invoice->invoice_no.'.pdf');
    }

    public function recordPayment(RecordInvoicePaymentRequest $request, int $id): InvoiceResource
    {
        $data = $request->validated();
        $invoice = $this->invoiceService->recordPayment(
            $id,
            (int) $request->user()->id,
            new RecordInvoicePaymentDTO(
                amount: (string) $data['amount'],
                payment_method: $data['payment_method'],
                reference_no: $data['reference_no'] ?? null,
                notes: $data['notes'] ?? null,
            ),
        );

        return new InvoiceResource($invoice);
    }

    public function cancel(CancelInvoiceRequest $request, int $id): InvoiceResource
    {
        $invoice = $this->invoiceService->cancel(
            $id,
            (int) $request->user()->id,
            $request->validated('reason'),
        );

        return new InvoiceResource($invoice);
    }
}
