@extends('layouts.admin')

@section('admin.content')
@php
    $currentUser = auth()->user();
    $canManageProducts = $currentUser->canAccessAdminRoute('admin.products.create');
    $canManageInventory = $currentUser->canAccessAdminRoute('admin.inventories.store');
    $canViewLowStock = $currentUser->canAccessAdminRoute('admin.inventories.low_stock_alerts');
    $canArchiveProducts = $currentUser->canAccessAdminRoute('admin.products.destroy');
    $canRestoreProducts = $currentUser->canAccessAdminRoute('admin.products.restore');
    $canViewSuppliers = $currentUser->canAccessAdminRoute('admin.suppliers.index');
@endphp
<div class="container-fluid">
    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">
            <i class="fas fa-box-open text-dark"></i> Products Management
        </h1>
        <div>
            @if($canArchiveProducts)
            <a href="{{ route('admin.products.index', $showArchived ? [] : ['archived' => 1]) }}" class="btn btn-outline-secondary mr-2">
                <i class="fas {{ $showArchived ? 'fa-boxes' : 'fa-archive' }}"></i>
                {{ $showArchived ? 'Active Products' : 'Archived Products' }}
            </a>
            @endif
            @if($canViewLowStock)
            <a href="{{ route('admin.inventories.low_stock_alerts') }}" class="btn mr-2">
                <i class="fas fa-exclamation-triangle"></i> Low Stock Alerts
            </a>
            @endif
            @if($canManageProducts)
            <a href="{{ route('admin.products.create') }}" class="btn btn-primary">
                <i class="fas fa-plus"></i> Add New Product
            </a>
            @endif
        </div>
    </div>

    <!-- Status Messages -->
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
            <i class="fas fa-check-circle"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
            <i class="fas fa-exclamation-circle"></i> {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <!-- Product Statistics -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Products</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">{{ $products->total() }}</div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-boxes fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Active Products</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                {{ $showArchived ? 0 : $activeProductCount }}
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-check-circle fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @if($canManageInventory && ! $showArchived)
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-warning shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Low Stock Items</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                {{ $products->filter(function($product) { return $product->getStockAttribute() < 10; })->count() }}
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-exclamation-triangle fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        @endif

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Categories</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                {{ $categories->count() }}
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-tags fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Products Table Card -->
    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text">Filter Products</h6>
        </div>
        <div class="card-body">
            <form action="{{ route('admin.products.index') }}" method="GET" class="mb-3">
                @if($showArchived)
                    <input type="hidden" name="archived" value="1">
                @endif
                <div class="row">
                    <div class="col-md-4">
                        <label for="category" class="form-label">Filter by Category</label>
                        <select name="category" id="category" class="form-control" onchange="this.form.submit()">
                            <option value="">All Categories</option>
                            @foreach($categories as $category)
                                <option value="{{ $category }}" {{ $category == request()->query('category') ? 'selected' : '' }}>
                                    {{ $category }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label for="status" class="form-label">Filter by Status</label>
                        <select name="status" id="status" class="form-control" onchange="this.form.submit()">
                            <option value="">All Statuses</option>
                            <option value="Active" {{ request()->query('status') == 'Active' ? 'selected' : '' }}>Active</option>
                            <option value="Inactive" {{ request()->query('status') == 'Inactive' ? 'selected' : '' }}>Inactive</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="search" class="form-label">Search by name or code</label>
                        <input type="search" name="search" id="search" class="form-control"
                               value="{{ request('search') }}" placeholder="Product name or SKU">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label d-block">&nbsp;</label>
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary flex-grow-1">
                                <i class="fas fa-search"></i>
                            </button>
                            <a href="{{ route('admin.products.index', $showArchived ? ['archived' => 1] : []) }}" class="btn btn-secondary">
                                <i class="fas fa-undo"></i>
                            </a>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text">
                <i class="fas fa-list"></i> Product Inventory List
            </h6>
        </div>
        <div class="card-body">            
            <div class="table-responsive">
                <table class="table table-bordered table-hover" id="productsTable">
                    <thead class="table-light">
                        <tr>
                            <th width="5%" class="text-center">ID</th>
                            <th width="25%" class="text-center">Product</th>
                            <th width="10%" class="text-center">Category</th>
                            <th width="10%" class="text-center">Price</th>
                            <th width="12%" class="text-center">Current Stock</th>
                            <th width="15%" class="text-center">Status</th>
                            <th width="20%" class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($products as $product)
                            <tr class="{{ $product->getStockAttribute() == 0 ? 'table-danger' : '' }}">
                                <td>{{ $product->prod_id }}</td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <div class="product-icon me-2 text-primary">
                                            <i class="fas fa-box"></i>
                                        </div>
                                        <div>
                                            <strong>{{ $product->name }}</strong>
                                            <div class="small text-muted">{{ $product->sku }}</div>
                                            @if($canViewSuppliers)
                                                <div class="small text-muted">{{ $product->supplier->company_name ?? 'No supplier' }}</div>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td><span class="badge bg-secondary">{{ $product->category }}</span></td>
                                <td>
                                    <div class="fw-bold text-primary">₱{{ number_format($product->price, 2) }}</div>
                                    <small class="text-muted">per {{ $product->unit }}</small>
                                </td>
                                <td class="text-center">
                                    <span class="badge {{ $product->getStockAttribute() <= $product->min_stock_level ? 'bg-danger' : 'bg-success' }}">
                                        {{ rtrim(rtrim(number_format((float) $product->getStockAttribute(), 2, '.', ''), '0'), '.') }} {{ $product->unit }}
                                    </span>
                                    <div class="small text-muted">Reorder at {{ rtrim(rtrim(number_format((float) $product->min_stock_level, 2, '.', ''), '0'), '.') }}</div>
                                </td>
                                <td>
                                    @if($product->archived_at)
                                        <span class="badge bg-dark"><i class="fas fa-archive"></i> Archived</span>
                                    @elseif($product->status == 'Active')
                                        <span class="badge bg-success"><i class="fas fa-check-circle"></i> Active</span>
                                    @else
                                        <span class="badge bg-secondary"><i class="fas fa-times-circle"></i> Inactive</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="d-flex gap-1 justify-content-center" role="group" aria-label="Actions">
                                        <a href="{{ route('admin.products.show', $product->prod_id) }}" 
                                           class="btn btn-sm btn-secondary text-white">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        @if($canManageProducts && ! $product->archived_at)
                                        <a href="{{ route('admin.products.edit', $product->prod_id) }}" 
                                           class="btn btn-sm btn-primary text-white">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        @endif
                                        @if($canManageInventory)
                                        <button type="button" class="btn btn-sm btn-info text-white"
                                                onclick="location.href='{{ route('admin.products.show', $product->prod_id) }}#add-stock'">
                                            <i class="fas fa-plus-circle"></i>
                                        </button>
                                        @endif
                                        @if($canArchiveProducts && $product->archived_at && $canRestoreProducts)
                                        <form action="{{ route('admin.products.restore', $product->prod_id) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-success" title="Restore product">
                                                <i class="fas fa-undo"></i>
                                            </button>
                                        </form>
                                        @elseif($canArchiveProducts && ! $product->archived_at)
                                        <form action="{{ route('admin.products.destroy', $product->prod_id) }}" 
                                              method="POST" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="button" class="btn btn-sm btn-danger text-white delete-btn"
                                                    onclick="confirmArchive(this, '{{ $product->name }}')">
                                                <i class="fas fa-archive"></i>
                                            </button>
                                        </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">
                                    <i class="fas fa-box-open me-2"></i>
                                    No products found for the selected filters.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($products->hasPages())
                <div class="d-flex justify-content-center mt-3">
                    {{ $products->withQueryString()->links('pagination::bootstrap-5') }}
                </div>
            @endif
        </div>
    </div>
</div>

@push('scripts')
<script>
    // Simple confirm delete function
    function confirmArchive(button, productName) {
        if (confirm('Archive "' + productName + '"? It will disappear from the POS but remain in past sales.')) {
            button.closest('form').submit();
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        if (typeof $.fn.DataTable === 'function') {
            if ($.fn.DataTable.isDataTable('#productsTable')) {
                $('#productsTable').DataTable().destroy();
            }

            $('#productsTable').DataTable({
                "order": [[0, "desc"]],
                "pageLength": 10,
                "lengthMenu": [[10, 25, 50, -1], [10, 25, 50, "All"]],
                "language": {
                    "search": "Quick Search:",
                    "lengthMenu": "Show _MENU_ products per page",
                    "info": "Showing _START_ to _END_ of _TOTAL_ products"
                },
                "dom": '<"top"lf>rt<"bottom"ip>',
                "responsive": true
            });
        }
    });
</script>
@endpush
@endsection