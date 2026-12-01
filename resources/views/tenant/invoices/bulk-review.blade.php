@extends('layouts.tenant')

@section('title', 'Bulk Invoice Upload — Review & Validate')

@push('styles')
<style>
    .bulk-stepper {
        display: flex;
        align-items: center;
        gap: 0.6rem;
        flex-wrap: wrap;
        font-size: 0.84rem;
    }
    .bulk-step {
        display: inline-flex;
        align-items: center;
        gap: 0.45rem;
        color: #94A3B8;
        font-weight: 500;
    }
    .bulk-step-num {
        width: 22px;
        height: 22px;
        border-radius: 999px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.74rem;
        font-weight: 700;
        background: #E2E8F0;
        color: #64748B;
    }
    .bulk-step.is-done {
        color: #059669;
    }
    .bulk-step.is-done .bulk-step-num {
        background: #D1FAE5;
        color: #059669;
    }
    .bulk-step.is-active {
        color: #047857;
        font-weight: 700;
    }
    .bulk-step.is-active .bulk-step-num {
        background: #059669;
        color: #FFFFFF;
    }
    .bulk-step.is-active-submit {
        color: #1E50FF;
        font-weight: 700;
    }
    .bulk-step.is-active-submit .bulk-step-num {
        background: #1E50FF;
        color: #FFFFFF;
    }
    .bulk-step-sep {
        color: #CBD5E1;
        font-size: 0.75rem;
    }
    .bulk-toolbar-card {
        background: #FFFFFF;
        border: 1px solid #E2E8F0;
        border-radius: 14px;
        padding: 1rem 1.25rem;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
    }
    .bulk-summary-card {
        border-radius: 14px;
        padding: 1rem 1.25rem;
        border: 1px solid #E2E8F0;
        background: #FFFFFF;
        cursor: pointer;
        transition: all 0.16s ease;
        height: 100%;
    }
    .bulk-summary-card:hover {
        transform: translateY(-1px);
        box-shadow: 0 6px 18px rgba(15, 23, 42, 0.06);
    }
    .bulk-summary-card.is-selected {
        box-shadow: 0 0 0 2px #1E50FF;
    }
    .bulk-summary-card--accepted {
        background: #F0FDF9;
        border-color: #A7F3D0;
    }
    .bulk-summary-card--accepted.is-selected {
        box-shadow: 0 0 0 2px #059669;
    }
    .bulk-summary-card--rejected {
        background: #FEF2F2;
        border-color: #FECACA;
    }
    .bulk-summary-card--rejected.is-selected {
        box-shadow: 0 0 0 2px #DC2626;
    }
    .bulk-metric-label {
        font-size: 0.68rem;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: #64748B;
        font-weight: 600;
        margin-bottom: 0.2rem;
    }
    .bulk-metric-value {
        font-size: 0.94rem;
        font-weight: 700;
        color: #0F172A;
    }
    .btn-validate-fbr {
        background: #ECFDF5;
        color: #047857;
        border: 1px solid #6EE7B7;
        font-weight: 600;
        border-radius: 10px;
    }
    .btn-validate-fbr:hover:not(:disabled) {
        background: #D1FAE5;
        color: #065F46;
        border-color: #34D399;
    }
    .btn-submit-fbr {
        background: #1E50FF;
        color: #FFFFFF;
        border: 1px solid #1E50FF;
        font-weight: 600;
        border-radius: 10px;
    }
    .btn-submit-fbr:hover:not(:disabled) {
        background: #1740D6;
        color: #FFFFFF;
        border-color: #1740D6;
    }
    .btn-submit-fbr:disabled {
        opacity: 0.55;
        cursor: not-allowed;
    }
    .bulk-table-card {
        background: #FFFFFF;
        border: 1px solid #E2E8F0;
        border-radius: 14px;
        overflow: hidden;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
    }
    .bulk-table th {
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748B;
        background: #F8FAFC;
        border-bottom: 1px solid #E2E8F0;
        padding: 0.75rem 0.9rem;
        font-weight: 700;
        white-space: nowrap;
    }
    .bulk-table td {
        padding: 0.85rem 0.9rem;
        vertical-align: middle;
        border-bottom: 1px solid #F1F5F9;
        font-size: 0.84rem;
    }
    .bulk-row-error {
        margin-top: 0.35rem;
        font-size: 0.76rem;
        color: #B91C1C;
        background: #FEF2F2;
        border: 1px solid #FECACA;
        border-radius: 8px;
        padding: 0.35rem 0.6rem;
        line-height: 1.4;
    }
    .bulk-filter-pill {
        border: 1px solid #E2E8F0;
        background: #FFFFFF;
        color: #475569;
        font-size: 0.78rem;
        font-weight: 600;
        padding: 0.3rem 0.75rem;
        border-radius: 999px;
        cursor: pointer;
    }
    .bulk-filter-pill.active {
        background: #1E50FF;
        color: #FFFFFF;
        border-color: #1E50FF;
    }
