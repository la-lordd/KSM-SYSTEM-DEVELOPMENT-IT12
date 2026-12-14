@extends('layouts.admin')

@section('admin.content')
<div class="container-fluid">
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">
            <i class="fas fa-cash-register"></i> Create Sale
        </h1>
        <a href="{{ route('admin.orders.index') }}" class="btn btn-secondary">
            <i class="fas fa-arrow-left me-1"></i> Back to Orders
        </a>
    </div>

    @if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="fas fa-exclamation-circle"></i> {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    @endif
    @if(session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    @endif
    @if($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
    @endif

    <form action="{{ route('admin.orders.calculate') }}" method="POST">
        @csrf
        @if(array_key_exists('amount_tendered', $formData))
            <input type="hidden" name="amount_tendered" value="{{ $formData['amount_tendered'] }}">
        @endif
        @if(array_key_exists('reference_number', $formData))
            <input type="hidden" name="reference_number" value="{{ $formData['reference_number'] }}">
        @endif
        <div class="row mb-4">
            <div class="col-md-6">
                <div class="card shadow mb-4 border-left-primary">
                    <div class="card-header py-3 bg-gradient-primary text-white">
                        <h6 class="m-0 font-weight-bold"><i class="fas fa-user"></i> Customer & Order Information</h6>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label for="cus_id" class="form-label fw-bold mb-0">Select Customer <span class="text-danger">*</span></label>
                                <a href="{{ route('admin.customers.create', ['return_to' => 'sale']) }}" class="btn btn-sm btn-outline-success">
                                    <i class="fas fa-user-plus me-1"></i> Create Customer
                                </a>
                            </div>
                            <select name="cus_id" id="cus_id" class="form-control @error('cus_id') is-invalid @enderror" required>
                                <option value="">-- Select Customer --</option>
                                @foreach($customers as $customer)
                                    <option value="{{ $customer->cus_id }}" {{ old('cus_id', $selectedCustomerId) == $customer->cus_id ? 'selected' : '' }}>
                                        {{ $customer->fname }} {{ $customer->lname }} ({{ $customer->email }})
                                    </option>
                                @endforeach
                            </select>
                            @error('cus_id')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="pay_method" class="form-label fw-bold"><i class="fas fa-money-bill"></i> Payment Method <span class="text-danger">*</span></label>
                                    <select name="pay_method" id="pay_method" class="form-control @error('pay_method') is-invalid @enderror" required>
                                        <option value="Cash" {{ old('pay_method', $formData['pay_method'] ?? 'Cash') == 'Cash' ? 'selected' : '' }}>Cash</option>
                                        <option value="Cash on Delivery" {{ old('pay_method', $formData['pay_method'] ?? 'Cash') == 'Cash on Delivery' ? 'selected' : '' }}>Cash on Delivery</option>
                                        <option value="GCash" {{ old('pay_method', $formData['pay_method'] ?? 'Cash') == 'GCash' ? 'selected' : '' }}>GCash</option>
                                    </select>
                                    @error('pay_method')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="order_type" class="form-label fw-bold"><i class="fas fa-tags"></i> Order Type <span class="text-danger">*</span></label>
                                    <select name="order_type" id="order_type" class="form-control @error('order_type') is-invalid @enderror" required>
                                        <option value="Retail" {{ old('order_type', $formData['order_type'] ?? 'Retail') == 'Retail' ? 'selected' : '' }}>Retail</option>
                                        <option value="Bulk" {{ old('order_type', $formData['order_type'] ?? 'Retail') == 'Bulk' ? 'selected' : '' }}>Bulk</option>
                                    </select>
                                    @error('order_type')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                    <div class="small text-info mt-1" id="bulk-info" style="display: none;">
                                        <i class="fas fa-info-circle"></i> Bulk orders require a minimum 30% downpayment.
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="delivery_date" class="form-label fw-bold"><i class="fas fa-calendar"></i> Delivery Date</label>
                            <input type="date" name="delivery_date" class="form-control" min="{{ date('Y-m-d') }}" 
                                value="{{ old('delivery_date', $formData['delivery_date'] ?? '') }}">
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="street" class="form-label fw-bold"><i class="fas fa-road"></i> Street</label>
                                    <input type="text" name="street" class="form-control" value="{{ old('street', $formData['street'] ?? '') }}">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="city" class="form-label fw-bold"><i class="fas fa-city"></i> City</label>
                                    <input type="text" name="city" class="form-control" value="{{ old('city', $formData['city'] ?? '') }}">
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="province" class="form-label fw-bold"><i class="fas fa-map"></i> Province</label>
                                    <input type="text" name="province" class="form-control" value="{{ old('province', $formData['province'] ?? '') }}">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="delivery_cost" class="form-label fw-bold"><i class="fas fa-coins"></i> Delivery Cost</label>
                                    <div class="input-group">
                                        <span class="input-group-text">₱</span>
                                        <input type="number" name="delivery_cost" id="delivery_cost" class="form-control" 
                                            value="{{ old('delivery_cost', $formData['delivery_cost'] ?? 0) }}" min="0" step="0.01">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="special_instructions" class="form-label fw-bold"><i class="fas fa-clipboard-list"></i> Special Instructions</label>
                            <textarea name="special_instructions" class="form-control" rows="2">{{ old('special_instructions', $formData['special_instructions'] ?? '') }}</textarea>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6">
                <div class="card shadow mb-4 border-left-success">
                    <div class="card-header py-3 bg-gradient-success text-white">
                        <h6 class="m-0 font-weight-bold"><i class="fas fa-shopping-cart"></i> Product Selection</h6>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label for="product-search" class="form-label fw-bold">Search by product name or code</label>
                            <input type="search" id="product-search" class="form-control" placeholder="Type a name or SKU">
                        </div>
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover" id="productTable">
                                <thead class="table-light">
                                    <tr>
                                        <th width="32%">Product</th>
                                        <th width="15%">Price</th>
                                        <th width="14%">Available</th>
                                        <th width="15%">Quantity</th>
                                        <th width="18%">Subtotal</th>
                                        <th width="6%"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($productRows as $i => $productRow)
                                    <tr class="product-row">
                                        <td>
                                            <select name="products[{{$i}}][prod_id]" class="form-control product-select">
                                                <option value="">-- Select Product --</option>
                                                @foreach($products as $product)
                                                    <option value="{{ $product->prod_id }}" 
                                                        {{ (string) ($productRow['prod_id'] ?? '') === (string) $product->prod_id ? 'selected' : '' }}
                                                        data-price="{{ $product->price }}"
                                                        data-unit="{{ $product->unit }}"
                                                        data-stock="{{ rtrim(rtrim(number_format((float) ($product->inventories->first()?->curr_stock ?? 0), 2, '.', ''), '0'), '.') }}">
                                                        {{ $product->sku }} — {{ $product->name }} ({{ $product->category }})
                                                    </option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td class="product-price">₱0.00</td>
                                        <td class="product-stock">0</td>
                                        <td>
                                            <input type="number" name="products[{{$i}}][quantity]" class="form-control quantity-input" min="0" step="0.01" value="{{ $productRow['quantity'] ?? 0 }}">
                                            <small class="unit-text text-muted"></small>
                                        </td>
                                        <td class="product-subtotal">₱0.00</td>
                                        <td><button type="button" class="btn btn-sm btn-outline-danger remove-row" title="Remove row"><i class="fas fa-times"></i></button></td>
                                    </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr><th colspan="4" class="text-end">Items Subtotal</th><th colspan="2" id="items-subtotal">₱0.00</th></tr>
                                    <tr><th colspan="4" class="text-end">Estimated Total</th><th colspan="2" id="estimated-total">₱0.00</th></tr>
                                </tfoot>
                            </table>
                        </div>
                        <button type="button" id="add-product-row" class="btn btn-outline-primary btn-sm">
                            <i class="fas fa-plus"></i> Add another product
                        </button>
                        
                        <div class="alert alert-info mt-3">
                            <i class="fas fa-info-circle"></i> After selecting products and quantities, click "Calculate & Review" to see the total price and confirm your order.
                        </div>
                        
                        <div class="d-flex justify-content-end mt-3">
                            <button type="reset" class="btn btn-secondary me-2">
                                <i class="fas fa-undo"></i> Reset Form
                            </button>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-check-circle"></i> Calculate & Review
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const orderType = document.getElementById('order_type');
        const bulkInfo = document.getElementById('bulk-info');
        orderType.addEventListener('change', function() {
            bulkInfo.style.display = this.value === 'Bulk' ? 'block' : 'none';
        });
        if (orderType.value === 'Bulk') {
            bulkInfo.style.display = 'block';
        }

        const tbody = document.querySelector('#productTable tbody');
        const search = document.getElementById('product-search');
        let nextIndex = [...tbody.querySelectorAll('.product-select')].reduce((max, select) => {
            const index = Number(select.name.match(/\[(\d+)\]/)?.[1] ?? -1);
            return Math.max(max, index);
        }, -1) + 1;
        const peso = value => `₱${Number(value || 0).toFixed(2)}`;

        function refreshTotals() {
            let subtotal = 0;
            tbody.querySelectorAll('.product-row').forEach(row => {
                subtotal += Number(row.dataset.subtotal || 0);
            });
            const total = subtotal + Number(document.getElementById('delivery_cost').value || 0);
            document.getElementById('items-subtotal').textContent = peso(subtotal);
            document.getElementById('estimated-total').textContent = peso(total);
        }

        function refreshProductOptions() {
            const selects = [...tbody.querySelectorAll('.product-select')];
            const selected = selects.map(select => select.value).filter(Boolean);
            selects.forEach(select => {
                [...select.options].forEach(option => {
                    option.disabled = Boolean(option.value && selected.includes(option.value) && select.value !== option.value);
                });
            });
        }

        function updateRow(row) {
            const select = row.querySelector('.product-select');
            const quantityInput = row.querySelector('.quantity-input');
            const option = select.options[select.selectedIndex];
            const price = select.value ? Number(option.dataset.price) : 0;
            const stock = select.value ? Number(option.dataset.stock) : 0;
            const quantity = Number(quantityInput.value || 0);

            row.querySelector('.product-price').textContent = peso(price);
            row.querySelector('.product-stock').textContent = `${stock} ${option.dataset.unit || ''}`;
            row.querySelector('.unit-text').textContent = option.dataset.unit || '';
            quantityInput.max = stock;
            quantityInput.disabled = !select.value;

            if (select.value && quantity > stock) {
                quantityInput.value = stock;
            }

            const lineTotal = price * Number(quantityInput.value || 0);
            row.dataset.subtotal = String(lineTotal);
            row.querySelector('.product-subtotal').textContent = peso(lineTotal);
            refreshProductOptions();
            refreshTotals();
        }

        function bindRow(row) {
            row.querySelector('.product-select').addEventListener('change', () => updateRow(row));
            row.querySelector('.quantity-input').addEventListener('input', () => updateRow(row));
            row.querySelector('.remove-row').addEventListener('click', () => {
                if (tbody.querySelectorAll('.product-row').length > 1) {
                    row.remove();
                    refreshProductOptions();
                    refreshTotals();
                }
            });
            updateRow(row);
        }

        tbody.querySelectorAll('.product-row').forEach(bindRow);

        document.getElementById('add-product-row').addEventListener('click', function() {
            const source = tbody.querySelector('.product-row');
            const row = source.cloneNode(true);
            row.querySelectorAll('[name]').forEach(input => {
                input.name = input.name.replace(/\[\d+\]/, `[${nextIndex}]`);
                if (input.matches('select')) input.value = '';
                if (input.matches('input')) input.value = '0';
            });
            row.dataset.subtotal = '0';
            tbody.appendChild(row);
            nextIndex++;
            bindRow(row);
        });

        search.addEventListener('input', function() {
            const term = this.value.trim().toLowerCase();
            tbody.querySelectorAll('.product-select').forEach(select => {
                [...select.options].forEach((option, index) => {
                    option.hidden = index > 0 && !option.textContent.toLowerCase().includes(term);
                });
            });
        });

        document.getElementById('delivery_cost').addEventListener('input', refreshTotals);
    });
</script>
@endpush
@endsection
