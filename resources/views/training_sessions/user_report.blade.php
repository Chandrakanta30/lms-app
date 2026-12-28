@extends('partials.app')

@section('content')
    <div class="content-wrapper">
        <div class="container">
            <form method="GET" action="{{ route('user.training.card', $user->id) }}"
                class="card card-body mb-3 d-print-none">
                <div class="row align-items-end">
                    <div class="col-md-4 mb-2">
                        <label for="sop_id">SOP</label>
                        <select name="sop_id" id="sop_id" class="form-control">
                            <option value="">All SOPs</option>
                            @foreach ($sopOptions as $sop)
                                <option value="{{ $sop->id }}" @selected((string) $selectedSop === (string) $sop->id)>
                                    {{ $sop->doc_name }}{{ $sop->doc_number ? ' - ' . $sop->doc_number : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3 mb-2">
                        <label for="date_from">From date</label>
                        <input type="date" name="date_from" id="date_from" class="form-control"
                            value="{{ $dateFrom }}">
                    </div>
                    <div class="col-md-3 mb-2">
                        <label for="date_to">To date</label>
                        <input type="date" name="date_to" id="date_to" class="form-control"
                            value="{{ $dateTo }}">
                    </div>
                    <div class="col-md-2 mb-2 d-flex">
                        <button type="submit" class="btn btn-primary mr-2">Filter</button>
                        <a href="{{ route('user.training.card', $user->id) }}" class="btn btn-light">Clear</a>
                    </div>
                </div>
            </form>
            <div class="d-print-none mb-3 text-right">
                <button onclick="window.print()" class="btn btn-dark">
                    <i class="mdi mdi-printer"></i> Print Training Card
                </button>
            </div>

            @php
                $rowsPerPage = 15;
                $printRows = $sessions
                    ->flatMap(function ($session) {
                        $documents = collect($session->module->documents ?? []);

                        if ($documents->isEmpty()) {
                            return collect([['session' => $session, 'document' => null]]);
                        }

                        return $documents->map(
                            fn($document) => [
                                'session' => $session,
                                'document' => $document,
                            ],
                        );
                    })
                    ->values();
                $sessionPages = $printRows->chunk($rowsPerPage);

                if ($sessionPages->isEmpty()) {
                    $sessionPages = collect([collect()]);
                }
            @endphp

            @forelse($sessionPages as $pageIndex => $pageSessions)
                @php $rowNumber = 0; @endphp
                <div class="card p-4 border-dark shadow-none training-card-page {{ $loop->last ? 'training-card-page--last' : '' }}">
                    <div class="card-body">
                        <div class="training-card-header mb-4 border border-dark">



                            <div class="training-card-header__cell training-card-header__cell--left">
                                <div class="training-card-header__brand">
                                    <div class="training-card-header__brand-line"
                                        style="color: #000 !important; -webkit-text-fill-color: #000 !important;">SMS</div>
                                    <div class="training-card-header__brand-line training-card-header__brand-line--small"
                                        style="color: #000 !important; -webkit-text-fill-color: #000 !important;">
                                        Central Lab</div>
                                </div>
                            </div>

                            <div class="training-card-header__cell training-card-header__cell--center">
                                <h3 class="mb-0 text-center"
                                    style="color: #000 !important; -webkit-text-fill-color: #000 !important;">STAFF TRAINING
                                    CARD</h3>
                            </div>

                            <div class="training-card-header__cell training-card-header__cell--right">
                                <img src="{{ asset('assets/images/sms-logo.jpg') }}" alt="SMS Logo"
                                    class="training-card-header__logo">
                            </div>
                        </div>

                        <div class="row mb-4 border-bottom pb-3">
                            <div class="col-6 py-2"><strong>NAME:</strong> {{ strtoupper($user->name) }}</div>
                            <div class="col-6 py-2"><strong>EMPLOYMENT TYPE:</strong>
                                {{ $user->employment_type ?? 'PERMANENT' }}</div>

                            <div class="col-6 py-2"><strong>DESIGNATION:</strong>
                                {{ $user->designation->name ?? 'N/A' }}</div>
                            <div class="col-6 py-2"><strong>DEPARTMENT:</strong> {{ $user->department->name ?? 'N/A' }}
                            </div>

                            <div class="col-12 py-2"><strong>EMPLOYEE CODE:</strong>
                                {{ $user->emp_code ?? ($user->corporate_id ?? '________') }}</div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-bordered border-dark mb-0">
                                <thead class="bg-light">
                                    <tr>
                                        <th width="8%">S.No.</th>
                                        <th width="14%">Date</th>
                                        <th width="25%">Topic</th>
                                        <th width="17%">Type of training</th>
                                        <th width="18%">Name of the Trainer</th>
                                        <th width="18%">Signature of the Trainer</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($pageSessions as $printRow)
                                        @php
                                            $session = $printRow['session'];
                                            $document = $printRow['document'];
                                        @endphp
                                        <tr>
                                            <td>{{ ++$rowNumber }}</td>
                                            <td>
                                                {{ $session->start_date
                                                    ? \Carbon\Carbon::parse($session->start_date)->format('d-m-Y')
                                                    : ($session->end_date
                                                        ? \Carbon\Carbon::parse($session->end_date)->format('d-m-Y')
                                                        : 'N/A') }}
                                            </td>
                                            <td>
                                                {{ $document ? ($document->doc_name ?? 'N/A') . ' - ' . ($document->doc_number ?? 'N/A') : 'N/A' }}
                                            </td>
                                            <td>{{ $document ? $session->module->name ?? 'N/A' : $session->type_label ?? 'Regular' }}
                                            </td>
                                            <td>{{ $session->trainer_name ?? 'N/A' }}</td>
                                            <td class="text-center">
                                                {{-- Self-training fallback signature is temporarily disabled.
                                                @if ($document && ($session->is_self_training ?? false) && ($session->status ?? 'pending') === 'passed')
                                                    <small><i>{{ $session->user->name ?? 'N/A' }}</i></small>
                                                @elseif ($document && ($session->is_approved ?? false))
                                                    <small><i>{{ $session->approved_name ?? 'N/A' }}</i></small>
                                                @else
                                                    <small><i>Pending</i></small>
                                                @endif --}}
                                                @if ($document && ($session->is_approved ?? false))
                                                    <small><i>{{ $session->approved_name ?? 'N/A' }}</i></small>
                                                @else
                                                    <small><i>Pending</i></small>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach

                                    @for ($i = count($pageSessions); $i < $rowsPerPage; $i++)
                                        <tr style="height: 40px;">
                                            <td>{{ ++$rowNumber }}</td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                        </tr>
                                    @endfor
                                </tbody>
                            </table>
                        </div>

                            <div class="row mt-5 training-card-page-footer">
                                <div class="col-6">
                                    <div><strong>Requested By:</strong> {{ auth()->user()->name ?? 'System User' }}
                                    </div>
                                    <div><strong>Signature:</strong> __________________________</div>
                                </div>
                                <div class="col-6 text-right">
                                    <div><strong>Format No.: SMSCL-DQA004-F01-00</strong></div>
                                    <div><strong>Timestamp:</strong> {{ now()->format('d M Y, h:i A') }}</div>
                                </div>
                            </div>
                    </div>
                </div>
            @empty
            @endforelse

            @if ($sessionPages->isEmpty())
                <div class="card p-4 border-dark shadow-none training-card-page">
                    <div class="card-body">
                        <div class="d-flex align-items-center mb-4">
                            <img src="{{ asset('assets/images/sms-logo.jpg') }}" alt="SMS Logo"
                                class="training-card-header__logo training-card-header__logo--compact">
                            <h3 class="mb-0">STAFF TRAINING CARD</h3>
                        </div>

                        <div class="row mb-4 border-bottom pb-3">
                            <div class="col-6 py-2"><strong>NAME:</strong> {{ strtoupper($user->name) }}</div>
                            <div class="col-6 py-2"><strong>EMPLOYMENT TYPE:</strong>
                                {{ $user->employment_type ?? 'PERMANENT' }}</div>

                            <div class="col-6 py-2"><strong>DESIGNATION:</strong> {{ $user->designation->name ?? 'N/A' }}
                            </div>
                            <div class="col-6 py-2"><strong>DEPARTMENT:</strong> {{ $user->department->name ?? 'N/A' }}
                            </div>

                            <div class="col-12 py-2"><strong>EMPLOYEE CODE:</strong>
                                {{ $user->emp_code ?? ($user->corporate_id ?? '________') }}</div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-bordered border-dark mb-0">
                                <thead class="bg-light">
                                    <tr>
                                        <th width="8%">S.No.</th>
                                        <th width="14%">Date</th>
                                        <th width="25%">Topic</th>
                                        <th width="17%">Type of training</th>
                                        <th width="18%">Name of the Trainer</th>
                                        <th width="18%">Signature of the Trainer</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @for ($i = 0; $i < $rowsPerPage; $i++)
                                        <tr style="height: 40px;">
                                            <td>{{ $i + 1 }}</td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                        </tr>
                                    @endfor
                                </tbody>
                            </table>
                        </div>

                        <div class="row mt-5 training-card-page-footer">
                            <div class="col-6">
                                <div><strong>Requested By:</strong> {{ auth()->user()->name ?? 'System User' }}</div>
                                <div><strong>Signature:</strong> __________________________</div>
                            </div>
                            <div class="col-6 text-right">
                                <div><strong>Timestamp:</strong> {{ now()->format('d M Y, h:i A') }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <style>
        .training-card-header {
            display: flex;
            align-items: stretch;
            width: 100%;
            min-height: 100px;
            background: #fff;
        }

        .training-card-header__cell {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 12px 16px;
            min-height: 100px;
        }

        .training-card-header__cell--left,
        .training-card-header__cell--right {
            flex: 0 0 25%;
        }

        .training-card-header__cell--center {
            flex: 0 0 50%;
        }

        .training-card-header__cell--left {
            border-right: 1px solid #000;
        }

        .training-card-header__cell--right {
            border-left: 1px solid #000;
        }

        .training-card-header__brand {
            text-align: center;
            line-height: 1.1;
        }

        .training-card-header__brand-line {
            font-size: 20px;
        }

        .training-card-header__brand-line--small {
            font-size: 16px;
        }

        .training-card-header__logo {
            width: 70px;
            height: 70px;
            object-fit: contain;
            display: block;
        }

        .training-card-header__logo--compact {
            width: 52px;
            height: 52px;
            margin-right: 14px;
        }

        .border-dark {
            border: 1px solid #000 !important;
        }

        .table-bordered th,
        .table-bordered td {
            border: 1px solid #000 !important;
            vertical-align: middle;
        }

        @media print {
            @page {
                size: A4 portrait;
                margin: 8mm;
            }

            html,
            body {
                width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                background: #fff !important;
            }

            /* The app shell reserves space for the sidebar even when it is hidden. */
            .layout-wrapper,
            .layout-container,
            .layout-page,
            .content-wrapper {
                display: block !important;
                width: 100% !important;
                max-width: none !important;
                min-width: 0 !important;
                margin: 0 !important;
                padding: 0 !important;
                transform: none !important;
            }

            .container,
            .container-xxl {
                width: 100% !important;
                max-width: none !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            .sidebar,
            .layout-menu,
            .navbar,
            .layout-navbar,
            .footer,
            .back-button-row,
            .d-print-none {
                display: none !important;
            }

            /* Each server-rendered 15-row card is one printable page. */
            .training-card-page {
                box-sizing: border-box !important;
                display: block !important;
                width: 194mm !important;
                max-width: none !important;
                height: auto !important;
                min-height: 0 !important;
                max-height: none !important;
                margin: 0 !important;
                padding: 0 !important;
                border: 0 !important;
                box-shadow: none !important;
                overflow: visible !important;
                break-inside: avoid !important;
                page-break-inside: avoid !important;
                break-after: page !important;
                page-break-after: always !important;
            }

            .training-card-page--last {
                break-after: auto !important;
                page-break-after: auto !important;
            }

            .training-card-page.card,
            .training-card-page .card-body {
                display: block !important;
                width: 100% !important;
                height: auto !important;
                min-height: 0 !important;
                margin: 0 !important;
                padding: 0 !important;
                overflow: visible !important;
                transform: none !important;
            }

            .training-card-page .row {
                margin-left: 0 !important;
                margin-right: 0 !important;
            }

            .training-card-page .row > [class*="col-"] {
                padding-left: 2mm !important;
                padding-right: 2mm !important;
            }

            .training-card-page .training-card-header,
            .training-card-page .row,
            .training-card-page table,
            .training-card-page tbody tr,
            .training-card-page-footer {
                break-inside: avoid !important;
                page-break-inside: avoid !important;
            }

            .training-card-header {
                display: table !important;
                table-layout: fixed !important;
                border-collapse: collapse !important;
                box-sizing: border-box !important;
                width: 100% !important;
                height: auto !important;
                min-height: 22mm !important;
                margin: 0 0 5mm !important;
            }

            .training-card-header,
            .training-card-header * {
                color: #000 !important;
                visibility: visible !important;
                opacity: 1 !important;
            }

            .training-card-header__cell {
                display: table-cell !important;
                box-sizing: border-box !important;
                height: 22mm !important;
                min-height: 22mm !important;
                padding: 2mm 3mm !important;
                text-align: center !important;
                vertical-align: middle !important;
            }

            .training-card-header__cell--left,
            .training-card-header__cell--right {
                width: 25% !important;
            }

            .training-card-header__cell--center {
                width: 50% !important;
            }

            .training-card-header__logo {
                width: 18mm !important;
                height: 18mm !important;
                max-width: 100% !important;
                margin: 0 auto !important;
                object-fit: contain !important;
            }

            .training-card-header h3 {
                display: block !important;
                margin: 0 !important;
                font-size: 16pt !important;
                line-height: 1.2 !important;
            }

            .table-responsive {
                width: 100% !important;
                overflow: visible !important;
            }

            .training-card-page table {
                width: 100% !important;
                table-layout: fixed;
                border-collapse: collapse !important;
                font-size: 9pt !important;
                margin: 0 !important;
            }

            .training-card-page thead {
                display: table-header-group !important;
            }

            .training-card-page tbody tr {
                break-inside: avoid !important;
                page-break-inside: avoid !important;
            }

            .training-card-page th,
            .training-card-page td {
                padding: 4px 5px !important;
                overflow-wrap: normal;
                word-break: normal;
                color: #000 !important;
                border: 1px solid #000 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .training-card-page tbody tr[style*="height"] {
                height: 5.5mm !important;
            }

            .training-card-page th {
                font-size: 8pt !important;
                line-height: 1.15 !important;
            }

            .training-card-page td {
                line-height: 1.15 !important;
            }

            .training-card-page .row.mt-5 {
                margin-top: 4mm !important;
            }

            .training-card-page .mb-4 {
                margin-bottom: 3mm !important;
            }

            .training-card-page .py-2 {
                padding-top: 1mm !important;
                padding-bottom: 1mm !important;
            }

        }
    </style>
@endsection
