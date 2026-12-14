<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Receipt - Order #{{ $order->order_id }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            width: 74mm;
            margin: 0 auto;
            color: #111;
            font: 12px/1.35 Arial, sans-serif;
        }
        .receipt { padding: 3mm 0; }
        .center { text-align: center; }
        .right { text-align: right; }
        .muted { color: #555; }
        h1 { margin: 0; font-size: 17px; }
        p { margin: 2px 0; }
        hr { border: 0; border-top: 1px dashed #555; margin: 8px 0; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 3px 0; vertical-align: top; }
        th { text-align: left; }
        .item-name { font-weight: bold; }
        .totals td { padding: 2px 0; }
        .grand-total { font-size: 15px; font-weight: bold; }
        .no-print { margin: 12px auto; display: block; }
        @page { size: 80mm auto; margin: 3mm; }
        @media print {
            body { width: 74mm; margin: 0; }
            .no-print { display: none; }
        }
    </style>
</head>
<body>
    <button class="no-print" type="button" onclick="window.print()">Print receipt</button>
    <main class="receipt">
        <header class="center">
            <h1>KSM Sand &amp; Gravel</h1>
            <p>Del Pillar Extension, Davao City</p>
            <p class="muted">SALES RECEIPT</p>
        </header>

        <hr>
        <p><strong>Order #:</strong> {{ $order->order_id }}</p>
        <p><strong>Date:</strong> {{ \Carbon\Carbon::parse($order->order_date)->format('M d, Y h:i A') }}</p>
        <p><strong>Customer:</strong> {{ $order->customer?->fname }} {{ $order->customer?->lname }}</p>
        <p><strong>Type:</strong> {{ $order->order_type }}</p>

        <hr>
        <table>
            <thead>
                <tr>
                    <th>Item</th>
                    <th class="right">Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach($order->orderDetails as $detail)
                    <tr>
                        <td>
                            <span class="item-name">{{ $detail->product?->name ?? 'Product unavailable' }}</span><br>
                            {{ rtrim(rtrim(number_format((float) $detail->quantity, 2, '.', ''), '0'), '.') }}
                            {{ $detail->product?->unit }} × ₱{{ number_format((float) ($detail->unit_price ?? 0), 2) }}
                        </td>
                        <td class="right">₱{{ number_format((float) $detail->subtotal, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <hr>
        <table class="totals">
            <tr>
                <td>Subtotal</td>
                <td class="right">₱{{ number_format((float) $orderSummary['subtotal'], 2) }}</td>
            </tr>
            <tr>
                <td>Delivery fee</td>
                <td class="right">₱{{ number_format((float) $orderSummary['delivery_cost'], 2) }}</td>
            </tr>
            <tr class="grand-total">
                <td>Total</td>
                <td class="right">₱{{ number_format((float) $orderSummary['total_due'], 2) }}</td>
            </tr>
            <tr>
                <td>Amount paid</td>
                <td class="right">₱{{ number_format((float) $orderSummary['total_paid'], 2) }}</td>
            </tr>
            <tr>
                <td>Balance</td>
                <td class="right">₱{{ number_format(max(0, (float) $orderSummary['total_due'] - (float) $orderSummary['total_paid']), 2) }}</td>
            </tr>
        </table>

        <hr>
        <p><strong>Payment:</strong> {{ $order->payments->first()?->pay_method ?? 'N/A' }}</p>
        @if($order->payments->first()?->invoice_number)
            <p><strong>Invoice:</strong> {{ $order->payments->first()->invoice_number }}</p>
        @endif
        <p class="center">Thank you for your purchase!</p>
    </main>
    <script>
        window.addEventListener('load', () => window.print());
    </script>
</body>
</html>
