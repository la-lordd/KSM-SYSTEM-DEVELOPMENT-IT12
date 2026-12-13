@extends('layouts.admin')

@section('admin.content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">{{ $purchaseOrder->po_number }}</h1>
            <div>{{ $purchaseOrder->supplier->company_name }} · {{ $purchaseOrder->status }}</div>
        </div>
        <a href="{{ route('admin.purchase-orders.index') }}" class="btn btn-secondary">All Purchase Orders</a>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <div class="card shadow">
        <div class="card-body">
            <p><strong>Order date:</strong> {{ $purchaseOrder->order_date->format('M d, Y') }}
                &nbsp; <strong>Expected:</strong> {{ $purchaseOrder->expected_date?->format('M d, Y') ?? 'Not set' }}</p>
            @if($purchaseOrder->notes)<p><strong>Notes:</strong> {{ $purchaseOrder->notes }}</p>@endif

            <form method="POST" action="{{ route('admin.purchase-orders.receive', $purchaseOrder) }}">
                @csrf
                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead><tr><th>Product</th><th>Ordered</th><th>Received</th><th>Remaining</th><th>Unit Cost</th><th>Receive Now</th></tr></thead>
                        <tbody>
                            @foreach($purchaseOrder->items as $item)
                                @php($remaining = $item->quantity - $item->received_quantity)
                                <tr>
                                    <td>{{ $item->product->name }} ({{ $item->product->unit }})</td>
                                    <td>{{ rtrim(rtrim(number_format((float) $item->quantity, 2, '.', ''), '0'), '.') }}</td>
                                    <td>{{ rtrim(rtrim(number_format((float) $item->received_quantity, 2, '.', ''), '0'), '.') }}</td>
                                    <td>{{ rtrim(rtrim(number_format((float) $remaining, 2, '.', ''), '0'), '.') }}</td>
                                    <td>₱{{ number_format($item->unit_cost, 2) }}</td>
                                    <td>
                                        @if($remaining > 0 && in_array($purchaseOrder->status, ['Ordered', 'Partially Received'], true))
                                            <input type="number" name="received[{{ $item->getKey() }}]" class="form-control" min="0" max="{{ $remaining }}" step="0.01" value="0">
                                        @else
                                            <span class="text-muted">Complete</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if(in_array($purchaseOrder->status, ['Ordered', 'Partially Received'], true))
                    <button type="submit" class="btn btn-primary">Record Goods Received</button>
                @endif
            </form>
        </div>
    </div>
</div>
@endsection
