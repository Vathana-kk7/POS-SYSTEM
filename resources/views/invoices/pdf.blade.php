<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $invoice['invoice_no'] }}</title>
    <style>
        @page { margin: 28px; }
        body { color: #1f2937; font-family: DejaVu Sans, sans-serif; font-size: 11px; }
        h1, h2, h3, p { margin: 0; }
        .header { border-bottom: 2px solid #1e3a8a; padding-bottom: 16px; }
        .brand { color: #1e3a8a; font-size: 20px; font-weight: bold; }
        .title { color: #111827; font-size: 24px; font-weight: bold; text-align: right; }
        .muted { color: #6b7280; }
        .section { margin-top: 20px; }
        .cards { width: 100%; }
        .card { border: 1px solid #d1d5db; padding: 12px; vertical-align: top; width: 33%; }
        .card-title { color: #1e3a8a; font-size: 12px; font-weight: bold; margin-bottom: 8px; }
        .row { margin-bottom: 5px; }
        table { border-collapse: collapse; width: 100%; }
        th { background: #f3f4f6; color: #374151; text-align: left; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th, td { border-bottom: 1px solid #e5e7eb; padding: 8px 6px; }
        .right { text-align: right; }
        .summary { margin-left: auto; margin-top: 14px; width: 250px; }
        .summary td { border: 0; padding: 5px; }
        .summary .total { border-top: 1px solid #9ca3af; color: #1e3a8a; font-size: 13px; font-weight: bold; }
        .notes { border-top: 1px solid #d1d5db; margin-top: 20px; padding-top: 12px; }
        .status { color: #166534; font-weight: bold; text-transform: uppercase; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td><div class="brand">{{ config('app.name') }}</div><p class="muted">Sales invoice</p></td>
            <td class="right">
                <h1 class="title">INVOICE</h1>
                <p>{{ $invoice['invoice_no'] }}</p>
                <p class="status">{{ str_replace('_', ' ', $invoice['status']) }}</p>
            </td>
        </tr>
    </table>

    <table class="cards section">
        <tr>
            <td class="card">
                <div class="card-title">Bill To</div>
                <div class="row"><strong>{{ $invoice['bill_to']['name'] ?: 'Walk-in customer' }}</strong></div>
                @if($invoice['bill_to']['address']) <div class="row">{{ $invoice['bill_to']['address'] }}</div> @endif
                @if($invoice['bill_to']['email']) <div class="row">{{ $invoice['bill_to']['email'] }}</div> @endif
                @if($invoice['bill_to']['phone']) <div class="row">{{ $invoice['bill_to']['phone'] }}</div> @endif
            </td>
            <td class="card">
                <div class="card-title">Ship To</div>
                @if($invoice['ship_to']['name'] || $invoice['ship_to']['address'])
                    <div class="row"><strong>{{ $invoice['ship_to']['name'] }}</strong></div>
                    @if($invoice['ship_to']['address']) <div class="row">{{ $invoice['ship_to']['address'] }}</div> @endif
                    @if($invoice['ship_to']['email']) <div class="row">{{ $invoice['ship_to']['email'] }}</div> @endif
                    @if($invoice['ship_to']['phone']) <div class="row">{{ $invoice['ship_to']['phone'] }}</div> @endif
                @else
                    <div class="muted">No separate shipping address on record.</div>
                @endif
            </td>
            <td class="card">
                <div class="card-title">Invoice Information</div>
                <div class="row">Date: {{ $invoice['invoice_date'] ?: '—' }}</div>
                <div class="row">Due: {{ $invoice['due_date'] ?: '—' }}</div>
                <div class="row">Sale: {{ $invoice['sale_order_number'] }}</div>
                <div class="row">Salesperson: {{ $invoice['salesperson'] ?: '—' }}</div>
            </td>
        </tr>
    </table>

    <div class="section">
        <table>
            <thead>
                <tr>
                    <th>#</th><th>Product</th><th>SKU</th><th>Description</th>
                    <th class="right">Qty</th><th class="right">Unit Price</th>
                    <th class="right">Discount</th><th class="right">Tax</th><th class="right">Amount</th>
                </tr>
            </thead>
            <tbody>
                @forelse($invoice['items'] ?? [] as $item)
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        <td>{{ $item['product_name'] }}</td>
                        <td>{{ $item['sku'] ?: '—' }}</td>
                        <td>{{ $item['description'] ?: '—' }}</td>
                        <td class="right">{{ $item['quantity'] }}</td>
                        <td class="right">${{ number_format((float) $item['unit_price'], 2) }}</td>
                        <td class="right">${{ number_format((float) $item['discount'], 2) }}</td>
                        <td class="right">${{ number_format((float) $item['tax'], 2) }}</td>
                        <td class="right">${{ number_format((float) $item['amount'], 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="muted">No sale items are available.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <table class="summary">
        <tr><td>Subtotal</td><td class="right">${{ number_format((float) $invoice['subtotal'], 2) }}</td></tr>
        <tr><td>Discount</td><td class="right">-${{ number_format((float) $invoice['discount'], 2) }}</td></tr>
        <tr><td>Tax</td><td class="right">${{ number_format((float) $invoice['tax'], 2) }}</td></tr>
        <tr class="total"><td>Total</td><td class="right">${{ number_format((float) $invoice['total_amount'], 2) }}</td></tr>
        <tr><td>Amount Paid</td><td class="right">${{ number_format((float) $invoice['amount_paid'], 2) }}</td></tr>
        <tr><td>Balance Due</td><td class="right">${{ number_format((float) $invoice['balance_due'], 2) }}</td></tr>
    </table>

    @if($invoice['notes'])
        <div class="notes">
            <strong>Notes</strong>
            <p>{{ $invoice['notes'] }}</p>
        </div>
    @endif
</body>
</html>
