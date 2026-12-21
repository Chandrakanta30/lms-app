@extends('partials.app')

@section('title', 'Refresher Document Tracking')

@section('content')
    <div class="content-wrapper">
        <div class="card shadow-sm">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
                    <div>
                        <h4 class="card-title mb-1">Document Tracking</h4>
                        <p class="text-muted mb-0">{{ $training->name }}</p>
                    </div>
                    <a href="{{ route('dashboard') }}" class="btn btn-outline-primary">Back to Dashboard</a>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0" style="font-size:0.88rem;">
                        <thead style="background:rgba(15,23,42,0.03);">
                            <tr>
                                <th class="px-4 py-3 fw-semibold">Employee</th>
                                <th class="py-3 fw-semibold">Total Documents</th>
                                <th class="py-3 fw-semibold">Completed</th>
                                <th class="py-3 fw-semibold">Pending</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($training->employees as $employee)
                                <tr>
                                    <td class="px-4 py-3 fw-medium">{{ $employee->name }}</td>
                                    <td class="py-3">{{ $employee->total }}</td>
                                    <td class="py-3 text-success fw-semibold">
                                        <details>
                                            <summary style="cursor:pointer;">{{ $employee->completed }}</summary>
                                            <ul class="list-unstyled mb-0 mt-2">
                                                @forelse($employee->documents->where('status', 'completed') as $document)
                                                    <li class="small mb-1">{{ $document->name }}</li>
                                                @empty
                                                    <li class="small text-muted">No documents completed.</li>
                                                @endforelse
                                            </ul>
                                        </details>
                                    </td>
                                    <td class="py-3 text-warning fw-semibold">
                                        <details>
                                            <summary style="cursor:pointer;">{{ $employee->pending }}</summary>
                                            <ul class="list-unstyled mb-0 mt-2">
                                                @forelse($employee->documents->where('status', 'pending') as $document)
                                                    <li class="small mb-1">{{ $document->name }}</li>
                                                @empty
                                                    <li class="small text-muted">No documents pending.</li>
                                                @endforelse
                                            </ul>
                                        </details>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-4">No employees are assigned to this refresher training.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
