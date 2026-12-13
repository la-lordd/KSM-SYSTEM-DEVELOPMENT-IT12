@extends('layouts.admin')

@section('admin.content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">Inventory Clerk Dashboard</h1>
            <p class="text-muted mb-0">Stock levels, movements, and purchasing</p>
        </div>
        <a href="{{ route('admin.purchase-orders.index') }}" class="btn btn-primary">
            <i class="fas fa-truck-loading me-1"></i> View Purchase Orders
        </a>
    </div>

    <div class="row">
        @foreach([
            ['Active Products', $productCount, 'fa-boxes', 'primary'],
            ['Low-Stock Products', $lowStockCount, 'fa-exclamation-triangle', 'warning'],
            ['Open Purchase Orders', $openPurchaseOrders, 'fa-truck-loading', 'success'],
        ] as [$label, $value, $icon, $color])
            <div class="col-md-4 mb-4">
                <div class="card border-left-{{ $color }} shadow h-100">
                    <div class="card-body d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-uppercase text-{{ $color }} small fw-bold">{{ $label }}</div>
                            <div class="h4 mb-0">{{ number_format($value) }}</div>
                        </div>
                        <i class="fas {{ $icon }} fa-2x text-muted"></i>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row">
        <div class="col-lg-7">
            <div class="card shadow">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <strong>Low-Stock Products</strong>
                    <a href="{{ route('admin.inventories.low_stock_alerts') }}">View alerts</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead><tr><th>Product</th><th>Current Stock</th><th>Minimum</th></tr></thead>
                        <tbody>
                        @forelse($lowStockProducts as $product)
                            <tr>
                                <td>{{ $product->name }}</td>
                                <td>{{ rtrim(rtrim(number_format((float) $product->getStockAttribute(), 2, '.', ''), '0'), '.') }} {{ $product->unit }}</td>
                                <td>{{ rtrim(rtrim(number_format((float) $product->min_stock_level, 2, '.', ''), '0'), '.') }} {{ $product->unit }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-muted py-4">No products are below their minimum stock level.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card shadow">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <strong>Recent Purchase Orders</strong>
                    <a href="{{ route('admin.purchase-orders.index') }}">View all</a>
                </div>
                <div class="list-group list-group-flush">
                    @forelse($recentPurchaseOrders as $purchaseOrder)
                        <a href="{{ route('admin.purchase-orders.show', $purchaseOrder->purchase_order_id) }}"
                           class="list-group-item list-group-item-action d-flex justify-content-between">
                            <span>{{ $purchaseOrder->po_number }} · {{ $purchaseOrder->supplier?->company_name ?? 'Supplier' }}</span>
                            <span>{{ $purchaseOrder->status }}</span>
                        </a>
                    @empty
                        <div class="list-group-item text-muted">No purchase orders yet.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
