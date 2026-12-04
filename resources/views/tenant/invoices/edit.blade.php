@extends('layouts.tenant')

@section('title', 'Edit invoice ' . $invoice->invoice_number)

@push('styles')
<link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
<style>
    /* TomSelect Single-Select Alignment & Styling */
    .ts-wrapper.single .ts-control {
        display: flex !important;
        align-items: center !important;
        flex-wrap: nowrap !important;
        height: 31px !important;
        min-height: 31px !important;
        max-height: 31px !important;
        padding: 0.25rem 0.5rem !important;
        padding-right: 1.75rem !important;
        font-size: 0.813rem !important;
        border-radius: 0.375rem !important;
        border-color: #CBD5E1 !important;
        cursor: pointer !important;
        overflow: hidden !important;
        line-height: 1.5 !important;
        background-color: #FFFFFF !important;
    }
    .ts-wrapper.single.focus .ts-control,
    .ts-wrapper.single.dropdown-active .ts-control {
        border-color: #1E50FF !important;
        box-shadow: 0 0 0 2px rgba(30, 80, 255, 0.15) !important;
    }
    .ts-wrapper.single .ts-control > .item {
        white-space: nowrap !important;
        overflow: hidden !important;
        text-overflow: ellipsis !important;
        max-width: 100% !important;
        line-height: 1.5 !important;
        margin: 0 !important;
        padding: 0 !important;
        color: #0F172A !important;
    }
    .ts-wrapper.single .ts-control > input {
        display: none !important;
    }
    .plugin-dropdown_input .dropdown-input {
        border: 1px solid #CBD5E1 !important;
        border-radius: 0.375rem !important;
        margin: 6px 8px !important;
        width: calc(100% - 16px) !important;
        padding: 5px 10px !important;
        font-size: 0.813rem !important;
        background-color: #F8FAFC !important;
    }
    .plugin-dropdown_input .dropdown-input:focus {
        border-color: #1E50FF !important;
        background-color: #FFFFFF !important;
        box-shadow: 0 0 0 2px rgba(30, 80, 255, 0.15) !important;
        outline: none !important;
    }
    .ts-dropdown {
        font-size: 0.813rem !important;
        border-radius: 0.5rem !important;
        box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.12), 0 8px 10px -6px rgba(0, 0, 0, 0.05) !important;
        border-color: #CBD5E1 !important;
        z-index: 1055 !important;
        margin-top: 2px !important;
    }
    .ts-dropdown .option {
        padding: 6px 12px !important;
        font-size: 0.813rem !important;
    }
    .ts-dropdown .option.active,
    .ts-dropdown .option:hover {
        background-color: #EFF6FF !important;
        color: #1E50FF !important;
    }
    .card-section {
        background: #FFFFFF;
        border: 1px solid #E2E8F0;
        border-radius: 0.75rem;
        padding: 1.25rem 1.5rem;
        margin-bottom: 1.25rem;
    }
    .section-title {
        font-size: 0.95rem;
        font-weight: 700;
        color: #1E293B;
        margin-bottom: 0.85rem;
    }
    .info-tile {
        background: #F8FAFC;
        border: 1px solid #E2E8F0;
        border-radius: 0.5rem;
        padding: 0.65rem 0.85rem;
    }
    .info-tile-label {
        font-size: 0.75rem;
        color: #64748B;
        margin-bottom: 0.2rem;
    }
    .info-tile-value {
        font-size: 0.875rem;
        font-weight: 600;
        color: #0F172A;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .item-card {
        background: #FFFFFF;
        border: 1px solid #E2E8F0;
        border-radius: 0.5rem;
        padding: 1rem 1.25rem;
        margin-bottom: 1rem;
        position: relative;
    }
    .item-card:hover {
        border-color: #CBD5E1;
    }
    .item-badge-header {
        font-size: 0.85rem;
        font-weight: 700;
        color: #334155;
        margin-bottom: 0.75rem;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    .form-label-xs {
        font-size: 0.78rem;
        font-weight: 600;
        color: #475569;
        margin-bottom: 0.25rem;
    }
    .form-helper-xs {
        font-size: 0.72rem;
        color: #64748B;
        margin-top: 0.2rem;
    }
    .action-bar-sticky {
        position: sticky;
        bottom: 0;
        background: #FFFFFF;
        border-top: 1px solid #E2E8F0;
        padding: 0.85rem 1.5rem;
        display: flex;
        justify-content: flex-end;
        align-items: center;
        gap: 0.75rem;
        z-index: 1020;
        margin-left: -1.5rem;
        margin-right: -1.5rem;
        margin-bottom: -1.5rem;
        border-bottom-left-radius: 0.75rem;
        border-bottom-right-radius: 0.75rem;
    }
</style>
@endpush

@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h4 fw-bold mb-0 text-dark font-display" style="font-weight: 800; text-transform: uppercase;">EDIT SALE INVOICE: {{ $invoice->invoice_number }}</h1>
            <p class="text-secondary small mb-0">Modify items, pricing or buyer parameters before final FBR submission</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            @if ($business->isProductionActive())
                <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle px-3 py-2 fw-semibold" style="font-size: 13px;">
                    <span class="me-1">●</span> PRODUCTION
                </span>
            @else
                <span class="badge rounded-pill px-3 py-2 fw-semibold" style="font-size: 13px; background-color: #FEF3C7; color: #B45309; border: 1px solid #FDE68A;">
                    <span class="me-1" style="color: #D97706;">●</span> SANDBOX
                </span>
            @endif
            <a href="{{ route('tenant.invoices.show', $invoice->uuid) }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i> Back to preview
            </a>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger py-2 px-3 small mb-4 rounded-3">
            <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i> Please correct the following errors:</div>
            <ul class="mb-0 ps-3">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div id="validationResultAlert" style="display: none;" class="mb-4"></div>

    <form method="POST" action="{{ route('tenant.invoices.update', $invoice->uuid) }}" id="invoiceForm">
        @csrf
        @method('PUT')

        <!-- SECTION 1: INVOICE DETAILS & PROVINCE -->
        <div class="card-section">
            <div class="section-title text-uppercase fw-bold" style="font-weight: 800; letter-spacing: 0.03em;">INVOICE DETAILS</div>
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label-xs fw-bold text-uppercase">INVOICE TYPE <span class="text-danger">*</span></label>
                    <select name="invoice_type" id="invoice_type" class="form-select form-select-sm" required>
                        <option value="standard" {{ old('invoice_type', $invoice->invoice_type) === 'standard' ? 'selected' : '' }}>Sale Invoice</option>
                        <option value="credit_note" {{ old('invoice_type', $invoice->invoice_type) === 'credit_note' ? 'selected' : '' }}>Credit Note</option>
                        <option value="debit_note" {{ old('invoice_type', $invoice->invoice_type) === 'debit_note' ? 'selected' : '' }}>Debit Note</option>
                        <option value="stwh" {{ old('invoice_type', $invoice->invoice_type) === 'stwh' ? 'selected' : '' }}>STWH (Sales Tax Withheld)</option>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label-xs fw-bold text-uppercase">INVOICE NO</label>
                    <input type="text" name="invoice_number" id="invoice_number" class="form-control form-control-sm bg-light" value="{{ $invoice->invoice_number }}" readonly>
                    <div class="form-helper-xs text-muted">Fixed identifier</div>
                </div>

                <div class="col-md-3">
                    <label class="form-label-xs fw-bold text-uppercase">INVOICE DATE <span class="text-danger">*</span></label>
                    <input type="date" name="invoice_date" id="invoice_date" class="form-control form-control-sm" value="{{ old('invoice_date', $invoice->invoice_date->format('Y-m-d')) }}" min="{{ $minDate }}" max="{{ $maxDate }}" required>
                    <div class="form-helper-xs">Current month only ({{ $minDate }} to {{ $maxDate }}, PKT)</div>
                </div>

                <div class="col-md-3">
                    <label class="form-label-xs fw-bold text-uppercase">INVOICE TIME</label>
                    <div class="input-group input-group-sm">
                        <input type="text" name="invoice_time" id="invoice_time" class="form-control form-control-sm" value="{{ old('invoice_time', $invoice->invoice_time ?: $currentTime) }}">
                        <span class="input-group-text bg-white text-muted"><i class="bi bi-clock"></i></span>
                    </div>
                </div>

                <div class="col-md-4">
                    <label class="form-label-xs fw-bold text-uppercase">PROVINCE <span class="text-danger">*</span></label>
                    <select id="province_select" name="province" class="searchable-select" data-placeholder="Select Province..." required>
                        @foreach ($provinces as $prov)
                            <option value="{{ $prov }}" {{ old('province', old('supplier_province', $invoice->supplier_province ?: ($business->province ?? 'Punjab'))) === $prov ? 'selected' : '' }}>{{ $prov }}</option>
                        @endforeach
                    </select>
                    <input type="hidden" name="supplier_province" id="supplier_province" value="{{ old('supplier_province', $invoice->supplier_province ?: ($business->province ?? 'Punjab')) }}">
                    <input type="hidden" name="destination_of_supply" id="destination_of_supply" value="{{ old('destination_of_supply', $invoice->destination_of_supply ?: ($business->province ?? 'Punjab')) }}">
                </div>

                <div class="col-md-4">
                    <label class="form-label-xs fw-bold text-uppercase">PAYMENT MODE</label>
                    <select name="payment_mode" id="payment_mode" class="form-select form-select-sm">
                        @foreach ($paymentModes as $pm)
                            <option value="{{ $pm }}" {{ old('payment_mode', $invoice->payment_mode) === $pm ? 'selected' : '' }}>{{ $pm }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label-xs fw-bold text-uppercase">REFERENCE INVOICE NO.</label>
                    <input type="text" name="reference_invoice_no" id="reference_invoice_no" class="form-control form-control-sm" value="{{ old('reference_invoice_no', $invoice->reference_invoice_no) }}" placeholder="For credit/debit notes">
                </div>
            </div>
        </div>

        <!-- SECTION 2: SELLER DETAILS -->
        <div class="card-section">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <div class="section-title text-uppercase fw-bold mb-0" style="font-weight: 800; letter-spacing: 0.03em;">SELLER DETAILS (FROM BUSINESS PROFILE)</div>
                <a href="{{ route('tenant.settings') }}" class="text-primary small text-decoration-none fw-semibold">Edit profile</a>
            </div>
            <div class="row g-2">
                <div class="col-md-3 col-6">
                    <div class="info-tile">
                        <div class="info-tile-label fw-bold text-uppercase" style="font-size: 0.7rem; color: #475569;">SELLER NTN / CNIC</div>
                        <div class="info-tile-value">{{ $business->ntn_cnic }}</div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="info-tile">
                        <div class="info-tile-label fw-bold text-uppercase" style="font-size: 0.7rem; color: #475569;">BUSINESS NAME</div>
                        <div class="info-tile-value">{{ $business->business_name ?? $business->name }}</div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="info-tile">
                        <div class="info-tile-label fw-bold text-uppercase" style="font-size: 0.7rem; color: #475569;">STRN</div>
                        <div class="info-tile-value">{{ $business->strn ?: 'N/A' }}</div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="info-tile">
                        <div class="info-tile-label fw-bold text-uppercase" style="font-size: 0.7rem; color: #475569;">ADDRESS</div>
                        <div class="info-tile-value">{{ $business->business_address ?? 'Registered Business Office' }}</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- SECTION 3: BUYER INFORMATION -->
        <div class="card-section">
            <div class="section-title text-uppercase fw-bold" style="font-weight: 800; letter-spacing: 0.03em;">BUYER INFORMATION</div>
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label-xs fw-bold text-uppercase">SAVED CUSTOMER</label>
                    <select id="saved_customer_select" name="customer_id" class="searchable-select" data-placeholder="Search customers...">
                        <option value="">New buyer</option>
                        @foreach ($customers as $c)
                            <option value="{{ $c->id }}" {{ $invoice->customer_id == $c->id ? 'selected' : '' }}
                                data-name="{{ $c->name }}"
                                data-ntn="{{ $c->ntn_cnic }}"
                                data-province="{{ $c->province }}"
                                data-address="{{ $c->address }}"
                                data-type="{{ $c->registration_type }}">
                                {{ $c->name }} ({{ $c->ntn_cnic }})
                            </option>
                        @endforeach
                    </select>
                    <div class="form-helper-xs">Select existing customer or enter below</div>
                </div>

                <div class="col-md-3">
                    <label class="form-label-xs fw-bold text-uppercase">BUYER NTN / CNIC</label>
                    <input type="text" name="buyer_ntn_cnic" id="buyer_ntn_cnic" class="form-control form-control-sm" value="{{ old('buyer_ntn_cnic', $invoice->buyer_ntn_cnic) }}" placeholder="7-char NTN (e.g. A1234567) or 13-digit CNIC">
                    <div class="form-helper-xs">7-character NTN (letters + digits allowed) or 13-digit CNIC; optional for unregistered buyers</div>
                </div>

                <div class="col-md-3">
                    <label class="form-label-xs fw-bold text-uppercase">BUYER NAME <span class="text-danger">*</span></label>
                    <input type="text" name="buyer_name" id="buyer_name" class="form-control form-control-sm" value="{{ old('buyer_name', $invoice->buyer_name) }}" required>
                </div>

                <div class="col-md-3">
                    <label class="form-label-xs fw-bold text-uppercase">BUYER PROVINCE <span class="text-danger">*</span></label>
                    <select name="buyer_province" id="buyer_province" class="searchable-select" data-placeholder="Select Province..." required>
                        @foreach ($provinces as $prov)
                            <option value="{{ $prov }}" {{ old('buyer_province', $invoice->buyer_province ?? 'Punjab') === $prov ? 'selected' : '' }}>{{ $prov }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label-xs fw-bold text-uppercase">BUYER TYPE <span class="text-danger">*</span></label>
                    <select name="buyer_type" id="buyer_type" class="form-select form-select-sm" required>
                        <option value="registered" {{ old('buyer_type', $invoice->buyer_type) === 'registered' ? 'selected' : '' }}>Registered</option>
                        <option value="unregistered" {{ old('buyer_type', $invoice->buyer_type) === 'unregistered' ? 'selected' : '' }}>Unregistered</option>
                    </select>
                    <div id="buyerTypeErrorBanner" class="alert alert-danger py-1 px-2 mt-1 small" style="display: none; font-size: 11.5px; line-height: 1.3;"></div>
                </div>

                <div class="col-md-9">
                    <label class="form-label-xs fw-bold text-uppercase">BUYER ADDRESS <span class="text-danger">*</span></label>
                    <input type="text" name="buyer_address" id="buyer_address" class="form-control form-control-sm" value="{{ old('buyer_address', $invoice->buyer_address) }}" required>
                </div>
            </div>
        </div>

        <!-- SECTION 4: ITEMS & CALCULATIONS -->
        <div class="card-section">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <div class="section-title text-uppercase fw-bold mb-0" style="font-weight: 800; letter-spacing: 0.03em;">ITEMS & CALCULATIONS</div>
                    <div class="text-muted small">Configure products, HS codes, tax rates, SRO/Schedule and item serial numbers</div>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <div class="form-check form-check-inline m-0">
                        <input class="form-check-input" type="checkbox" id="autoCalcCheckbox" checked>
                        <label class="form-check-label small fw-semibold text-dark" for="autoCalcCheckbox">Automatic calculation</label>
                    </div>
                    <button type="button" class="btn btn-sm btn-primary px-3 fw-semibold shadow-sm" id="addItemBtn" style="background-color: #2563EB; border-color: #2563EB;">
                        <i class="bi bi-plus-lg me-1"></i> Add item
                    </button>
                </div>
            </div>

            <!-- Items Container -->
            <div id="itemsContainer">
                <!-- Dynamic Items will be rendered here -->
            </div>
        </div>

        <!-- TAX SUMMARY FOOTER -->
        <div class="row justify-content-end mb-4">
            <div class="col-md-6 col-lg-5">
                <div class="card border shadow-sm rounded-3 p-3 bg-white">
                    <div class="fw-bold text-dark pb-2 mb-2 border-bottom d-flex align-items-center justify-content-between">
                        <span class="text-uppercase fw-bold" style="font-weight: 800;"><i class="bi bi-calculator me-1 text-primary"></i> TOTALS & FBR SUMMARY</span>
                        <span class="badge bg-light text-muted border" id="summaryItemCount">1 item</span>
                    </div>
                    <div class="d-flex justify-content-between py-1 small text-secondary">
                        <span>Total Quantity</span>
                        <span class="fw-semibold text-dark" id="summaryTotalQty">0.00</span>
                    </div>
                    <div class="d-flex justify-content-between py-1 small text-secondary">
                        <span>Value excl. ST</span>
                        <span class="fw-semibold text-dark" id="summaryValExcl">Rs 0.00</span>
                    </div>
                    <div class="d-flex justify-content-between py-1 small text-secondary">
                        <span>Sales tax</span>
                        <span class="fw-semibold text-dark" id="summarySalesTax">Rs 0.00</span>
                    </div>
                    <div class="d-flex justify-content-between py-1 small text-secondary">
                        <span>Further tax</span>
                        <span class="fw-semibold text-danger" id="summaryFurtherTax">Rs 0.00</span>
                    </div>
                    <div class="d-flex justify-content-between py-1 small text-secondary">
                        <span>Extra tax + FED</span>
                        <span class="fw-semibold text-dark" id="summaryExtraFed">Rs 0.00</span>
                    </div>
                    <div class="d-flex justify-content-between py-1 small text-secondary border-bottom pb-2">
                        <span>ST withheld</span>
                        <span class="fw-semibold text-dark" id="summarySTWithheld">Rs 0.00</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-2">
                        <span class="fw-bold text-dark fs-6">Gross invoice value (incl. taxes)</span>
                        <span class="fw-bold text-primary fs-4 font-display" id="summaryGrandTotal">Rs 0.00</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-1 small text-secondary">
                        <span>Net receivable (after ST withheld)</span>
                        <span class="fw-semibold text-dark" id="summaryNetReceivable">Rs 0.00</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- STICKY ACTION BAR -->
        <div class="action-bar-sticky shadow-sm">
            <a href="{{ route('tenant.invoices.show', $invoice->uuid) }}" class="btn btn-light border px-4 btn-sm fw-medium">Cancel</a>
            <button type="submit" name="action" value="draft" formnovalidate class="btn btn-outline-secondary px-3 btn-sm fw-medium">
                <i class="bi bi-file-earmark me-1"></i> Save as draft
            </button>
            @php $envLabel = $business->isProductionActive() ? 'Production' : 'Sandbox'; @endphp
            <button type="button" id="validateDraftBtn" class="btn btn-outline-primary px-3 btn-sm fw-medium">
                <i class="bi bi-shield-check me-1"></i> Validate ({{ $envLabel }})
            </button>
            <a href="{{ route('tenant.invoices.print', $invoice->uuid) }}" target="_blank" class="btn btn-outline-secondary px-3 btn-sm fw-medium">
                <i class="bi bi-file-earmark-pdf me-1"></i> Download PDF
            </a>
            <button type="submit" name="submit_to_fbr" value="1" class="btn btn-primary px-4 btn-sm fw-semibold shadow-sm" style="background-color: #1E50FF; border-color: #1E50FF;">
                <i class="bi bi-send-fill me-1"></i> Submit to FBR ({{ $envLabel }})
            </button>
        </div>
    </form>
</div>

<!-- Raw Lookup Data & Pre-existing items -->
<script>
    window.INVOICE_CONFIG = {
        products: @json($products),
        hsCodes: @json($hsCodes),
        saleTypes: @json($saleTypes),
        uomList: @json($uomList),
        sroList: @json($sroList),
        itemSerials: @json($itemSerials),
        taxRates: @json($taxRates),
        provinces: @json($provinces),
        destinations: @json($destinations),
        invoiceTypes: @json($invoiceTypes),
        buyerTypes: @json($buyerTypes),
        validateUrl: @json(route('tenant.invoices.validate-draft')),
        verifyBuyerUrl: @json(route('tenant.invoices.verify-buyer')),
        csrfToken: '{{ csrf_token() }}',
        existingItems: @json($invoice->items)
    };
</script>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const config = window.INVOICE_CONFIG;
    let itemCount = 0;
    const tomSelectInstances = {};

    // 1. Initialize TomSelect on Single Province Box
    const provSelectEl = document.getElementById('province_select');
    if (provSelectEl) {
        new TomSelect(provSelectEl, {
            plugins: ['dropdown_input'],
            create: false,
            placeholder: 'Select Province...',
            closeAfterSelect: true,
            onChange: function (val) {
                const sEl = document.getElementById('supplier_province');
                const dEl = document.getElementById('destination_of_supply');
                if (sEl) sEl.value = val;
                if (dEl) dEl.value = val;
            }
        });
    }

    const buyerProvEl = document.getElementById('buyer_province');
    if (buyerProvEl) {
        new TomSelect(buyerProvEl, {
            plugins: ['dropdown_input'],
            create: false,
            placeholder: 'Select Buyer Province...',
            closeAfterSelect: true,
            onChange: function (val) {
                if (val && provSelectEl && provSelectEl.tomselect && !provSelectEl.tomselect.getValue()) {
                    provSelectEl.tomselect.setValue(val);
                }
            }
        });
    }

    // 2. Initialize TomSelect on Saved Customer
    const customerSelectEl = document.getElementById('saved_customer_select');
    if (customerSelectEl) {
        new TomSelect(customerSelectEl, {
            plugins: ['dropdown_input'],
            create: false,
            placeholder: 'Search customers...',
            allowEmptyOption: true,
            closeAfterSelect: true,
            onChange: function (val) {
                if (!val) return;
                const opt = customerSelectEl.querySelector(`option[value="${val}"]`);
                if (opt) {
                    document.getElementById('buyer_name').value = opt.getAttribute('data-name') || '';
                    document.getElementById('buyer_ntn_cnic').value = opt.getAttribute('data-ntn') || '';
                    document.getElementById('buyer_address').value = opt.getAttribute('data-address') || '';
                    const prov = opt.getAttribute('data-province');
                    if (prov) {
                        if (buyerProvEl && buyerProvEl.tomselect) {
                            buyerProvEl.tomselect.setValue(prov);
                        }
                        if (destSupplyEl && destSupplyEl.tomselect) {
                            destSupplyEl.tomselect.setValue(prov);
                        }
                    }
                    const regType = opt.getAttribute('data-type');
                    document.getElementById('buyer_type').value = (regType === 'registered' ? 'registered' : 'unregistered');
                }
                recalculateAll();
            }
        });
    }

    // Buyer Registration Type Validation Check
    function validateBuyerRegistrationType() {
        const ntnVal = (document.getElementById('buyer_ntn_cnic')?.value || '').replace(/[^A-Za-z0-9]/g, '').toUpperCase();
        const isNtn = /^(?=.*\d)[A-Z0-9]{7}$/.test(ntnVal);
        const isCnic = /^\d{13}$/.test(ntnVal);
        const buyerName = document.getElementById('buyer_name')?.value.trim() || 'Buyer';
        const buyerType = document.getElementById('buyer_type')?.value;
        const banner = document.getElementById('buyerTypeErrorBanner');
        if (!banner) return;

        if (isNtn && buyerType === 'unregistered') {
            banner.style.display = 'block';
            banner.innerHTML = `<i class="bi bi-exclamation-triangle-fill me-1"></i> <strong>${buyerName} with Registered Error</strong>: Buyer has a 7-character NTN and is registered in FBR. Please select 'Registered'.`;
        } else if (isCnic && buyerType === 'registered') {
            banner.style.display = 'block';
            banner.innerHTML = `<i class="bi bi-exclamation-triangle-fill me-1"></i> <strong>${buyerName} with Unregistered Error</strong>: Buyer is unregistered in FBR ATL. Please select 'Unregistered'.`;
        } else {
            banner.style.display = 'none';
            banner.innerHTML = '';
        }
    }

    const ntnInputEl = document.getElementById('buyer_ntn_cnic');
    if (ntnInputEl) {
        ntnInputEl.addEventListener('input', validateBuyerRegistrationType);
    }
    const buyerNameInputEl = document.getElementById('buyer_name');
    if (buyerNameInputEl) {
        buyerNameInputEl.addEventListener('input', validateBuyerRegistrationType);
    }

    // Buyer Type Dropdown Change Listener
    const buyerTypeEl = document.getElementById('buyer_type');
    if (buyerTypeEl) {
        buyerTypeEl.addEventListener('change', function () {
            validateBuyerRegistrationType();
            const isUnregistered = (this.value === 'unregistered');
            document.querySelectorAll('.item-card').forEach(card => {
                const applyCb = card.querySelector('.item-apply-further');
                if (applyCb) applyCb.checked = isUnregistered;
                recalculateCard(card, 'buyer-change');
            });
        });
    }

    // 3. Buyer ATL Verification Button
    const verifyBuyerBtn = document.getElementById('verifyBuyerBtn');
    const verifyBadge = document.getElementById('buyerVerificationBadge');
    if (verifyBuyerBtn) {
        verifyBuyerBtn.addEventListener('click', function () {
            const ntn = document.getElementById('buyer_ntn_cnic').value.trim();
            if (!ntn) {
                alert('Please enter Buyer NTN/CNIC first.');
                return;
            }
            verifyBadge.style.display = 'inline-block';
            verifyBadge.className = 'text-muted small';
            verifyBadge.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Checking ATL...';

            fetch(`${config.verifyBuyerUrl}?ntn=${encodeURIComponent(ntn)}`, {
                headers: { 'Accept': 'application/json' }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    verifyBadge.className = 'text-success fw-semibold small';
                    verifyBadge.innerHTML = `<i class="bi bi-check-circle-fill"></i> ${data.status}`;
                    if (data.registration_type) {
                        document.getElementById('buyer_type').value = data.registration_type;
                        recalculateAll();
                    }
                } else {
                    verifyBadge.className = 'text-danger small';
                    verifyBadge.innerHTML = `<i class="bi bi-x-circle-fill"></i> ${data.message}`;
                }
            })
            .catch(() => {
                verifyBadge.className = 'text-danger small';
                verifyBadge.innerHTML = 'FBR check failed';
            });
        });
    }

    // 4. Dynamic Item Row Generator
    function addItem(initialData = {}) {
        itemCount++;
        const index = itemCount;
        const container = document.getElementById('itemsContainer');

        const card = document.createElement('div');
        card.className = 'item-card';
        card.id = `item_row_${index}`;
        card.setAttribute('data-index', index);

        let initialTaxRate = initialData.tax_rate !== undefined ? (parseFloat(initialData.tax_rate).toFixed(2) + '%') : '18.00%';
        if (config.taxRates.indexOf(initialTaxRate) === -1) {
            initialTaxRate = '18.00%';
        }
        const initialUom = initialData.uom || 'MT';
        const initialSaleType = initialData.sale_type || 'Goods at Standard Rate (Default)';
        const initialSro = initialData.sro_schedule_no || '';
        const initialSerial = initialData.sro_item_serial || '';

        card.innerHTML = `
            <div class="item-badge-header">
                <span>Item <span class="item-number-text">${index}</span></span>
                <button type="button" class="btn btn-link text-danger p-0 delete-item-btn" title="Delete this item" style="${index === 1 ? 'display:none;' : ''}">
                    <i class="bi bi-trash3-fill fs-5"></i>
                </button>
            </div>

            <!-- Row 1: Saved Product, Sale Type, HS Code, Tax Rate -->
            <div class="row g-2 mb-2">
                <div class="col-md-3">
                    <label class="form-label-xs">Saved product (optional)</label>
                    <select name="items[${index}][product_id]" class="product-select" data-placeholder="Choose saved product...">
                        <option value="">Choose a saved product (optional)</option>
                        ${config.products.map(p => `
                            <option value="${p.id}" ${initialData.product_id == p.id ? 'selected' : ''}
                                data-sku="${p.sku}"
                                data-desc="${p.description || p.name}"
                                data-price="${p.unit_price || 0}"
                                data-hscode="${p.hs_code || ''}"
                                data-uom="${p.uom || 'MT'}"
                                data-saletype="${p.sale_type || 'Goods at Standard Rate (Default)'}"
                                data-taxrate="${p.default_tax_rate ? p.default_tax_rate + '%' : '18.00%'}"
                                data-sro="${p.sro_schedule_no || ''}"
                                data-sroserial="${p.sro_item_serial || ''}"
                                data-retail="${p.retail_price || ''}">
                                ${p.sku} — ${p.name || p.description}
                            </option>
                        `).join('')}
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label-xs fw-bold text-uppercase">SALE TYPE <span class="text-danger">*</span></label>
                    <select name="items[${index}][sale_type]" class="saletype-select" data-placeholder="Choose Sale Type..." required>
                        ${config.saleTypes.map(st => `<option value="${st}" ${st === initialSaleType ? 'selected' : ''}>${st}</option>`).join('')}
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label-xs fw-bold text-uppercase">HS CODE <span class="text-danger">*</span></label>
                    <select name="items[${index}][hs_code]" class="hscode-select" data-placeholder="Search HS Code..." required>
                        <option value="">Search HS / PCT Code...</option>
                        ${config.hsCodes.map(h => `<option value="${h.pct_code}" ${initialData.hs_code === h.pct_code ? 'selected' : ''}>${h.pct_code} — ${h.description.substring(0, 40)}</option>`).join('')}
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label-xs fw-bold text-uppercase">TAX RATE (%) <span class="text-danger">*</span></label>
                    <select name="items[${index}][tax_rate]" class="taxrate-select item-tax-rate" data-placeholder="Select Tax Rate..." required>
                        ${config.taxRates.map(tr => `<option value="${tr}" ${tr === initialTaxRate ? 'selected' : ''}>${tr}</option>`).join('')}
                    </select>
                </div>
            </div>

            <!-- Row 2: Product Description, UOM, Quantity, Unit Price -->
            <div class="row g-2 mb-2">
                <div class="col-md-3">
                    <label class="form-label-xs fw-bold text-uppercase">PRODUCT DESCRIPTION <span class="text-danger">*</span></label>
                    <input type="text" name="items[${index}][product_description]" class="form-control form-control-sm item-desc" value="${initialData.product_description || ''}" placeholder="Product details" required>
                </div>

                <div class="col-md-3">
                    <label class="form-label-xs fw-bold text-uppercase">UOM <span class="text-danger">*</span></label>
                    <select name="items[${index}][uom]" class="uom-select" data-placeholder="Select UoM..." required>
                        ${Object.entries(config.uomList).map(([code, name]) => `<option value="${code}" ${code === initialUom ? 'selected' : ''}>${name}</option>`).join('')}
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label-xs fw-bold text-uppercase">QUANTITY <span class="text-danger">*</span></label>
                    <input type="number" step="any" min="0.001" name="items[${index}][quantity]" class="form-control form-control-sm item-qty" value="${initialData.quantity || '1'}" required>
                </div>

                <div class="col-md-3">
                    <label class="form-label-xs fw-bold text-uppercase">UNIT PRICE (EXCL. TAX) <span class="text-danger">*</span></label>
                    <input type="number" step="0.01" min="0" name="items[${index}][unit_price]" class="form-control form-control-sm item-unit-price" value="${initialData.unit_price || '0.00'}" required>
                </div>
            </div>

            <!-- Row 3: Discount, Value excl tax, Sales Tax, Fixed/Retail Price, Extra Tax -->
            <div class="row g-2 mb-2">
                <div class="col-md-2">
                    <label class="form-label-xs fw-bold text-uppercase">DISCOUNT</label>
                    <input type="number" step="0.01" min="0" name="items[${index}][discount_amount]" class="form-control form-control-sm item-discount" value="${initialData.discount_amount || '0.00'}">
                    <div class="form-helper-xs">Deducted once</div>
                </div>

                <div class="col-md-3">
                    <label class="form-label-xs fw-bold text-uppercase">VALUE OF SALES (EXCL. TAX)</label>
                    <input type="text" class="form-control form-control-sm bg-light item-val-excl fw-semibold text-dark" value="${initialData.value_excl_tax || '0.00'}" readonly>
                    <div class="form-helper-xs text-muted">Auto: Qty &times; Price</div>
                </div>

                <div class="col-md-2">
                    <label class="form-label-xs fw-bold text-uppercase">SALES TAX</label>
                    <input type="number" step="0.01" min="0" name="items[${index}][sales_tax_amount]" class="form-control form-control-sm item-sales-tax" value="${initialData.sales_tax_amount || '0.00'}">
                    <div class="form-helper-xs text-muted">Auto: Base &times; Tax Rate %</div>
                </div>

                <div class="col-md-3">
                    <label class="form-label-xs fw-bold text-uppercase">FIXED / NOTIFIED VALUE OR RETAIL PRICE</label>
                    <input type="number" step="0.01" min="0" name="items[${index}][fixed_notified_value]" class="form-control form-control-sm item-fixed-val" value="${initialData.fixed_notified_value || initialData.retail_price || ''}" placeholder="0.00">
                    <input type="hidden" name="items[${index}][retail_price]" class="item-retail-price" value="${initialData.retail_price || initialData.fixed_notified_value || ''}">
                    <div class="form-helper-xs text-muted">Per unit tariff / 3rd Sch. MRP</div>
                </div>

                <div class="col-md-2">
                    <label class="form-label-xs fw-bold text-uppercase">EXTRA TAX</label>
                    <input type="number" step="0.01" min="0" name="items[${index}][extra_tax_amount]" class="form-control form-control-sm item-extra-tax" value="${initialData.extra_tax_amount || '0.00'}">
                </div>
            </div>

            <!-- Row 4: Further tax, SRO / Schedule No, Item S. No, FED, ST Withheld, Total -->
            @php
                // will be handled by javascript dynamic template
            @endphp
            <div class="row g-2">
                <div class="col-md-2">
                    <div class="d-flex justify-content-between align-items-center">
                        <label class="form-label-xs fw-bold text-uppercase mb-0">FURTHER TAX (4%)</label>
                        <div class="form-check form-switch m-0" title="Apply 4% further tax">
                            <input class="form-check-input item-apply-further" type="checkbox" id="apply_further_${index}" ${(parseFloat(initialData.further_tax_amount) > 0 || (!initialData.cancel_further_tax && document.getElementById('buyer_type')?.value === 'unregistered')) ? 'checked' : ''}>
                            <label class="form-check-label" for="apply_further_${index}" style="font-size: 10px; color: #2563EB; font-weight: 600;">Apply 4%</label>
                        </div>
                    </div>
                    <input type="hidden" name="items[${index}][cancel_further_tax]" class="item-cancel-further" value="${(parseFloat(initialData.further_tax_amount) > 0 || (!initialData.cancel_further_tax && document.getElementById('buyer_type')?.value === 'unregistered')) ? '0' : '1'}">
                    <input type="number" step="0.01" min="0" name="items[${index}][further_tax_amount]" class="form-control form-control-sm item-further-tax mt-1" value="${initialData.further_tax_amount || '0.00'}">
                    <div class="form-helper-xs text-muted" id="further_note_${index}">Auto 4% for unregistered</div>
                </div>

                <div class="col-md-2">
                    <label class="form-label-xs fw-bold text-uppercase">SRO NO / SCHEDULE NO</label>
                    <select name="items[${index}][sro_schedule_no]" class="sro-select" data-placeholder="Select SRO...">
                        <option value="">None / Not Applicable</option>
                        ${config.sroList.map(s => `<option value="${s}" ${s === initialSro ? 'selected' : ''}>${s}</option>`).join('')}
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label-xs fw-bold text-uppercase">ITEM S. NO</label>
                    <select name="items[${index}][sro_item_serial]" class="serial-select item-sro-serial" data-placeholder="Select S. No...">
                        <option value="">None / S. No...</option>
                        ${config.itemSerials.map(s => `<option value="${s}" ${s === initialSerial ? 'selected' : ''}>${s}</option>`).join('')}
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label-xs fw-bold text-uppercase">FED PAYABLE</label>
                    <input type="number" step="0.01" min="0" name="items[${index}][fed_payable_amount]" class="form-control form-control-sm item-fed" value="${initialData.fed_payable_amount || '0.00'}">
                </div>

                <div class="col-md-2">
                    <label class="form-label-xs fw-bold text-uppercase">ST WITHHELD AT SOURCE</label>
                    <input type="number" step="0.01" min="0" name="items[${index}][st_withheld_amount]" class="form-control form-control-sm item-st-withheld" value="${initialData.st_withheld_amount || '0.00'}">
                </div>

                <div class="col-md-2">
                    <label class="form-label-xs fw-bold text-uppercase">TOTAL (INCL. TAXES)</label>
                    <input type="text" class="form-control form-control-sm bg-light item-total-incl fw-bold text-dark" value="${initialData.total_value_incl_tax || '0.00'}" readonly>
                    <div class="form-helper-xs text-muted">Calculated</div>
                </div>
            </div>
        `;

        container.appendChild(card);

        // Initialize TomSelect on searchable dropdowns in this item card
        const prodSelect = card.querySelector('.product-select');
        const saleSelect = card.querySelector('.saletype-select');
        const hsSelect = card.querySelector('.hscode-select');
        const taxSelect = card.querySelector('.taxrate-select');
        const uomSelect = card.querySelector('.uom-select');
        const sroSelect = card.querySelector('.sro-select');
        const serialSelect = card.querySelector('.serial-select');

        const prodTs = new TomSelect(prodSelect, {
            plugins: ['dropdown_input'],
            create: false,
            placeholder: 'Choose saved product...',
            allowEmptyOption: true,
            closeAfterSelect: true,
            onChange: function (pId) {
                if (!pId) return;
                const opt = prodSelect.querySelector(`option[value="${pId}"]`);
                if (opt) {
                    card.querySelector('.item-desc').value = opt.getAttribute('data-desc') || '';
                    card.querySelector('.item-unit-price').value = opt.getAttribute('data-price') || '0.00';
                    const hs = opt.getAttribute('data-hscode');
                    if (hs && hsTs) hsTs.setValue(hs);
                    const uom = opt.getAttribute('data-uom');
                    if (uom && uomTs) uomTs.setValue(uom);
                    const st = opt.getAttribute('data-saletype');
                    if (st && saleTs) saleTs.setValue(st);
                    const sro = opt.getAttribute('data-sro');
                    if (sro && sroTs) sroTs.setValue(sro);
                    const sroSerial = opt.getAttribute('data-sroserial');
                    if (sroSerial && serialTs) serialTs.setValue(sroSerial);
                    const tr = opt.getAttribute('data-taxrate');
                    if (tr && taxTs) taxTs.setValue(tr);
                    const retail = opt.getAttribute('data-retail');
                    if (retail) card.querySelector('.item-retail-price').value = retail;
                }
                recalculateCard(card);
            }
        });

        const saleTs = new TomSelect(saleSelect, {
            plugins: ['dropdown_input'],
            create: false,
            placeholder: 'Choose Sale Type...',
            closeAfterSelect: true,
            onChange: function (val) {
                const lower = (val || '').toLowerCase();
                if (lower.includes('exempt')) {
                    if (taxTs) taxTs.setValue('Exempt');
                    const applyCb = card.querySelector('.item-apply-further');
                    if (applyCb) applyCb.checked = false;
                } else if (lower.includes('zero-rate') || lower.includes('zero rate')) {
                    if (taxTs) taxTs.setValue('0.00%');
                    const applyCb = card.querySelector('.item-apply-further');
                    if (applyCb) applyCb.checked = false;
                } else if (lower.includes('dtre')) {
                    if (taxTs) taxTs.setValue('DTRE');
                }
                recalculateCard(card);
            }
        });

        const hsTs = new TomSelect(hsSelect, {
            plugins: ['dropdown_input'],
            create: false,
            placeholder: 'Search HS Code...',
            maxOptions: 100,
            closeAfterSelect: true
        });

        const taxTs = new TomSelect(taxSelect, {
            plugins: ['dropdown_input'],
            create: false,
            placeholder: 'Select Tax Rate...',
            maxOptions: 200,
            closeAfterSelect: true,
            onChange: () => recalculateCard(card)
        });

        const uomTs = new TomSelect(uomSelect, {
            plugins: ['dropdown_input'],
            create: false,
            placeholder: 'Select UoM...',
            closeAfterSelect: true
        });

        const sroTs = new TomSelect(sroSelect, {
            plugins: ['dropdown_input'],
            create: false,
            placeholder: 'Select SRO...',
            allowEmptyOption: true,
            maxOptions: 200,
            closeAfterSelect: true
        });

        const serialTs = new TomSelect(serialSelect, {
            plugins: ['dropdown_input'],
            create: false,
            placeholder: 'Select S. No...',
            allowEmptyOption: true,
            maxOptions: 500,
            closeAfterSelect: true
        });

        tomSelectInstances[`item_${index}`] = { prodTs, saleTs, hsTs, taxTs, uomTs, sroTs, serialTs };

        // Attach event listeners for calculations
        const furtherTaxInput = card.querySelector('.item-further-tax');
        if (furtherTaxInput) {
            furtherTaxInput.addEventListener('input', () => recalculateCard(card, 'further-tax'));
            furtherTaxInput.addEventListener('change', () => recalculateCard(card, 'further-tax'));
        }

        const applyFurtherCb = card.querySelector('.item-apply-further');
        if (applyFurtherCb) {
            applyFurtherCb.addEventListener('change', () => recalculateCard(card, 'toggle-further'));
        }

        const fixedValInput = card.querySelector('.item-fixed-val');
        if (fixedValInput) {
            fixedValInput.addEventListener('input', () => recalculateCard(card, 'fixed-val'));
            fixedValInput.addEventListener('change', () => recalculateCard(card, 'fixed-val'));
        }

        const otherInputs = card.querySelectorAll('input:not(.item-further-tax):not(.item-fixed-val), select');
        otherInputs.forEach(input => {
            input.addEventListener('input', () => recalculateCard(card));
            input.addEventListener('change', () => recalculateCard(card));
        });

        // Delete button listener
        const delBtn = card.querySelector('.delete-item-btn');
        delBtn.addEventListener('click', function () {
            card.remove();
            updateItemNumbers();
            recalculateAll();
        });

        updateItemNumbers();
        recalculateCard(card);
    }

    function updateItemNumbers() {
        const cards = document.querySelectorAll('.item-card');
        cards.forEach((c, idx) => {
            const num = idx + 1;
            const badge = c.querySelector('.item-number-text');
            if (badge) badge.innerText = num;
            const del = c.querySelector('.delete-item-btn');
            if (del) {
                del.style.display = cards.length > 1 ? 'inline-block' : 'none';
            }
        });
    }

    // 5. Real-Time Calculation Engine
    function recalculateCard(card, source = null) {
        const autoCalc = document.getElementById('autoCalcCheckbox').checked;
        const buyerTypeVal = document.getElementById('buyer_type')?.value || 'unregistered';
        const isRegistered = (buyerTypeVal === 'registered');

        const qty = parseFloat(card.querySelector('.item-qty')?.value) || 0;
        const unitPrice = parseFloat(card.querySelector('.item-unit-price')?.value) || 0;
        const discount = parseFloat(card.querySelector('.item-discount')?.value) || 0;

        const valExcl = Math.max(0, (qty * unitPrice));
        const valExclEl = card.querySelector('.item-val-excl');
        if (valExclEl) valExclEl.value = valExcl.toFixed(2);

        // Fixed / Notified value or Retail price
        const fixedValInput = card.querySelector('.item-fixed-val');
        const fixedVal = parseFloat(fixedValInput?.value) || 0;
        const mirrorRetail = card.querySelector('.item-retail-price');
        if (mirrorRetail) mirrorRetail.value = fixedVal > 0 ? fixedVal.toFixed(2) : '';

        // Taxable Base: if Fixed/Retail price entered, sales tax and further tax are calculated on (fixedVal * qty), else on valExcl
        const taxableBase = fixedVal > 0 ? (fixedVal * qty) : valExcl;

        let salesTax = parseFloat(card.querySelector('.item-sales-tax')?.value) || 0;
        let furtherTax = parseFloat(card.querySelector('.item-further-tax')?.value) || 0;
        const extraTax = parseFloat(card.querySelector('.item-extra-tax')?.value) || 0;
        const fed = parseFloat(card.querySelector('.item-fed')?.value) || 0;
        const stWithheld = parseFloat(card.querySelector('.item-st-withheld')?.value) || 0;

        const applyFurtherCb = card.querySelector('.item-apply-further');
        const cancelFurtherInput = card.querySelector('.item-cancel-further');
        const furtherNote = card.querySelector('[id^="further_note_"]');

        if (autoCalc) {
            const taxRateStr = card.querySelector('.item-tax-rate')?.value || '18.00%';
            let taxRateNum = 0;
            const pctMatch = taxRateStr.match(/^([0-9]+(?:\.[0-9]+)?)\s*%/);
            if (pctMatch) {
                taxRateNum = parseFloat(pctMatch[1]);
            } else if (!isNaN(parseFloat(taxRateStr))) {
                taxRateNum = parseFloat(taxRateStr);
            }

            salesTax = (taxableBase * taxRateNum) / 100;
            const salesTaxEl = card.querySelector('.item-sales-tax');
            if (salesTaxEl) salesTaxEl.value = salesTax.toFixed(2);

            if (source === 'further-tax') {
                // User directly typed into further tax amount field
                furtherTax = parseFloat(card.querySelector('.item-further-tax')?.value) || 0;
                if (cancelFurtherInput) cancelFurtherInput.value = (furtherTax <= 0 ? '1' : '0');
                if (applyFurtherCb) applyFurtherCb.checked = (furtherTax > 0);
                if (furtherNote) furtherNote.innerText = furtherTax > 0 ? 'Manual amount' : '0.00';
            } else {
                const shouldApply = applyFurtherCb ? applyFurtherCb.checked : (!isRegistered);
                if (shouldApply) {
                    furtherTax = (taxableBase * 4.00) / 100;
                    const furtherTaxEl = card.querySelector('.item-further-tax');
                    if (furtherTaxEl) furtherTaxEl.value = furtherTax.toFixed(2);
                    if (cancelFurtherInput) cancelFurtherInput.value = '0';
                    if (furtherNote) furtherNote.innerText = '4% applied (' + (isRegistered ? 'manual' : 'unregistered') + ')';
                } else {
                    furtherTax = 0.00;
                    const furtherTaxEl = card.querySelector('.item-further-tax');
                    if (furtherTaxEl) furtherTaxEl.value = '0.00';
                    if (cancelFurtherInput) cancelFurtherInput.value = '1';
                    if (furtherNote) furtherNote.innerText = '0% (not applied)';
                }
            }
        } else {
            // AutoCalc unchecked: still read whatever user typed
            furtherTax = parseFloat(card.querySelector('.item-further-tax')?.value) || 0;
        }

        const totalIncl = Math.max(0, (valExcl + salesTax + furtherTax + extraTax + fed - discount));
        const totalInclEl = card.querySelector('.item-total-incl');
        if (totalInclEl) totalInclEl.value = totalIncl.toFixed(2);

        recalculateTotalsPreview();
    }

    function recalculateAll() {
        document.querySelectorAll('.item-card').forEach(card => recalculateCard(card));
    }

    function recalculateTotalsPreview() {
        let totalValExcl = 0;
        let totalSalesTax = 0;
        let totalFurtherTax = 0;
        let totalExtraFed = 0;
        let totalSTWithheld = 0;
        let grandGross = 0;
        let totalQty = 0;
        const cards = document.querySelectorAll('.item-card');

        cards.forEach(card => {
            const qty = parseFloat(card.querySelector('.item-qty').value) || 0;
            const valExcl = parseFloat(card.querySelector('.item-val-excl').value) || 0;
            const salesTax = parseFloat(card.querySelector('.item-sales-tax').value) || 0;
            const furtherTax = parseFloat(card.querySelector('.item-further-tax').value) || 0;
            const extraTax = parseFloat(card.querySelector('.item-extra-tax').value) || 0;
            const fed = parseFloat(card.querySelector('.item-fed').value) || 0;
            const stWithheld = parseFloat(card.querySelector('.item-st-withheld').value) || 0;
            const totalIncl = parseFloat(card.querySelector('.item-total-incl').value) || 0;

            totalQty += qty;
            totalValExcl += valExcl;
            totalSalesTax += salesTax;
            totalFurtherTax += furtherTax;
            totalExtraFed += (extraTax + fed);
            totalSTWithheld += stWithheld;
            grandGross += totalIncl;
        });

        const countText = `${cards.length} ${cards.length === 1 ? 'item' : 'items'}`;
        document.getElementById('summaryItemCount').innerText = countText;
        document.getElementById('summaryTotalQty').innerText = totalQty.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 3 });
        document.getElementById('summaryValExcl').innerText = 'Rs ' + formatMoney(totalValExcl);
        document.getElementById('summarySalesTax').innerText = 'Rs ' + formatMoney(totalSalesTax);
        document.getElementById('summaryFurtherTax').innerText = 'Rs ' + formatMoney(totalFurtherTax);
        document.getElementById('summaryExtraFed').innerText = 'Rs ' + formatMoney(totalExtraFed);
        document.getElementById('summarySTWithheld').innerText = 'Rs ' + formatMoney(totalSTWithheld);
        document.getElementById('summaryGrandTotal').innerText = 'Rs ' + formatMoney(grandGross);
        const netReceivable = Math.max(0, grandGross - totalSTWithheld);
        const netEl = document.getElementById('summaryNetReceivable');
        if (netEl) netEl.innerText = 'Rs ' + formatMoney(netReceivable);
    }

    function formatMoney(num) {
        return num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    // Auto Calc Checkbox Toggle
    document.getElementById('autoCalcCheckbox').addEventListener('change', recalculateAll);

    // Add Item Button
    document.getElementById('addItemBtn').addEventListener('click', () => addItem());

    // 6. Pre-Submission Validate Button
    const validateDraftBtn = document.getElementById('validateDraftBtn');
    const alertBox = document.getElementById('validationResultAlert');
    if (validateDraftBtn) {
        validateDraftBtn.addEventListener('click', function () {
            const form = document.getElementById('invoiceForm');
            const formData = new FormData(form);
            formData.delete('_method');

            const originalValidateLabel = validateDraftBtn.innerHTML;
            validateDraftBtn.disabled = true;
            validateDraftBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Validating...';
            alertBox.style.display = 'none';

            fetch(config.validateUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': config.csrfToken,
                    'Accept': 'application/json'
                },
                body: formData
            })
            .then(res => res.json().then(data => ({ status: res.status, body: data })))
            .then(res => {
                validateDraftBtn.disabled = false;
                validateDraftBtn.innerHTML = originalValidateLabel;
                alertBox.style.display = 'block';

                if (res.status === 200 && res.body.valid) {
                    alertBox.className = 'alert alert-success py-2 px-3 small rounded-3';
                    alertBox.innerHTML = `<i class="bi bi-check-circle-fill me-1"></i> <strong>Validation Passed:</strong> ${res.body.message}`;
                } else {
                    alertBox.className = 'alert alert-danger py-2 px-3 small rounded-3';
                    const errs = res.body.errors || [res.body.message || 'Validation failed.'];
                    const list = Array.isArray(errs) ? errs.map(e => `<li>${e}</li>`).join('') : `<li>${errs}</li>`;
                    alertBox.innerHTML = `<i class="bi bi-exclamation-triangle-fill me-1"></i> <strong>Validation Errors:</strong><ul class="mb-0 ps-3 mt-1">${list}</ul>`;
                }
                alertBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            })
            .catch(() => {
                validateDraftBtn.disabled = false;
                validateDraftBtn.innerHTML = originalValidateLabel;
                alertBox.style.display = 'block';
                alertBox.className = 'alert alert-danger py-2 px-3 small rounded-3';
                alertBox.innerHTML = '<i class="bi bi-exclamation-triangle-fill me-1"></i> Network error occurred while validating.';
            });
        });
    }

    // Populate existing items or initialize one empty row
    if (config.existingItems && config.existingItems.length > 0) {
        config.existingItems.forEach(item => addItem(item));
    } else {
        addItem();
    }
});
</script>
@endpush
