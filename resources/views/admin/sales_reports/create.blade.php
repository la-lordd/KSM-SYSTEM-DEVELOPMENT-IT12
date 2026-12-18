@extends('layouts.admin')

@section('title', 'Create Sales Report')

@section('admin.content')
<div class="container-fluid">
    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">
            <i class="fas fa-file-alt text-dark mr-2"></i> Create New Sales Report
        </h1>
        <a href="{{ route('admin.sales_reports.index') }}" class="btn btn-secondary btn-sm">
            <i class="fas fa-arrow-left"></i> Back to Reports
        </a>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text">Report Configuration</h6>
        </div>
        <div class="card-body">
            <form action="{{ route('admin.sales_reports.store') }}" method="POST">
                @csrf
                
                <div class="row mb-3">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="report_category">Report Type<span class="text-danger">*</span></label>
                            <select class="form-control @error('report_category') is-invalid @enderror"
                                    id="report_category" name="report_category" required>
                                <option value="sales" {{ old('report_category', 'sales') === 'sales' ? 'selected' : '' }}>Sales Report</option>
                                <option value="inventory" {{ old('report_category') === 'inventory' ? 'selected' : '' }}>Inventory Report</option>
                            </select>
                            @error('report_category')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="report_type">Overview Period<span class="text-danger">*</span></label>
                            <select class="form-control @error('report_type') is-invalid @enderror"
                                    id="report_type" name="report_type" required>
                                <option value="daily" {{ old('report_type') == 'daily' ? 'selected' : '' }}>Daily</option>
                                <option value="weekly" {{ old('report_type') == 'weekly' ? 'selected' : '' }}>Weekly Summary</option>
                                <option value="monthly" {{ old('report_type') == 'monthly' ? 'selected' : '' }}>Monthly Summary</option>
                                <option value="quarterly" {{ old('report_type') == 'quarterly' ? 'selected' : '' }}>Quarterly Analysis</option>
                                <option value="yearly" {{ old('report_type') == 'yearly' ? 'selected' : '' }}>Yearly Overview</option>
                            </select>
                            @error('report_type')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <small class="form-text text-muted">Changing the period suggests a range with several chart points; you can adjust it manually.</small>
                        </div>
                    </div>
                </div>
                
                <div class="row mb-3">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="date_from">Date From<span class="text-danger">*</span></label>
                            <input type="date" class="form-control @error('date_from') is-invalid @enderror" 
                                   id="date_from" name="date_from" value="{{ old('date_from', now()->subDays(30)->format('Y-m-d')) }}" required>
                            @error('date_from')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="date_to">Date To<span class="text-danger">*</span></label>
                            <input type="date" class="form-control @error('date_to') is-invalid @enderror" 
                                   id="date_to" name="date_to" value="{{ old('date_to', now()->format('Y-m-d')) }}" required>
                            @error('date_to')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>

                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="sample_data" name="sample_data" value="1"
                           {{ old('sample_data') ? 'checked' : '' }}>
                    <label class="form-check-label" for="sample_data">Use sample data to demonstrate this report</label>
                    <small class="form-text text-muted d-block">
                        Sample values are saved only in this report snapshot; no sales or inventory transactions are created.
                    </small>
                </div>
                
                <div class="form-group mb-3">
                    <label for="description">Description</label>
                    <textarea class="form-control @error('description') is-invalid @enderror" 
                              id="description" name="description" rows="3">{{ old('description') }}</textarea>
                    @error('description')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                
                <div class="alert alert-info">
                    <i class="fas fa-info-circle mr-1"></i>
                    Reports use recorded transactions by default. Select sample data to create a clearly labeled demonstration snapshot without changing sales or stock records. Report names are assigned automatically.
                </div>
                
                <div class="form-group text-center">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save mr-1"></i> Create Report
                    </button>
                    <a href="{{ route('admin.sales_reports.index') }}" class="btn btn-secondary ml-2">
                        <i class="fas fa-times mr-1"></i> Cancel
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    var periodSelect = document.getElementById('report_type');
    var dateFromInput = document.getElementById('date_from');
    var dateToInput = document.getElementById('date_to');

    function formatDateInput(date) {
        return date.getFullYear() + '-' +
            String(date.getMonth() + 1).padStart(2, '0') + '-' +
            String(date.getDate()).padStart(2, '0');
    }

    periodSelect.addEventListener('change', function() {
        var endDate = new Date();
        var startDate = new Date(endDate.getFullYear(), endDate.getMonth(), endDate.getDate());

        if (this.value === 'daily') {
            startDate.setDate(startDate.getDate() - 29);
        } else if (this.value === 'weekly') {
            startDate.setDate(startDate.getDate() - 77);
            startDate.setDate(startDate.getDate() - ((startDate.getDay() + 6) % 7));
        } else if (this.value === 'monthly') {
            startDate.setDate(1);
            startDate.setMonth(startDate.getMonth() - 11);
        } else if (this.value === 'quarterly') {
            startDate = new Date(
                startDate.getFullYear(),
                Math.floor(startDate.getMonth() / 3) * 3 - 33,
                1
            );
        } else {
            startDate = new Date(startDate.getFullYear() - 4, 0, 1);
        }

        dateFromInput.value = formatDateInput(startDate);
        dateToInput.value = formatDateInput(endDate);
    });
});
</script>
@endpush
@endsection
