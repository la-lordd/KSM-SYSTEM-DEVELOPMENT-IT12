@extends('layouts.admin')

@section('admin.content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">Audit Logs</h1>
            <p class="text-muted mb-0">Recorded sales, catalog, inventory, receiving, and staff activity.</p>
        </div>
        <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-secondary">Back to Dashboard</a>
    </div>

    <div class="card shadow mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('admin.audit-logs.index') }}" class="row g-2">
                <div class="col-md-10">
                    <label class="visually-hidden" for="audit-search">Search audit logs</label>
                    <input id="audit-search" type="search" name="search" value="{{ request('search') }}"
                           class="form-control" placeholder="Search actor, action, record, or description">
                </div>
                <div class="col-md-2 d-grid">
                    <button class="btn btn-primary" type="submit"><i class="fas fa-search me-1"></i> Search</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Date and time</th>
                        <th>Staff member</th>
                        <th>Action</th>
                        <th>Record</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($logs as $log)
                        <tr>
                            <td class="text-nowrap">{{ $log->created_at->format('M d, Y h:i A') }}</td>
                            <td>
                                <div>{{ $log->actor_name }}</div>
                                <small class="text-muted">{{ $log->actor_role }}</small>
                            </td>
                            <td><span class="badge bg-secondary">{{ str_replace('.', ' ', $log->action) }}</span></td>
                            <td>{{ $log->subject_type }}{{ $log->subject_id ? ' #'.$log->subject_id : '' }}</td>
                            <td class="text-break" style="min-width: 260px; max-width: 420px;">{{ $log->description }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">No audit activity found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer">{{ $logs->links() }}</div>
    </div>
</div>
@endsection