</style>
@endpush

@section('content')
@php
    $isProd = ($activeEnv ?? 'sandbox') === 'production';
    $envLabel = $isProd ? 'Production' : 'Sandbox';
    $rowsCollection = collect($stagedRows ?? []);
    $totalCount = $rowsCollection->count();
    $estSeconds = max(2, (int) ceil($totalCount * 0.9));

    $initialRows = $rowsCollection->values()->map(function ($row, $idx) {
        $p = $row['payload'] ?? [];
        $invUuid = $row['invoice_uuid'] ?? null;

        return [
            'index' => $idx + 1,
            'row_key' => $row['row_key'],
            'invoice_uuid' => $invUuid,
            'invoice_number' => $row['invoice_number'] ?? null,
            'show_url' => $invUuid ? route('tenant.invoices.show', $invUuid) : null,
            'edit_url' => $invUuid ? route('tenant.invoices.edit', $invUuid) : null,
            'invoice_date' => $p['invoice_date'] ?? '',
            'payment_mode' => $p['payment_mode'] ?? 'Cash',
            'buyer_name' => $p['buyer_name'] ?? 'Bulk Buyer',
            'buyer_ntn' => $p['buyer_ntn_cnic'] ?? '',
            'buyer_province' => $p['buyer_province'] ?? 'Punjab',
            'buyer_type' => $p['buyer_type'] ?? 'unregistered',
            'subtotal' => (float) ($row['subtotal'] ?? 0),
            'sales_tax' => (float) ($row['sales_tax'] ?? 0),
            'grand_total' => (float) ($row['grand_total'] ?? 0),
            'state' => $row['state'] ?? 'pending',
            'fbr_invoice_number' => $row['fbr_invoice_number'] ?? null,
            'message' => $row['message'] ?? 'Pending FBR validation',
            'errors' => $row['errors'] ?? [],
        ];
    })->values();
@endphp

