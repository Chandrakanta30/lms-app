@extends('partials.app')
@section('content')

    <div class="content-wrapper">
        <div class="card">
            <div class="card-body">
                <div
                    style="display: table; width: 100%; border: 1px solid #9aa0a6; border-collapse: collapse; margin-bottom: 1.5rem; background: #fff;">
                    <div
                        style="display: table-cell; width: 18%; text-align: center; vertical-align: middle; border-right: 1px solid #9aa0a6; padding: 14px 10px; color: #7a7a7a; font-weight: 600; line-height: 1.2;">
                        <div style="font-size: 20px;">SMS</div>
                        <div style="font-size: 17px;">Central Lab</div>
                    </div>

                    <div
                        style="display: table-cell; width: 58%; text-align: center; vertical-align: middle; border-right: 1px solid #9aa0a6; padding: 14px 10px;">
                        <h4 class="mb-0"
                            style="font-family: Georgia, 'Times New Roman', serif; font-size: 28px; font-weight: 700; color: #7a7a7a;">
                            Staff Training Log Book
                        </h4>
                    </div>

                    <div
                        style="display: table-cell; width: 24%; text-align: center; vertical-align: middle; padding: 8px 10px;">
                        <img src="{{ asset('assets/images/sms-logo.jpg') }}" alt="SMS Logo"
                            style="width: 82px; height: 82px; object-fit: contain;">
                    </div>
                </div>

                <div class="d-flex justify-content-end mb-4">
                    <button class="btn btn-primary btn-sm" data-toggle="modal" data-target="#logSessionModal"
                        data-bs-toggle="modal" data-bs-target="#logSessionModal">
                        + Add New Entry
                    </button>
                </div>

                <form method="GET" action="{{ route('sessions.index') }}" class="border rounded p-3 mb-4 bg-light">
                    <div class="row">
                        <div class="col-md-2">
                            <label>Trainee</label>
                            <select name="trainee_id" class="form-control">
                                <option value="">All Users</option>
                                @foreach ($trainees as $t)
                                    <option value="{{ $t->id }}"
                                        {{ (string) request('trainee_id') === (string) $t->id ? 'selected' : '' }}>
                                        {{ $t->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label>Training / Topic</label>
                            <input type="text" name="topic" class="form-control"
                                value="{{ request('topic') ?: $selectedTraining->name ?? '' }}"
                                placeholder="Search SOP or topic">
                        </div>
                        <div class="col-md-2">
                            <label>Status</label>
                            <select name="status" class="form-control">
                                <option value="">All Status</option>
                                <option value="pending" {{ $selectedStatus === 'pending' ? 'selected' : '' }}>Pending
                                </option>
                                <option value="passed" {{ $selectedStatus === 'passed' ? 'selected' : '' }}>Passed</option>
                                <option value="not_completed" {{ $selectedStatus === 'not_completed' ? 'selected' : '' }}>Not Completed</option>
                                <option value="failed" {{ $selectedStatus === 'failed' ? 'selected' : '' }}>Failed</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label>Date From</label>
                            <input type="date" name="date_from" class="form-control" value="{{ request('date_from') }}">
                        </div>
                        <div class="col-md-2">
                            <label>Date To</label>
                            <input type="date" name="date_to" class="form-control" value="{{ request('date_to') }}">
                        </div>
                        <div class="col-md-1 d-flex align-items-end">
                            <div class="w-100">
                                <button type="submit" class="btn btn-primary btn-block">Search</button>
                                <a href="{{ route('sessions.index') }}" class="btn btn-light btn-block">Reset</a>
                            </div>
                        </div>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-bordered text-center">
                        <thead class="bg-light">
                            <tr>
                                <th>S.No.</th>
                                <th>Employee Code</th>
                                <th>Name of the Trainee</th>
                                <th>Department</th>
                                <th>Type of Training</th>
                                <th>Topic Name</th>
                                <th>Duration</th>
                                <th>Name of the Trainer</th>
                                <th>Status</th>
                                <th>Signature of the Trainer</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($assignments as $index => $assignment)
                                <tr>
                                    <td>{{ $assignments->firstItem() + $index }}</td>
                                    <td>{{ $assignment->user->corporate_id ?? 'N/A' }}</td>
                                    <td class="text-left">{{ $assignment->user->name ?? 'N/A' }}</td>
                                    <td class="text-left">{{ $assignment->user->department->name ?? 'N/A' }}</td>
                                    <td class="text-left">{{ $assignment->module->name ?? 'N/A' }}</td>
                                    <td class="text-left">
                                        @php
                                            $topicNames = $assignment->module && $assignment->module->documents
                                                ? $assignment->module->documents
                                                    ->map(fn ($document) => trim(($document->doc_name ?? '') . ($document->doc_number ? ' - ' . $document->doc_number : '')))
                                                    ->filter()
                                                    ->implode(', ')
                                                : '';
                                        @endphp
                                        {{ $topicNames !== '' ? $topicNames : 'N/A' }}
                                    </td>
                                    <td>
                                        @php
                                            $durationMinutes = $assignment->attendance_duration;
                                        @endphp
                                        {{ $durationMinutes !== null ? intdiv($durationMinutes, 60) . 'h ' . $durationMinutes % 60 . 'm' : 'N/A' }}
                                    </td>
                                    <td>{{ $assignment->trainer_name ?? 'N/A' }}</td>

                                    <td>
                                        @if (($assignment->display_status ?? $assignment->status ?? 'pending') === 'passed')
                                            <span class="badge {{ $assignment->status_class ?? 'badge-success' }} p-2 text-uppercase">Passed</span>
                                        @elseif (($assignment->display_status ?? $assignment->status ?? 'pending') === 'failed')
                                            <span class="badge {{ $assignment->status_class ?? 'badge-danger' }} p-2 text-uppercase">Failed</span>
                                        @else
                                            <span class="badge {{ $assignment->status_class ?? 'badge-warning' }} p-2 text-uppercase">
                                                {{ $assignment->status_label ?? 'Pending' }}
                                            </span>
                                        @endif
                                    </td>

                                    <td class="align-middle">
                                        @if ($assignment->is_self_training ?? false)
                                            @if (($assignment->status ?? 'pending') === 'passed')
                                                <div class="d-flex flex-column align-items-center">
                                                    <div class="signature-box p-1"
                                                        style="border: 1px dashed #28a745; background: #f0fff4; border-radius: 4px; min-width: 120px;">
                                                        <i class="fas fa-certificate text-success mb-1"
                                                            title="Self Signature"></i>
                                                        <div class="signature-text"
                                                            style="font-family: 'Dancing Script', cursive; font-size: 1.2rem; color: #003366;">
                                                            {{ $assignment->user->name ?? 'N/A' }}
                                                        </div>
                                                    </div>
                                                    <small class="text-muted mt-1" style="font-size: 0.7rem;">
                                                        Self Training<br>
                                                        {{ optional($assignment->latest_exam_result)->created_at ? \Carbon\Carbon::parse(optional($assignment->latest_exam_result)->created_at)->format('d M Y') : '' }}
                                                    </small>
                                                </div>
                                            @else
                                                <span class="badge badge-warning p-2">
                                                    <i class="fas fa-clock mr-1"></i>
                                                    {{ ($assignment->display_status ?? $assignment->status ?? 'pending') === 'failed' ? 'Not complete' : 'Pending' }}
                                                </span>
                                            @endif
                                        @elseif ($assignment->is_approved ?? false)
                                            <div class="d-flex flex-column align-items-center">
                                                <div class="signature-box p-1"
                                                    style="border: 1px dashed #28a745; background: #f0fff4; border-radius: 4px; min-width: 120px;">
                                                    <i class="fas fa-certificate text-success mb-1"
                                                        title="Verified Signature"></i>
                                                    <div class="signature-text"
                                                        style="font-family: 'Dancing Script', cursive; font-size: 1.2rem; color: #003366;">
                                                        {{ $assignment->approved_name ?? 'N/A' }}
                                                    </div>
                                                </div>
                                                <small class="text-muted mt-1" style="font-size: 0.7rem;">
                                                    Digitally Approved<br>
                                                    {{ $assignment->approved_at_display ?? '' }}
                                                </small>
                                            </div>
                                        @else
                                            @php
                                                $canSignAndApprove = $assignment->can_sign_and_approve ?? false;
                                                $currentUser = auth()->user();
                                                $isPrivilegedApprover =
                                                    $currentUser &&
                                                    $currentUser->hasRole([
                                                        'Admin',
                                                        'Super Admin',
                                                        'admin',
                                                        'super admin',
                                                        'super-admin',
                                                        'Coordinator',
                                                        'coordinator',
                                                        'Co-ordinator',
                                                        'co-ordinator',
                                                    ]);
                                                $isAssignedTrainer =
                                                    $currentUser && $assignment->module && $assignment->module->trainers
                                                        ? $assignment->module->trainers->contains(
                                                            'id',
                                                            $currentUser->id,
                                                        )
                                                        : false;
                                                $canShowApproval = $isPrivilegedApprover || $isAssignedTrainer;
                                            @endphp

                                            @if ($canShowApproval)
                                                <form action="{{ route('sessions.approve', $assignment->id) }}"
                                                    method="POST">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="btn btn-sm btn-success px-3 shadow-sm"
                                                        {{ !$canSignAndApprove ? 'disabled' : '' }}>
                                                        <i class="fas fa-signature mr-1"></i> Sign & Approve
                                                    </button>
                                                </form>
                                                @if (!$canSignAndApprove)
                                                    <small class="text-danger d-block mt-2">
                                                        Disabled until the trainee passes the exam.
                                                    </small>
                                                @endif
                                            @else
                                                <span class="badge badge-warning p-2">
                                                    <i class="fas fa-clock mr-1"></i> Awaiting Trainer
                                                </span>
                                            @endif
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10">No register entries found.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="d-flex justify-content-center mt-4">
                    {{ $assignments->links('pagination::bootstrap-4') }}
                </div>
            </div>
        </div>


        <div class="modal fade" id="logSessionModal" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog">
                <form action="{{ route('sessions.store') }}" method="POST" class="modal-content">
                    @csrf
                    <div class="modal-header">
                        <h5>Log Training Session</h5>
                    </div>
                    <div class="modal-body">
                        <div class="form-group">
                            <label>Date of Training</label>
                            <input type="date" name="training_date" class="form-control" value="{{ date('Y-m-d') }}"
                                required>
                        </div>
                        <div class="form-group">
                            <label>Trainee</label>
                            <select name="trainee_id" class="form-control select2" required>
                                @foreach ($trainees as $t)
                                    <option value="{{ $t->id }}">{{ $t->name }}
                                        ({{ $t->department->name ?? '' }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Trainer (Leader)</label>
                            <select name="trainer_id" class="form-control">
                                <option value="">Optional for self training</option>
                                @foreach ($trainers as $trainer)
                                    <option value="{{ $trainer->id }}">{{ $trainer->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="row">
                            <div class="col-6">
                                <label>Register No.</label>
                                <input type="text" name="register_no" class="form-control" placeholder="e.g. R-01"
                                    required>
                            </div>
                            <div class="col-6">
                                <label>Page No.</label>
                                <input type="text" name="page_no" class="form-control" placeholder="e.g. 45"
                                    required>
                            </div>
                        </div>
                        <div class="form-group mt-3">
                            <label>Topic</label>
                            <textarea name="topic" class="form-control" rows="2" placeholder="e.g. Safety SOP Training" required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-success">Update Register</button>
                    </div>
                </form>
            </div>
        </div>

    </div>




@endsection
