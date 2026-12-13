@extends('layouts.admin')

@section('admin.content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0">Supplier Purchase Orders</h1>
        <a href="{{ route('admin.purchase-orders.create') }}" class="btn btn-primary">New Purchase Order</a>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="card shadow">
        <div class="card-body table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>PO Number</th>
                        <th>Supplier</th>
                        <th>Order Date</th>
                        <th>Expected Date</th>
                        <th>Items</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($purchaseOrders as $purchaseOrder)
                        <tr>
                            <td>{{ $purchaseOrder->po_number }}</td>
                            <td>{{ $purchaseOrder->supplier->company_name }}</td>
                            <td>{{ $purchaseOrder->order_date->format('M d, Y') }}</td>
                            <td>{{ $purchaseOrder->expected_date?->format('M d, Y') ?? '—' }}</td>
                            <td>{{ $purchaseOrder->items_count }}</td>
                            <td>{{ $purchaseOrder->status }}</td>
                            <td><a href="{{ route('admin.purchase-orders.show', $purchaseOrder) }}" class="btn btn-sm btn-outline-primary">View</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center">No purchase orders yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
            {{ $purchaseOrders->links() }}
        </div>
    </div>
</div>
@endsection
