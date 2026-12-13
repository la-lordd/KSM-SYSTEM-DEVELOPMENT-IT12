@extends('layouts.admin')

@section('admin.content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0">Create Purchase Order</h1>
        <a href="{{ route('admin.purchase-orders.index') }}" class="btn btn-secondary">Back</a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <form method="POST" action="{{ route('admin.purchase-orders.store') }}">
        @csrf
        <div class="card shadow mb-3">
            <div class="card-body">
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label for="supp_id" class="form-label">Supplier</label>
                        <select name="supp_id" id="supp_id" class="form-select" required>
                            <option value="">Select supplier</option>
                            @foreach($suppliers as $supplier)
                                <option value="{{ $supplier->supp_id }}" @selected(old('supp_id') == $supplier->supp_id)>{{ $supplier->company_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label for="order_date" class="form-label">Order Date</label>
                        <input type="date" name="order_date" id="order_date" class="form-control" value="{{ old('order_date', now()->toDateString()) }}" required>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label for="expected_date" class="form-label">Expected Delivery Date</label>
                        <input type="date" name="expected_date" id="expected_date" class="form-control" value="{{ old('expected_date') }}">
                    </div>
                </div>
                <div class="mb-3">
                    <label for="notes" class="form-label">Notes</label>
                    <textarea name="notes" id="notes" class="form-control" rows="2">{{ old('notes') }}</textarea>
                </div>
            </div>
        </div>

        <div class="card shadow mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong>Items</strong>
                <button type="button" class="btn btn-sm btn-outline-primary" id="add-item">Add Item</button>
            </div>
            <div class="card-body">
                <div id="items">
                    <div class="row purchase-order-item mb-2">
                        <div class="col-md-6">
                            <select name="items[0][prod_id]" class="form-select product-select" required>
                                <option value="">Select product</option>
                                @foreach($products as $product)
                                    <option value="{{ $product->prod_id }}" data-supplier="{{ $product->supp_id }}">{{ $product->name }} ({{ $product->unit }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2"><input type="number" name="items[0][quantity]" class="form-control" min="0.01" step="0.01" placeholder="Quantity" required></div>
                        <div class="col-md-3"><input type="number" name="items[0][unit_cost]" class="form-control" min="0" step="0.01" placeholder="Unit cost" required></div>
                        <div class="col-md-1"><button type="button" class="btn btn-outline-danger remove-item" aria-label="Remove item">&times;</button></div>
                    </div>
                </div>
            </div>
        </div>

        <button type="submit" class="btn btn-primary">Create Purchase Order</button>
    </form>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const items = document.getElementById('items');
    const supplier = document.getElementById('supp_id');
    const template = items.firstElementChild.cloneNode(true);
    let nextIndex = 1;

    function filterProducts() {
        items.querySelectorAll('.product-select').forEach(function (select) {
            Array.from(select.options).forEach(function (option) {
                option.hidden = option.value !== '' && supplier.value !== '' && option.dataset.supplier !== supplier.value;
            });
            if (select.selectedOptions[0]?.hidden) select.value = '';
        });
    }

    function addRow() {
        const row = template.cloneNode(true);
        row.querySelectorAll('[name]').forEach(function (input) {
            input.name = input.name.replace(/items\[\d+\]/, 'items[' + nextIndex + ']');
            if (input.tagName === 'SELECT') input.selectedIndex = 0;
            else input.value = '';
        });
        items.appendChild(row);
        nextIndex++;
        filterProducts();
    }

    document.getElementById('add-item').addEventListener('click', addRow);
    supplier.addEventListener('change', filterProducts);
    items.addEventListener('click', function (event) {
        if (event.target.closest('.remove-item') && items.children.length > 1) {
            event.target.closest('.purchase-order-item').remove();
        }
    });
    filterProducts();
});
</script>
@endpush
@endsection
