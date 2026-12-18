@extends('layouts.admin')

@section('title', 'View Sales Report')

@section('admin.content')
<style>
    .sales-report-chart {
        height: 360px;
        position: relative;
        width: 100%;
    }

    @media print {
        @page {
            size: landscape;
            margin: 12mm;
        }

        #sidebar,
        .main-navbar,
        .report-page-actions,
        .report-actions-column,
        #deleteReportModal {
            display: none !important;
        }

        #content {
            position: static !important;
            width: 100% !important;
            min-height: 0 !important;
            padding: 0 !important;
        }

        #content > .container-fluid {
            width: 100% !important;
            padding: 0 !important;
        }

        .report-details-column {
            flex: 0 0 100% !important;
            max-width: 100% !important;
        }

        .sales-report-chart {
            height: 300px !important;
            width: 100% !important;
        }

        .sales-report-chart canvas {
            height: 100% !important;
            width: 100% !important;
        }

        .report-chart-card,
        .card {
            break-inside: avoid;
            page-break-inside: avoid;
            box-shadow: none !important;
            background: #fff !important;
        }

        .table-responsive {
            overflow: visible !important;
        }
    }
</style>
<div class="container-fluid">
    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">
            <i class="fas fa-file-alt text-dark mr-2"></i> {{ $report->name }}
            @if(($data['dataSource'] ?? null) === 'sample')
                <span class="badge badge-warning">SAMPLE</span>
            @endif
        </h1>
        <div class="report-page-actions">
            <a href="{{ route('admin.sales_reports.edit', $report->report_id) }}" class="btn btn-primary btn-sm mr-2">
                <i class="fas fa-edit"></i> Edit Report
            </a>
            <a href="{{ route('admin.sales_reports.index') }}" class="btn btn-secondary btn-sm">
                <i class="fas fa-arrow-left"></i> Back to Reports
            </a>
        </div>
    </div>

    @if(($data['dataSource'] ?? null) === 'sample')
        <div class="alert alert-warning">
            <strong><i class="fas fa-flask mr-1"></i> Sample data report.</strong>
            Values are synthetic and stored only in this report; no real sales or stock records were changed.
        </div>
    @endif

    <div class="row">
        <div class="col-xl-4 col-md-6 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                Total Sales
                            </div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">₱{{ number_format($report->total_sales, 2) }}</div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-chart-line fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-4 col-md-6 mb-4">
            <div class="card border-left-danger shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">
                                Total Expenses
                            </div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">₱{{ number_format($report->total_expenses, 2) }}</div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-money-bill-wave fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-4 col-md-6 mb-4">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                Net Profit
                            </div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">₱{{ number_format($report->net_profit, 2) }}</div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-dollar-sign fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-8 report-details-column">
            <div class="card shadow mb-4 report-chart-card">
                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                    <h6 class="m-0 font-weight-bold text">Report Details</h6>
                </div>
                <div class="card-body">
                    <table class="table">
                        <tr>
                            <th style="width: 200px;">Report Name:</th>
                            <td>{{ $report->name }}</td>
                        </tr>
                        <tr>
                            <th>Report:</th>
                            <td>{{ ucfirst($report->report_category ?? 'sales') }} — {{ ucfirst($report->report_type) }} overview</td>
                        </tr>
                        @if(($data['dataSource'] ?? null) === 'sample')
                            <tr>
                                <th>Data Source:</th>
                                <td>Sample data for demonstration</td>
                            </tr>
                        @endif
                        <tr>
                            <th>Date Range:</th>
                            <td>{{ $startDate->format('M d, Y') }} to {{ $endDate->format('M d, Y') }}</td>
                        </tr>
                        <tr>
                            <th>Generated On:</th>
                            <td>{{ $report->date_generated->format('M d, Y h:i A') }}</td>
                        </tr>
                        @if($report->description)
                        <tr>
                            <th>Description:</th>
                            <td>{{ $report->description }}</td>
                        </tr>
                        @endif
                        <tr>
                            <th>Generated By:</th>
                            <td>{{ $report->employee?->getFullNameAttribute() ?? 'System' }}</td>
                        </tr>
                    </table>

                    <h5 class="mt-4">{{ ucfirst($report->report_type) }} Sales Overview</h5>
                    <div class="sales-report-chart mt-4">
                        <canvas id="salesTrendChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4 report-actions-column">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text">Actions</h6>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2">
                        <a href="{{ route('admin.sales_reports.edit', $report->report_id) }}" class="btn btn-primary btn-block">
                            <i class="fas fa-edit mr-1"></i> Edit Report
                        </a>
                        <button type="button" class="btn btn-success btn-block" onclick="window.print();">
                            <i class="fas fa-print mr-1"></i> Print Report
                        </button>
                        <button type="button" class="btn btn-danger btn-block" data-toggle="modal" data-target="#deleteReportModal">
                            <i class="fas fa-trash-alt mr-1"></i> Delete Report
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if(($report->report_category ?? 'sales') === 'inventory')
        <div class="row">
            @foreach([
                'Active Products' => $data['inventorySummary']['activeProducts'] ?? 0,
                'Products In Stock' => $data['inventorySummary']['productsInStock'] ?? 0,
                'Low-Stock Products' => $data['inventorySummary']['lowStockProducts'] ?? 0,
            ] as $label => $value)
                <div class="col-md-4 mb-3">
                    <div class="card shadow h-100"><div class="card-body">
                        <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">{{ $label }}</div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800">{{ number_format($value) }}</div>
                    </div></div>
                </div>
            @endforeach
        </div>

        <div class="card shadow mb-4">
            <div class="card-header py-3"><h6 class="m-0 font-weight-bold text">Current Inventory Snapshot</h6></div>
            <div class="card-body table-responsive">
                <table class="table table-bordered">
                    <thead class="thead-light">
                        <tr><th>Product</th><th>Category</th><th class="text-right">Units Sold</th><th class="text-right">Remaining Stock</th><th class="text-right">Minimum Stock</th></tr>
                    </thead>
                    <tbody>
                        @forelse($data['inventoryItems'] ?? [] as $item)
                            <tr>
                                <td>{{ data_get($item, 'name') }}</td>
                                <td>{{ data_get($item, 'category') }}</td>
                                <td class="text-right">{{ number_format((float) data_get($item, 'units_sold'), 2) }}</td>
                                <td class="text-right">{{ number_format((float) data_get($item, 'remaining_stock'), 2) }} {{ data_get($item, 'unit') }}</td>
                                <td class="text-right">{{ number_format((float) data_get($item, 'min_stock_level'), 2) }} {{ data_get($item, 'unit') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center">No active inventory items found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="card shadow mb-4">
        <div class="card-header py-3"><h6 class="m-0 font-weight-bold text">Fast-Moving Items &amp; Remaining Stock</h6></div>
        <div class="card-body table-responsive">
            <table class="table table-bordered">
                <thead class="thead-light">
                    <tr><th>Product</th><th>Category</th><th class="text-right">Units Sold</th><th class="text-right">Revenue</th><th class="text-right">Remaining Stock</th></tr>
                </thead>
                <tbody>
                    @forelse($data['topProducts'] ?? [] as $product)
                        <tr>
                            <td>{{ data_get($product, 'name') }}</td>
                            <td>{{ data_get($product, 'category') }}</td>
                            <td class="text-right">{{ number_format((float) data_get($product, 'units_sold'), 2) }}</td>
                            <td class="text-right">₱{{ number_format((float) data_get($product, 'revenue'), 2) }}</td>
                            <td class="text-right">{{ number_format((float) data_get($product, 'remaining_stock'), 2) }} {{ data_get($product, 'unit') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center">No product sales data available</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Delete Report Modal -->
<div class="modal fade" id="deleteReportModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title"><i class="fas fa-trash-alt"></i> Delete Report</h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete this report?</p>
                <p>This action cannot be undone.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                <form action="{{ route('admin.sales_reports.destroy', $report->report_id) }}" method="POST">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger">Delete</button>
                </form>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    Chart.defaults.global.defaultFontFamily = 'Nunito', '-apple-system,system-ui,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif';
    Chart.defaults.global.defaultFontColor = '#858796';
    var chart = document.getElementById('salesTrendChart');
    if (!chart) return;
    var trendChart = new Chart(chart, {
        type: 'line',
        data: {
            labels: @json(data_get($data, 'salesTrend.labels', [])),
            datasets: [{
                label: "Revenue",
                lineTension: 0.3,
                backgroundColor: "rgba(78, 115, 223, 0.05)",
                borderColor: "rgba(78, 115, 223, 1)",
                pointRadius: 5,
                pointHoverRadius: 7,
                data: @json(data_get($data, 'salesTrend.values', [])),
            }],
        },
        options: {
            maintainAspectRatio: false,
            scales: {
                xAxes: [{
                    gridLines: {
                        display: false,
                        drawBorder: false
                    },
                    ticks: {
                        beginAtZero: true,
                        autoSkip: true,
                        maxTicksLimit: 8,
                        maxRotation: 45,
                        minRotation: 0,
                        fontSize: 10,
                    },
                }],
                yAxes: [{
                    ticks: {
                        maxTicksLimit: 5,
                        padding: 10,
                        callback: function(value, index, values) {
                            return '₱' + Number(value).toLocaleString();
                        }
                    },
                }],
            },
            legend: {
                display: false
            },
        }
    });

    window.addEventListener('beforeprint', function() {
        trendChart.resize();
    });
    window.addEventListener('afterprint', function() {
        trendChart.resize();
    });
});
</script>
@endpush
@endsection
