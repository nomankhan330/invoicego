@extends('layouts.tenant')

@section('title', 'Bulk Invoice Upload')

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
    .bulk-step.is-active {
        color: #1E50FF;
        font-weight: 700;
    }
    .bulk-step.is-active .bulk-step-num {
        background: #1E50FF;
        color: #FFFFFF;
    }
    .bulk-step-sep {
        color: #CBD5E1;
        font-size: 0.75rem;
    }
</style>
@endpush

@section('content')
@php
    $isProd = $business->isProductionActive();
    $envLabel = $isProd ? 'Production' : 'Sandbox';
@endphp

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
            Upload an Excel (.xlsx) or CSV spreadsheet to review, validate with FBR ({{ $envLabel }}), and submit multiple invoices at once.
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('tenant.invoices.sample-template') }}" class="btn btn-outline-secondary btn-sm px-3 py-2 d-inline-flex align-items-center gap-2 rounded-3 bg-white fw-semibold">
            <i class="bi bi-download"></i>
            <span>Download Template (.xlsx)</span>
        </a>
        <a href="{{ route('tenant.invoices.index') }}" class="btn btn-outline-secondary btn-sm px-3 py-2 rounded-3 bg-white fw-semibold">
            Cancel
        </a>
    </div>
</div>

<!-- 3-Step Stepper -->
<div class="bulk-stepper mb-4">
    <div class="bulk-step is-active">
        <span class="bulk-step-num">1</span>
        <span>Upload File</span>
    </div>
    <span class="bulk-step-sep"><i class="bi bi-chevron-right"></i></span>
    <div class="bulk-step">
        <span class="bulk-step-num">2</span>
        <span>Review &amp; Validate</span>
    </div>
    <span class="bulk-step-sep"><i class="bi bi-chevron-right"></i></span>
    <div class="bulk-step">
        <span class="bulk-step-num">3</span>
        <span>Submit to FBR</span>
    </div>
</div>

@if (isset($invoiceQuota) && empty($invoiceQuota['unlimited']))
    <div class="alert {{ $invoiceQuota['reached'] ? 'alert-danger' : 'alert-primary' }} d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 rounded-3">
        <div class="small">
            @if ($invoiceQuota['reached'])
                <strong><i class="bi bi-lock-fill me-1"></i> Monthly Invoice Limit Reached ({{ $invoiceQuota['used'] }} / {{ $invoiceQuota['limit'] }}):</strong> You cannot import more invoices for {{ $invoiceQuota['period_label'] }}. Your quota auto-renews on <strong>{{ $invoiceQuota['renews_on'] }}</strong>.
            @else
                <strong><i class="bi bi-speedometer2 me-1"></i> Monthly Invoice Quota ({{ $invoiceQuota['period_label'] }}):</strong> You have used <strong>{{ $invoiceQuota['used'] }} / {{ $invoiceQuota['limit'] }}</strong> invoices. You can bulk-import up to <strong>{{ $invoiceQuota['remaining'] }}</strong> more invoice(s) before auto-renewal on <strong>{{ $invoiceQuota['renews_on'] }}</strong>.
            @endif
        </div>
        <span class="badge {{ $invoiceQuota['reached'] ? 'bg-danger' : 'bg-primary' }} rounded-pill px-3 py-2">
            {{ $invoiceQuota['remaining'] }} Remaining
        </span>
    </div>
@endif

