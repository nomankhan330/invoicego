@extends('layouts.tenant')

@section('title', 'Excel Bulk Invoicing')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="font-display fw-bold text-dark fs-3 mb-1">Excel Bulk Invoicing</h1>
        <div class="text-muted small">
            Upload 10, 20 or more invoices at once using an Excel/CSV spreadsheet &middot; Fast validation and FBR fiscalization
        </div>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('tenant.invoices.sample-template') }}" class="btn btn-outline-success d-flex align-items-center gap-2">
            <i class="bi bi-file-earmark-excel"></i>
            <span>Download Excel Template (.xlsx)</span>
        </a>
        <a href="{{ route('tenant.invoices.index') }}" class="btn btn-ig-outline">
            <i class="bi bi-arrow-left"></i> Back to Invoices
        </a>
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
                <div class="bg-success bg-opacity-10 text-success rounded-3 p-2 d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                    <i class="bi bi-cloud-arrow-up-fill fs-5"></i>
                </div>
                <div>
                    <h5 class="fw-bold text-dark fs-6 mb-0">Upload Bulk Spreadsheet</h5>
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

                <div class="form-check form-switch mb-4 p-3 bg-light rounded-3 border">
                    <input class="form-check-input ms-0 me-3" type="checkbox" name="submit_to_fbr" id="submitToFbrToggle" value="1">
                    <label class="form-check-label fw-semibold text-dark small" for="submitToFbrToggle">
                        Automatically Submit Valid Invoices to FBR
                        <div class="text-muted fw-normal" style="font-size: 11.5px;">If unchecked, all invoices will be safely saved as drafts for review.</div>
                    </label>
                </div>

                <button type="submit" class="btn btn-ig-primary w-100 py-2 d-flex align-items-center justify-content-center gap-2" @disabled(!empty($invoiceQuota['reached']))>
                    <i class="bi {{ !empty($invoiceQuota['reached']) ? 'bi-lock-fill' : 'bi-upload' }}"></i>
                    <span>{{ !empty($invoiceQuota['reached']) ? 'Invoice Limit Reached' : 'Process & Import Invoices' }}</span>
                </button>
            </form>
        </div>
    </div>

    <!-- Right Column: Step-by-Step Instructions & Column Reference -->
    <div class="col-lg-6">
        <div class="ig-content-card h-100">
            <h5 class="fw-bold text-dark fs-6 mb-3">How Bulk Invoicing Works</h5>
            <ol class="text-muted small ps-3 mb-4" style="line-height: 1.8;">
                <li><strong class="text-dark">Download:</strong> Click <a href="{{ route('tenant.invoices.sample-template') }}" class="text-primary fw-semibold">Download Excel Template (.xlsx)</a> to get the official InvoiceGO Bulk Sale Invoice workbook (includes built-in FBR dropdown lists).</li>
                <li><strong class="text-dark">Fill Data:</strong> Enter one row per invoice starting from Row 4 (keep Rows 1–3 headers intact). To add multiple items to the same invoice, leave the Buyer columns blank on the next row.</li>
                <li><strong class="text-dark">Upload & Validate:</strong> Upload the saved <code class="text-primary">.xlsx</code> file directly (no need to convert to CSV) and click Process &amp; Import.</li>
            </ol>

            <h6 class="fw-bold text-dark small mb-2">Official Excel Template Columns (A – Y):</h6>
            <div class="table-responsive" style="max-height: 320px; overflow-y: auto;">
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