<div class="container-fluid px-0">
    <!-- Top Header -->
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <h1 class="font-display fw-bold text-dark fs-3 mb-0">Bulk Invoice Upload</h1>
                @if ($isProd)
                    <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle px-3 py-1 fw-semibold" style="font-size: 12px;">
                        <span class="me-1">●</span> PRODUCTION
                    </span>
                @else
                    <span class="badge rounded-pill px-3 py-1 fw-semibold" style="font-size: 12px; background-color: #FEF3C7; color: #B45309; border: 1px solid #FDE68A;">
                        <span class="me-1" style="color: #D97706;">●</span> SANDBOX
                    </span>
                @endif
            </div>
            <div class="text-muted small mt-1">
                Review parsed invoices, validate every row live with FBR ({{ $envLabel }}), and submit accepted invoices in one click. Only FBR-validated invoices are saved into your Invoices section.
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="{{ route('tenant.invoices.sample-template') }}" class="btn btn-outline-secondary btn-sm px-3 py-2 d-inline-flex align-items-center gap-2 rounded-3 bg-white">
                <i class="bi bi-download"></i>
                <span class="fw-semibold">Download Template (.xlsx)</span>
            </a>
            <a href="{{ route('tenant.invoices.index') }}" class="btn btn-outline-secondary btn-sm px-3 py-2 rounded-3 bg-white fw-semibold">
                Cancel
            </a>
        </div>
    </div>

    <!-- 3-Step Progress Stepper -->
    <div class="bulk-stepper mb-4">
        <div class="bulk-step is-done" id="stepperStep1">
            <span class="bulk-step-num"><i class="bi bi-check-lg"></i></span>
            <span>Upload File</span>
        </div>
        <span class="bulk-step-sep"><i class="bi bi-chevron-right"></i></span>
        <div class="bulk-step is-active" id="stepperStep2">
            <span class="bulk-step-num" id="stepperStep2Num">2</span>
            <span>Review &amp; Validate</span>
        </div>
        <span class="bulk-step-sep"><i class="bi bi-chevron-right"></i></span>
        <div class="bulk-step" id="stepperStep3">
            <span class="bulk-step-num" id="stepperStep3Num">3</span>
            <span>Submit to FBR</span>
        </div>
    </div>

    <!-- Batch Action Toolbar -->
    <div class="bulk-toolbar-card mb-3">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div class="d-flex align-items-center flex-wrap gap-2">
                <span class="fw-bold text-dark" style="font-size: 0.96rem;">
                    {{ $totalCount }} {{ Str::plural('invoice', $totalCount) }} parsed
                </span>
                <span class="text-muted small">({{ $batch['filename'] ?? 'spreadsheet.xlsx' }})</span>
                <span class="badge rounded-pill bg-light text-secondary border px-3 py-1 fw-semibold" id="batchStatusBadge" style="font-size: 0.76rem;">
                    {{ $totalCount }} pending validation
                </span>
            </div>

            <div class="d-flex align-items-center flex-wrap gap-2">
                <a href="{{ route('tenant.invoices.bulk-upload') }}" class="btn btn-outline-secondary btn-sm px-3 py-2 rounded-3 bg-white fw-semibold d-inline-flex align-items-center gap-1">
                    <i class="bi bi-arrow-counterclockwise"></i>
                    <span>Upload new file</span>
                </a>

                <button type="button" id="validateAllBtn" class="btn btn-validate-fbr btn-sm px-3 py-2 d-inline-flex align-items-center gap-2">
                    <i class="bi bi-check-circle"></i>
                    <span id="validateAllBtnText">Validate all with FBR (~{{ $estSeconds }}s)</span>
                </button>

                <button type="button" id="submitAllValidBtn" class="btn btn-submit-fbr btn-sm px-3 py-2 d-inline-flex align-items-center gap-2" disabled title="Validate invoices with FBR first to unlock bulk submission">
                    <i class="bi bi-send-fill"></i>
                    <span id="submitAllValidBtnText">Submit Valid to FBR (0)</span>
                </button>
            </div>
        </div>

        <!-- Live Progress Strip -->
        <div id="batchProgressWrap" class="mt-3 pt-3 border-top" style="display: none;">
            <div class="d-flex justify-content-between align-items-center small mb-1">
                <span class="fw-semibold text-dark" id="batchProgressLabel">Validating invoices with FBR...</span>
                <span class="text-muted fw-semibold" id="batchProgressCount">0 / {{ $totalCount }}</span>
            </div>
            <div class="progress" style="height: 7px; border-radius: 999px;">
                <div class="progress-bar progress-bar-striped progress-bar-animated" id="batchProgressBar" role="progressbar" style="width: 0%; background-color: #1E50FF;"></div>
            </div>
        </div>
    </div>

    <!-- 3 Summary Cards (All / FBR Valid & Accepted / FBR Rejected) -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="bulk-summary-card is-selected" data-card-filter="all" id="summaryCardAll">
                <div class="fw-bold text-dark mb-3" style="font-size: 0.9rem;">
                    All invoices <span class="text-muted fw-normal">(<span id="cardAllCount">{{ $totalCount }}</span>)</span>
                </div>
                <div class="row g-2">
                    <div class="col-4">
                        <div class="bulk-metric-label">Subtotal</div>
                        <div class="bulk-metric-value" id="cardAllSubtotal">Rs. 0.00</div>
                    </div>
                    <div class="col-4">
                        <div class="bulk-metric-label">Sales Tax</div>
                        <div class="bulk-metric-value" id="cardAllTax">Rs. 0.00</div>
                    </div>
                    <div class="col-4">
                        <div class="bulk-metric-label">Grand Total</div>
                        <div class="bulk-metric-value" id="cardAllGrand">Rs. 0.00</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="bulk-summary-card bulk-summary-card--accepted" data-card-filter="ok" id="summaryCardAccepted">
                <div class="fw-bold mb-3" style="font-size: 0.9rem; color: #047857;">
                    FBR accepted / valid <span class="fw-normal">(<span id="cardOkCount">0</span>)</span>
                </div>
                <div class="row g-2">
                    <div class="col-4">
                        <div class="bulk-metric-label" style="color: #047857;">Subtotal</div>
                        <div class="bulk-metric-value" style="color: #065F46;" id="cardOkSubtotal">Rs. 0.00</div>
                    </div>
                    <div class="col-4">
                        <div class="bulk-metric-label" style="color: #047857;">Sales Tax</div>
                        <div class="bulk-metric-value" style="color: #065F46;" id="cardOkTax">Rs. 0.00</div>
                    </div>
                    <div class="col-4">
                        <div class="bulk-metric-label" style="color: #047857;">Grand Total</div>
                        <div class="bulk-metric-value" style="color: #065F46;" id="cardOkGrand">Rs. 0.00</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="bulk-summary-card bulk-summary-card--rejected" data-card-filter="rejected" id="summaryCardRejected">
                <div class="fw-bold mb-3" style="font-size: 0.9rem; color: #B91C1C;">
                    FBR rejected <span class="fw-normal">(<span id="cardRejCount">0</span>)</span>
                </div>
                <div class="row g-2">
                    <div class="col-4">
                        <div class="bulk-metric-label" style="color: #B91C1C;">Subtotal</div>
                        <div class="bulk-metric-value" style="color: #991B1B;" id="cardRejSubtotal">Rs. 0.00</div>
                    </div>
                    <div class="col-4">
                        <div class="bulk-metric-label" style="color: #B91C1C;">Sales Tax</div>
                        <div class="bulk-metric-value" style="color: #991B1B;" id="cardRejTax">Rs. 0.00</div>
                    </div>
                    <div class="col-4">
                        <div class="bulk-metric-label" style="color: #B91C1C;">Grand Total</div>
                        <div class="bulk-metric-value" style="color: #991B1B;" id="cardRejGrand">Rs. 0.00</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Parsed / Staged Invoices Table -->
    <div class="bulk-table-card">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 px-3 py-3 border-bottom bg-white">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <button type="button" class="bulk-filter-pill active" data-filter="all">All (<span id="pillAllCount">{{ $totalCount }}</span>)</button>
                <button type="button" class="bulk-filter-pill" data-filter="pending">Pending (<span id="pillPendingCount">{{ $totalCount }}</span>)</button>
                <button type="button" class="bulk-filter-pill" data-filter="valid">Valid (<span id="pillValidCount">0</span>)</button>
                <button type="button" class="bulk-filter-pill" data-filter="accepted">Submitted (<span id="pillAcceptedCount">0</span>)</button>
                <button type="button" class="bulk-filter-pill" data-filter="rejected">Rejected (<span id="pillRejectedCount">0</span>)</button>
            </div>
            <div style="min-width: 240px;">
                <input type="text" id="bulkSearchInput" class="form-control form-control-sm rounded-3" placeholder="Search buyer, NTN, invoice #...">
            </div>
        </div>

        <div class="table-responsive">
            <table class="table bulk-table mb-0">
                <thead>
                    <tr>
                        <th style="width: 44px;">#</th>
                        <th>Invoice &amp; Date</th>
                        <th>Buyer</th>
                        <th>Items</th>
                        <th class="text-end">Subtotal</th>
                        <th class="text-end">Sales Tax</th>
                        <th class="text-end">Grand Total</th>
                        <th style="min-width: 230px;">FBR Validation / Status</th>
                        <th class="text-end" style="min-width: 175px;">Actions</th>
                    </tr>
                </thead>
                <tbody id="bulkInvoicesTbody">
                    @forelse ($rowsCollection as $idx => $row)
                        @php
                            $p = $row['payload'] ?? [];
                            $items = $p['items'] ?? [];
                            $firstItem = $items[0] ?? null;
                            $extraItemsCount = max(0, count($items) - 1);
                            $invDateDisplay = !empty($p['invoice_date']) ? \Carbon\Carbon::parse($p['invoice_date'])->format('d M Y') : '';
                            $searchBlob = strtolower(trim(($row['invoice_number'] ?? '') . ' ' . ($p['buyer_name'] ?? '') . ' ' . ($p['buyer_ntn_cnic'] ?? '') . ' ' . ($p['buyer_province'] ?? '') . ' ' . ($firstItem['hs_code'] ?? '') . ' ' . ($firstItem['product_description'] ?? '')));
                        @endphp
                        <tr data-row-key="{{ $row['row_key'] }}" data-search="{{ $searchBlob }}">
                            <td class="text-muted fw-semibold">{{ $idx + 1 }}</td>
                            <td class="js-invoice-cell">
                                <span class="fw-semibold text-secondary">Pending Row #{{ $idx + 1 }}</span>
                                <div class="text-muted" style="font-size: 0.75rem;">
                                    {{ $invDateDisplay }} &middot; {{ $p['payment_mode'] ?? 'Cash' }}
                                </div>
                            </td>
                            <td>
                                <div class="fw-semibold text-dark">{{ $p['buyer_name'] ?? 'Bulk Buyer' }}</div>
                                <div class="text-muted" style="font-size: 0.75rem;">
                                    {{ ($p['buyer_ntn_cnic'] ?? '') !== '' ? $p['buyer_ntn_cnic'] : 'No NTN/CNIC' }} &middot; {{ $p['buyer_province'] ?? 'Punjab' }}
                                    <span class="badge {{ ($p['buyer_type'] ?? 'unregistered') === 'registered' ? 'bg-primary-subtle text-primary' : 'bg-light text-secondary border' }} ms-1" style="font-size: 0.66rem;">
                                        {{ ucfirst($p['buyer_type'] ?? 'unregistered') }}
                                    </span>
                                </div>
                            </td>
                            <td>
                                @if ($firstItem)
                                    <div class="fw-medium text-dark text-truncate" style="max-width: 210px;" title="{{ $firstItem['product_description'] ?? '' }}">
                                        {{ $firstItem['product_description'] ?? 'Bulk Item' }}
                                    </div>
                                    <div class="text-muted" style="font-size: 0.74rem;">
                                        HS: <code>{{ $firstItem['hs_code'] ?? '' }}</code> &middot;
                                        {{ rtrim(rtrim(number_format((float) ($firstItem['quantity'] ?? 1), 3, '.', ''), '0'), '.') }} {{ $firstItem['uom'] ?? 'NOS' }}
                                        @if ($extraItemsCount > 0)
                                            <span class="badge bg-light text-dark border ms-1">+{{ $extraItemsCount }} more</span>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-muted small">No items</span>
                                @endif
                            </td>
                            <td class="text-end fw-medium text-dark">Rs. {{ number_format((float) ($row['subtotal'] ?? 0), 2) }}</td>
                            <td class="text-end text-muted">Rs. {{ number_format((float) ($row['sales_tax'] ?? 0), 2) }}</td>
                            <td class="text-end fw-bold text-dark">Rs. {{ number_format((float) ($row['grand_total'] ?? 0), 2) }}</td>
                            <td class="js-status-cell">
                                <span class="badge rounded-pill bg-light text-secondary border px-2 py-1">Pending Validation</span>
                            </td>
                            <td class="text-end js-actions-cell">
                                <div class="d-inline-flex align-items-center gap-1">
                                    <button type="button" class="btn btn-sm btn-outline-success py-1 px-2 js-row-validate" data-row-key="{{ $row['row_key'] }}" title="Validate with FBR ({{ $envLabel }})">
                                        <i class="bi bi-shield-check"></i> Validate
                                    </button>
                                    <button type="button" class="btn btn-sm btn-primary py-1 px-2 js-row-submit" data-row-key="{{ $row['row_key'] }}" style="background-color: #1E50FF; border-color: #1E50FF; display: none;" title="Submit to FBR ({{ $envLabel }})">
                                        <i class="bi bi-send-fill"></i> Submit
                                    </button>
                                    <a href="#" target="_blank" class="btn btn-sm btn-outline-secondary py-1 px-2 js-row-edit" style="display: none;" title="Edit invoice details">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <a href="#" target="_blank" class="btn btn-sm btn-outline-secondary py-1 px-2 js-row-view" style="display: none;" title="View invoice">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center py-5 text-muted">
                                No invoices found in this bulk batch.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrfToken = '{{ csrf_token() }}';
    const validateUrlTpl = '{{ route("tenant.invoices.bulk-validate-invoice", ["batchId" => $batchId, "uuid" => "__KEY__"]) }}';
    const submitUrlTpl = '{{ route("tenant.invoices.bulk-submit-invoice", ["batchId" => $batchId, "uuid" => "__KEY__"]) }}';
    const envLabel = @json($envLabel);

    const rowsData = @json($initialRows);
    const rowMap = new Map();
    rowsData.forEach(r => rowMap.set(r.row_key, r));

    let currentFilter = 'all';
    let isBusy = false;

    const validateAllBtn = document.getElementById('validateAllBtn');
    const validateAllBtnText = document.getElementById('validateAllBtnText');
    const submitAllValidBtn = document.getElementById('submitAllValidBtn');
    const submitAllValidBtnText = document.getElementById('submitAllValidBtnText');
    const batchStatusBadge = document.getElementById('batchStatusBadge');
    const progressWrap = document.getElementById('batchProgressWrap');
    const progressLabel = document.getElementById('batchProgressLabel');
    const progressCount = document.getElementById('batchProgressCount');
    const progressBar = document.getElementById('batchProgressBar');
    const searchInput = document.getElementById('bulkSearchInput');

    function fmtRs(val) {
        return 'Rs. ' + Number(val || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str ?? '';
        return div.innerHTML;
    }

    function formatDisplayDate(ymd) {
        if (!ymd) return '';
        const d = new Date(ymd + 'T00:00:00');
        if (isNaN(d.getTime())) return ymd;
        return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
    }

    function renderRow(rowKey) {
        const item = rowMap.get(rowKey);
        const tr = document.querySelector(`tr[data-row-key="${rowKey}"]`);
        if (!item || !tr) return;

        const invCell = tr.querySelector('.js-invoice-cell');
        const statusCell = tr.querySelector('.js-status-cell');
        const valBtn = tr.querySelector('.js-row-validate');
        const subBtn = tr.querySelector('.js-row-submit');
        const editLink = tr.querySelector('.js-row-edit');
        const viewLink = tr.querySelector('.js-row-view');

        // Update invoice number cell (only saved & linked once validated!)
        const metaLine = `<div class="text-muted" style="font-size: 0.75rem;">${escapeHtml(formatDisplayDate(item.invoice_date))} &middot; ${escapeHtml(item.payment_mode || 'Cash')}</div>`;
        if (item.invoice_number && item.show_url) {
            invCell.innerHTML = `<a href="${escapeHtml(item.show_url)}" target="_blank" class="fw-bold text-dark text-decoration-none">${escapeHtml(item.invoice_number)}</a>${metaLine}`;
            if (viewLink) { viewLink.href = item.show_url; viewLink.style.display = 'inline-block'; }
            if (editLink && item.edit_url) { editLink.href = item.edit_url; }
        } else {
            invCell.innerHTML = `<span class="fw-semibold text-secondary">Pending Row #${item.index}</span> <span class="badge bg-light text-muted border ms-1" style="font-size: 0.65rem;">Not saved yet</span>${metaLine}`;
            if (viewLink) viewLink.style.display = 'none';
            if (editLink) editLink.style.display = 'none';
        }

        if (item.state === 'validating') {
            statusCell.innerHTML = `<span class="badge rounded-pill bg-primary-subtle text-primary px-2 py-1"><span class="spinner-border spinner-border-sm me-1" style="width:10px;height:10px;"></span> Validating...</span>`;
            if (valBtn) valBtn.disabled = true;
            if (subBtn) subBtn.style.display = 'none';
        } else if (item.state === 'submitting') {
            statusCell.innerHTML = `<span class="badge rounded-pill bg-primary text-white px-2 py-1"><span class="spinner-border spinner-border-sm me-1" style="width:10px;height:10px;"></span> Submitting...</span>`;
            if (valBtn) valBtn.disabled = true;
            if (subBtn) { subBtn.disabled = true; subBtn.style.display = 'inline-block'; }
        } else if (item.state === 'accepted') {
            const fbrBadge = item.fbr_invoice_number
                ? `<div class="text-success fw-semibold mt-1" style="font-size: 0.72rem;"><i class="bi bi-patch-check-fill me-1"></i>FBR #: ${escapeHtml(item.fbr_invoice_number)}</div>`
                : '';
            statusCell.innerHTML = `<span class="badge rounded-pill bg-success text-white px-2 py-1"><i class="bi bi-check-circle-fill me-1"></i>Submitted to FBR</span>${fbrBadge}`;
            if (valBtn) valBtn.style.display = 'none';
            if (subBtn) subBtn.style.display = 'none';
            if (editLink) editLink.style.display = 'none';
        } else if (item.state === 'valid') {
            statusCell.innerHTML = `<span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle px-2 py-1"><i class="bi bi-check-circle-fill me-1"></i>Valid — Ready to Submit</span>`;
            if (valBtn) { valBtn.style.display = 'inline-block'; valBtn.disabled = isBusy; }
            if (subBtn) { subBtn.style.display = 'inline-block'; subBtn.disabled = isBusy; }
            if (editLink && item.edit_url) editLink.style.display = 'inline-block';
        } else if (item.state === 'rejected') {
            const errList = (Array.isArray(item.errors) && item.errors.length > 0)
                ? item.errors.map(e => escapeHtml(e)).join('<br>')
                : escapeHtml(item.message || 'Rejected by FBR');
            statusCell.innerHTML = `<span class="badge rounded-pill bg-danger-subtle text-danger border border-danger-subtle px-2 py-1"><i class="bi bi-x-circle-fill me-1"></i>FBR Rejected</span><div class="bulk-row-error">${errList}</div>`;
            if (valBtn) { valBtn.style.display = 'inline-block'; valBtn.disabled = isBusy; }
            if (subBtn) subBtn.style.display = 'none';
            if (editLink) editLink.style.display = item.edit_url ? 'inline-block' : 'none';
        } else {
            statusCell.innerHTML = `<span class="badge rounded-pill bg-light text-secondary border px-2 py-1">Pending Validation</span>`;
            if (valBtn) { valBtn.style.display = 'inline-block'; valBtn.disabled = isBusy; }
            if (subBtn) subBtn.style.display = 'none';
        }
    }

    function updateSummariesAndStepper() {
        let all = { count: 0, sub: 0, tax: 0, grand: 0 };
        let ok = { count: 0, sub: 0, tax: 0, grand: 0 };
        let rej = { count: 0, sub: 0, tax: 0, grand: 0 };
        let pendingCount = 0, validCount = 0, acceptedCount = 0;

        rowsData.forEach(item => {
            all.count++;
            all.sub += item.subtotal;
            all.tax += item.sales_tax;
            all.grand += item.grand_total;

            if (item.state === 'valid' || item.state === 'accepted' || item.state === 'submitting') {
                ok.count++;
                ok.sub += item.subtotal;
                ok.tax += item.sales_tax;
                ok.grand += item.grand_total;
            }
            if (item.state === 'rejected') {
                rej.count++;
                rej.sub += item.subtotal;
                rej.tax += item.sales_tax;
                rej.grand += item.grand_total;
            }
            if (item.state === 'pending' || item.state === 'validating') pendingCount++;
            if (item.state === 'valid') validCount++;
            if (item.state === 'accepted') acceptedCount++;
        });

        document.getElementById('cardAllCount').textContent = all.count;
        document.getElementById('cardAllSubtotal').textContent = fmtRs(all.sub);
        document.getElementById('cardAllTax').textContent = fmtRs(all.tax);
        document.getElementById('cardAllGrand').textContent = fmtRs(all.grand);

        document.getElementById('cardOkCount').textContent = ok.count;
        document.getElementById('cardOkSubtotal').textContent = fmtRs(ok.sub);
        document.getElementById('cardOkTax').textContent = fmtRs(ok.tax);
        document.getElementById('cardOkGrand').textContent = fmtRs(ok.grand);

        document.getElementById('cardRejCount').textContent = rej.count;
        document.getElementById('cardRejSubtotal').textContent = fmtRs(rej.sub);
        document.getElementById('cardRejTax').textContent = fmtRs(rej.tax);
        document.getElementById('cardRejGrand').textContent = fmtRs(rej.grand);

        document.getElementById('pillAllCount').textContent = all.count;
        document.getElementById('pillPendingCount').textContent = pendingCount;
        document.getElementById('pillValidCount').textContent = validCount;
        document.getElementById('pillAcceptedCount').textContent = acceptedCount;
        document.getElementById('pillRejectedCount').textContent = rej.count;

        if (acceptedCount === all.count && all.count > 0) {
            batchStatusBadge.className = 'badge rounded-pill bg-success-subtle text-success border border-success-subtle px-3 py-1 fw-semibold';
            batchStatusBadge.textContent = `All ${acceptedCount} submitted to FBR (${envLabel})`;
        } else if (pendingCount === all.count) {
            batchStatusBadge.className = 'badge rounded-pill bg-light text-secondary border px-3 py-1 fw-semibold';
            batchStatusBadge.textContent = `${pendingCount} pending validation`;
        } else {
            const parts = [];
            if (acceptedCount > 0) parts.push(`${acceptedCount} submitted`);
            if (validCount > 0) parts.push(`${validCount} valid & ready`);
            if (rej.count > 0) parts.push(`${rej.count} rejected`);
            if (pendingCount > 0) parts.push(`${pendingCount} pending`);
            batchStatusBadge.className = 'badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle px-3 py-1 fw-semibold';
            batchStatusBadge.textContent = parts.join(' · ');
        }

        const toValidateCount = rowsData.filter(r => r.state !== 'accepted').length;
        validateAllBtn.disabled = isBusy || toValidateCount === 0;
        if (!isBusy) {
            const est = Math.max(2, Math.ceil(toValidateCount * 0.9));
            validateAllBtnText.textContent = toValidateCount === 0
                ? 'All Submitted'
                : (pendingCount === 0 ? `Re-validate remaining (${toValidateCount})` : `Validate all with FBR (~${est}s)`);
        }

        submitAllValidBtn.disabled = isBusy || validCount === 0;
        if (!isBusy) {
            submitAllValidBtnText.textContent = `Submit Valid to FBR (${validCount})`;
        }

        const step2 = document.getElementById('stepperStep2');
        const step2Num = document.getElementById('stepperStep2Num');
        const step3 = document.getElementById('stepperStep3');
        const step3Num = document.getElementById('stepperStep3Num');

        if (acceptedCount === all.count && all.count > 0) {
            step2.className = 'bulk-step is-done';
            step2Num.innerHTML = '<i class="bi bi-check-lg"></i>';
            step3.className = 'bulk-step is-done';
            step3Num.innerHTML = '<i class="bi bi-check-lg"></i>';
        } else if (validCount > 0 || acceptedCount > 0) {
            step2.className = 'bulk-step is-done';
            step2Num.innerHTML = '<i class="bi bi-check-lg"></i>';
            step3.className = 'bulk-step is-active-submit';
            step3Num.textContent = '3';
        } else {
            step2.className = 'bulk-step is-active';
            step2Num.textContent = '2';
            step3.className = 'bulk-step';
            step3Num.textContent = '3';
        }

        applyFilters();
    }

    function applyFilters() {
        const q = (searchInput?.value || '').trim().toLowerCase();
        document.querySelectorAll('#bulkInvoicesTbody tr[data-row-key]').forEach(tr => {
            const item = rowMap.get(tr.dataset.rowKey);
            if (!item) return;

            let matchesState = true;
            if (currentFilter === 'ok') {
                matchesState = (item.state === 'valid' || item.state === 'accepted');
            } else if (currentFilter !== 'all') {
                matchesState = (item.state === currentFilter);
            }

            const matchesQuery = q === '' || (tr.dataset.search || '').includes(q);
            tr.style.display = (matchesState && matchesQuery) ? '' : 'none';
        });
    }

    async function validateOne(rowKey) {
        const item = rowMap.get(rowKey);
        if (!item || item.state === 'accepted') return;

        item.state = 'validating';
        renderRow(rowKey);
        updateSummariesAndStepper();

        try {
            const res = await fetch(validateUrlTpl.replace('__KEY__', rowKey), {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                },
            });
            const data = await res.json();
            item.state = data.state || (data.valid ? 'valid' : 'rejected');
            item.message = data.message || '';
            item.errors = data.errors || [];
            if (data.invoice_uuid) item.invoice_uuid = data.invoice_uuid;
            if (data.invoice_number) item.invoice_number = data.invoice_number;
            if (data.show_url) item.show_url = data.show_url;
            if (data.edit_url) item.edit_url = data.edit_url;
            if (data.fbr_invoice_number) item.fbr_invoice_number = data.fbr_invoice_number;
        } catch (e) {
            item.state = 'rejected';
            item.errors = ['Network error while validating invoice with FBR.'];
        }

        renderRow(rowKey);
        updateSummariesAndStepper();
    }

    async function submitOne(rowKey) {
        const item = rowMap.get(rowKey);
        if (!item || item.state === 'accepted') return;

        item.state = 'submitting';
        renderRow(rowKey);
        updateSummariesAndStepper();

        try {
            const res = await fetch(submitUrlTpl.replace('__KEY__', rowKey), {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                },
            });
            const data = await res.json();
            item.state = data.state || (data.success ? 'accepted' : 'rejected');
            item.message = data.message || '';
            item.errors = data.errors || [];
            if (data.fbr_invoice_number) item.fbr_invoice_number = data.fbr_invoice_number;
        } catch (e) {
            item.state = 'rejected';
            item.errors = ['Network error while submitting invoice to FBR.'];
        }

        renderRow(rowKey);
        updateSummariesAndStepper();
    }

    function setBusy(busy) {
        isBusy = busy;
        rowsData.forEach(r => renderRow(r.row_key));
        updateSummariesAndStepper();
    }

    validateAllBtn.addEventListener('click', async function () {
        if (isBusy) return;
        const targets = rowsData.filter(r => r.state !== 'accepted');
        if (targets.length === 0) return;

        setBusy(true);
        progressWrap.style.display = 'block';
        progressBar.style.backgroundColor = '#059669';

        for (let i = 0; i < targets.length; i++) {
            const inv = targets[i];
            const label = inv.invoice_number || `Row #${inv.index}`;
            progressLabel.textContent = `Validating ${label} (${inv.buyer_name}) with FBR ${envLabel}...`;
            progressCount.textContent = `${i + 1} / ${targets.length}`;
            progressBar.style.width = `${Math.round(((i + 1) / targets.length) * 100)}%`;
            await validateOne(inv.row_key);
        }

        progressLabel.textContent = `Validation complete for ${targets.length} invoice(s).`;
        setBusy(false);
    });

    submitAllValidBtn.addEventListener('click', async function () {
        if (isBusy) return;
        const targets = rowsData.filter(r => r.state === 'valid');
        if (targets.length === 0) return;

        setBusy(true);
        progressWrap.style.display = 'block';
        progressBar.style.backgroundColor = '#1E50FF';

        for (let i = 0; i < targets.length; i++) {
            const inv = targets[i];
            const label = inv.invoice_number || `Row #${inv.index}`;
            progressLabel.textContent = `Submitting ${label} (${inv.buyer_name}) to FBR ${envLabel}...`;
            progressCount.textContent = `${i + 1} / ${targets.length}`;
            progressBar.style.width = `${Math.round(((i + 1) / targets.length) * 100)}%`;
            await submitOne(inv.row_key);
        }

        progressLabel.textContent = `Submission complete for ${targets.length} invoice(s).`;
        setBusy(false);
    });

    document.getElementById('bulkInvoicesTbody').addEventListener('click', async function (e) {
        if (isBusy) return;
        const valBtn = e.target.closest('.js-row-validate');
        if (valBtn) {
            setBusy(true);
            await validateOne(valBtn.dataset.rowKey);
            setBusy(false);
            return;
        }
        const subBtn = e.target.closest('.js-row-submit');
        if (subBtn) {
            setBusy(true);
            await submitOne(subBtn.dataset.rowKey);
            setBusy(false);
        }
    });

    document.querySelectorAll('.bulk-summary-card').forEach(card => {
        card.addEventListener('click', function () {
            document.querySelectorAll('.bulk-summary-card').forEach(c => c.classList.remove('is-selected'));
            this.classList.add('is-selected');
            currentFilter = this.dataset.cardFilter;
            document.querySelectorAll('.bulk-filter-pill').forEach(p => {
                p.classList.toggle('active', p.dataset.filter === (currentFilter === 'ok' ? 'valid' : currentFilter));
            });
            applyFilters();
        });
    });

    document.querySelectorAll('.bulk-filter-pill').forEach(pill => {
        pill.addEventListener('click', function () {
            document.querySelectorAll('.bulk-filter-pill').forEach(p => p.classList.remove('active'));
            this.classList.add('active');
            currentFilter = this.dataset.filter;
            document.querySelectorAll('.bulk-summary-card').forEach(c => c.classList.remove('is-selected'));
            if (currentFilter === 'all') document.getElementById('summaryCardAll').classList.add('is-selected');
            if (currentFilter === 'valid' || currentFilter === 'accepted') document.getElementById('summaryCardAccepted').classList.add('is-selected');
            if (currentFilter === 'rejected') document.getElementById('summaryCardRejected').classList.add('is-selected');
            applyFilters();
        });
    });

    if (searchInput) {
        searchInput.addEventListener('input', applyFilters);
    }

    rowsData.forEach(r => renderRow(r.row_key));
    updateSummariesAndStepper();
});
</script>
@endpush
