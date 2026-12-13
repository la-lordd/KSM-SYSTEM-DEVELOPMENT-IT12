@extends('layouts.admin')

@section('admin.content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">Staff Activity</h1>
            <p class="text-muted mb-0">Read-only staff information and completed sales activity.</p>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('admin.staff-monitoring') }}" class="row g-2">
                <div class="col-md-9">
                    <label class="visually-hidden" for="staff-search">Search staff</label>
                    <input type="search" id="staff-search" name="search" value="{{ request('search') }}"
                           class="form-control" placeholder="Search by staff name or position">
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button class="btn btn-primary flex-grow-1" type="submit">
                        <i class="fas fa-search me-1"></i> Search
                    </button>
                    <a href="{{ route('admin.staff-monitoring') }}" class="btn btn-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow">
        <div class="card-header">
            <strong>Staff Overview</strong>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Staff Member</th>
                        <th>Position</th>
                        <th>Status</th>
                        <th>Orders Recorded</th>
                        <th>Completed Sales</th>
                        <th>Last Order</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($employees as $employee)
                        <tr>
                            <td>{{ trim($employee->fname.' '.($employee->mname ? $employee->mname.' ' : '').$employee->lname) }}</td>
                            <td>{{ $employee->position }}</td>
                            <td>
                                <span class="badge {{ $employee->status === 'Active' ? 'bg-success' : 'bg-secondary' }}">
                                    {{ $employee->status }}
                                </span>
                            </td>
                            <td>{{ number_format($employee->order_count ?? 0) }}</td>
                            <td>₱{{ number_format($employee->completed_sales ?? 0, 2) }}</td>
                            <td>{{ $employee->last_order_at ? \Carbon\Carbon::parse($employee->last_order_at)->format('M d, Y h:i A') : 'No orders' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">No staff members matched this search.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($employees->hasPages())
            <div class="card-footer d-flex justify-content-center">
                {{ $employees->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </div>
</div>
@endsection