<div class="row g-4">
    <!-- Left Column: Upload Form -->
    <div class="col-lg-6">
        <div class="ig-content-card h-100">
            <div class="d-flex align-items-center gap-2 mb-3">
                <div class="bg-primary bg-opacity-10 text-primary rounded-3 p-2 d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                    <i class="bi bi-cloud-arrow-up-fill fs-5"></i>
                </div>
                <div>
                    <h5 class="fw-bold text-dark fs-6 mb-0">Step 1: Upload Bulk Spreadsheet</h5>
                    <div class="text-muted small">Supports official InvoiceGO Excel (.xlsx) template and .csv spreadsheets</div>
                </div>
            </div>

            <form method="POST" action="{{ route('tenant.invoices.process-bulk-upload') }}" enctype="multipart/form-data">
                @csrf
                <div class="mb-4">
                    <label class="form-label fw-semibold small text-dark">Select Excel / CSV File <span class="text-danger">*</span></label>
                    <input type="file" name="csv_file" class="form-control" accept=".xlsx,.csv,.txt" required>
                    <div class="form-text small">Accepted formats: <strong>.xlsx</strong> (recommended) or <strong>.csv</strong> &middot; Maximum file size: 5 MB.</div>
                </div>

                <div class="p-3 bg-light rounded-3 border mb-4 small text-muted">
                    <div class="fw-semibold text-dark mb-1"><i class="bi bi-shield-check text-primary me-1"></i> Safe 3-Step Workflow</div>
                    After uploading, all parsed invoices open on the <strong>Review &amp; Validate</strong> screen where you can check totals, click <strong>Validate all with FBR ({{ $envLabel }})</strong>, fix any rejected rows, and then submit accepted invoices to FBR.
                </div>

                <button type="submit" class="btn btn-ig-primary w-100 py-2 d-flex align-items-center justify-content-center gap-2" @disabled(!empty($invoiceQuota['reached']))>
                    <i class="bi {{ !empty($invoiceQuota['reached']) ? 'bi-lock-fill' : 'bi-arrow-right-circle' }}"></i>
                    <span>{{ !empty($invoiceQuota['reached']) ? 'Invoice Limit Reached' : 'Import & Continue to Review' }}</span>
                </button>
            </form>
        </div>
    </div>

    <!-- Right Column: Step-by-Step Instructions & Column Reference -->
    <div class="col-lg-6">
        <div class="ig-content-card h-100">
            <h5 class="fw-bold text-dark fs-6 mb-3">How Bulk Invoicing Works</h5>
            <ol class="text-muted small ps-3 mb-4" style="line-height: 1.8;">
                <li><strong class="text-dark">Download:</strong> Click <a href="{{ route('tenant.invoices.sample-template') }}" class="text-primary fw-semibold">Download Template (.xlsx)</a> to get the official InvoiceGO Bulk Sale Invoice workbook (includes built-in FBR dropdown lists).</li>
                <li><strong class="text-dark">Fill Data:</strong> Enter one row per invoice starting from Row 4 (keep Rows 1–3 headers intact). To add multiple items to the same invoice, leave the Buyer columns blank on the next row.</li>
                <li><strong class="text-dark">Review, Validate &amp; Submit:</strong> Upload the <code class="text-primary">.xlsx</code> file to inspect all invoices, run <strong>Validate all with FBR</strong>, and then submit valid invoices to FBR ({{ $envLabel }}).</li>
            </ol>

            <h6 class="fw-bold text-dark small mb-2">Official Excel Template Columns (A – Y):</h6>
            <div class="table-responsive" style="max-height: 300px; overflow-y: auto;">
                <table class="table table-sm table-bordered small text-muted mb-0" style="font-size: 11.5px;">
                    <thead class="table-light sticky-top">
                        <tr>
                            <th>Section</th>
                            <th>Columns</th>
                            <th>Sample</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="fw-semibold text-dark">Invoice Details<br><span class="text-muted fw-normal">(A – D)</span></td>
                            <td>Invoice Type, Invoice Date, Invoice Time, Payment Mode</td>
                            <td>Sale Invoice, {{ now('Asia/Karachi')->format('Y-m-d') }}, 11:30 AM, CASH</td>
                        </tr>
                        <tr>
                            <td class="fw-semibold text-dark">Buyer Info<br><span class="text-muted fw-normal">(E – I)</span></td>
                            <td>Buyer NTN / CNIC, Buyer Name, Buyer Province, Buyer Type, Buyer Address</td>
                            <td>3530212345678, ALI, PUNJAB, Registered, LAHORE</td>
                        </tr>
                        <tr>
                            <td class="fw-semibold text-dark">Item &amp; Tax<br><span class="text-muted fw-normal">(J – R)</span></td>
                            <td>Sale Type, HS Code, Tax Rate %, Product Description, UOM, Quantity, Unit Price, Discount, Sales Tax</td>
                            <td>Goods at Standard Rate (Default), 0101.2100, 15%, FERTILIZERS, KG, 600, 80</td>
                        </tr>
                        <tr>
                            <td class="fw-semibold text-dark">FBR Advanced<br><span class="text-muted fw-normal">(S – Y)</span></td>
                            <td>Fixed / Retail Price, Extra Tax %, Further Tax %, SRO Schedule No., SRO Item Serial No., FED Payable, ST Withheld</td>
                            <td>48000, 0, 0, 1007(1)/2005, 1, 0, 0</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
