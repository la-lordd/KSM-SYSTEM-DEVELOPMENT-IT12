@extends('layouts.admin')

@section('admin.content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">Cashier Dashboard</h1>
            <p class="text-muted mb-0">Your sales and product availability</p>
        </div>
        <a href="{{ route('admin.orders.create') }}" class="btn btn-primary">
            <i class="fas fa-cash-register me-1"></i> Start Sale
        </a>
    </div>

    <div class="row">
        <div class="col-md-3 mb-4">
            <div class="card shadow h-100">
                <div class="card-body">
                    <div class="text-uppercase text-primary small fw-bold">Your Sales Today</div>
                    <div class="h3 mb-0">₱{{ number_format($todayRevenue, 2) }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-4">
            <div class="card shadow h-100">
                <div class="card-body">
                    <div class="text-uppercase text-success small fw-bold">Your Orders Today</div>
                    <div class="h3 mb-0">{{ number_format($todayOrders) }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-4">
            <div class="card shadow h-100">
                <div class="card-body">
                    <div class="text-uppercase text-info small fw-bold">Average Sale Today</div>
                    <div class="h3 mb-0">₱{{ number_format($averageSaleToday, 2) }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-4">
            <div class="card shadow h-100">
                <div class="card-body">
                    <div class="text-uppercase text-warning small fw-bold">Your Sales This Month</div>
                    <div class="h3 mb-0">₱{{ number_format($monthRevenue, 2) }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12 mb-4">
            <div class="card shadow">
                <div class="card-header"><strong>Your Completed Sales Trend (Last 7 Days)</strong></div>
                <div class="card-body">
                    <div style="height: 260px; position: relative;">
                        <canvas id="cashierSalesTrend" aria-label="Your completed sales for the last seven days"></canvas>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card shadow">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <strong>Your Recent Sales</strong>
                    <a href="{{ route('admin.orders.index') }}">View your sales</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead><tr><th>Order</th><th>Customer</th><th>Amount</th><th>Status</th></tr></thead>
                        <tbody>
                        @forelse($recentOrders as $order)
                            <tr>
                                <td><a href="{{ route('admin.orders.show', $order->order_id) }}">#{{ $order->order_id }}</a></td>
                                <td>{{ $order->customer?->full_name ?? 'N/A' }}</td>
                                <td>₱{{ number_format($order->total_amount, 2) }}</td>
                                <td>{{ $order->order_status }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-4">You have no sales yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card shadow">
                <div class="card-header"><strong>Available Products</strong></div>
                <div class="list-group list-group-flush">
                    @forelse($products as $product)
                        <a class="list-group-item list-group-item-action d-flex justify-content-between"
                           href="{{ route('admin.products.show', $product->prod_id) }}">
                            <span>{{ $product->name }}</span>
                            <span>₱{{ number_format($product->price, 2) }}</span>
                        </a>
                    @empty
                        <div class="list-group-item text-muted">No active products.</div>
                    @endforelse
                </div>
                <div class="card-footer"><a href="{{ route('admin.products.index') }}">View product catalog</a></div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const canvas = document.getElementById('cashierSalesTrend');
    if (!canvas || typeof Chart === 'undefined') return;

    new Chart(canvas, {
        type: 'line',
        data: {
            labels: @json($salesChartData['labels']),
            datasets: [{
                label: 'Completed sales (₱)',
                data: @json($salesChartData['revenues']),
                borderColor: '#4e73df',
                backgroundColor: 'rgba(78, 115, 223, 0.12)',
                fill: true,
                lineTension: 0.25
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: { yAxes: [{ ticks: { beginAtZero: true } }] }
        }
    });
});
</script>
@endpush
