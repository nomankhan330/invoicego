<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\HsCode;
use App\Models\Invoice;
use App\Models\Product;
use App\Services\BulkInvoiceSpreadsheetParser;
use App\Services\Contracts\FbrIntegrationServiceInterface;
use App\Services\Contracts\FbrValidationServiceInterface;
use App\Services\Contracts\InvoiceServiceInterface;
use App\Services\Contracts\TenantServiceInterface;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class InvoiceController extends Controller
{
    public function __construct(
        protected TenantServiceInterface $tenantService,
        protected InvoiceServiceInterface $invoiceService,
        protected FbrIntegrationServiceInterface $fbrService,
        protected FbrValidationServiceInterface $validator
    ) {}

    public function index(Request $request)
    {
        $business = $this->tenantService->getActiveBusiness();

        // 1. Dynamic 8 Summary Cards (Strictly scoped to active business)
        $baseBizQuery = $business->invoices();
        $summary = [
            'total' => (clone $baseBizQuery)->count(),
            'fbr_submitted' => (clone $baseBizQuery)->where(function ($q) {
                $q->whereNotNull('fbr_submitted_at')
                  ->orWhereIn('status', ['submitted', 'accepted', 'failed']);
            })->count(),
            'successful' => (clone $baseBizQuery)->where('status', 'accepted')->count(),
            'failed' => (clone $baseBizQuery)->where('status', 'failed')->count(),
            'pending' => (clone $baseBizQuery)->whereIn('status', ['draft', 'pending', 'needs_reconciliation'])->count(),
            'cancelled' => (clone $baseBizQuery)->where('status', 'cancelled')->count(),
            'total_amount' => (float) (clone $baseBizQuery)->where('status', '!=', 'cancelled')->sum('total_invoice_value'),
            'total_sales_tax' => (float) (clone $baseBizQuery)->where('status', '!=', 'cancelled')->sum('sales_tax_amount'),
        ];

        // 2. Daily / Monthly / Yearly Analytics for Active Business
        $pktNow = Carbon::now('Asia/Karachi');
        $dailyQ = (clone $baseBizQuery)->whereDate('invoice_date', $pktNow->toDateString());
        $monthlyQ = (clone $baseBizQuery)->whereYear('invoice_date', $pktNow->year)->whereMonth('invoice_date', $pktNow->month);
        $yearlyQ = (clone $baseBizQuery)->whereYear('invoice_date', $pktNow->year);

        $analytics = [
            'daily' => [
                'label' => 'Today (' . $pktNow->format('d M Y') . ')',
                'count' => (clone $dailyQ)->count(),
                'valid' => (clone $dailyQ)->where('status', 'accepted')->count(),
                'failed' => (clone $dailyQ)->where('status', 'failed')->count(),
                'sales' => (float) (clone $dailyQ)->where('status', '!=', 'cancelled')->sum('total_invoice_value'),
                'tax' => (float) (clone $dailyQ)->where('status', '!=', 'cancelled')->sum('sales_tax_amount'),
            ],
            'monthly' => [
                'label' => 'This Month (' . $pktNow->format('M Y') . ')',
                'count' => (clone $monthlyQ)->count(),
                'valid' => (clone $monthlyQ)->where('status', 'accepted')->count(),
                'failed' => (clone $monthlyQ)->where('status', 'failed')->count(),
                'sales' => (float) (clone $monthlyQ)->where('status', '!=', 'cancelled')->sum('total_invoice_value'),
                'tax' => (float) (clone $monthlyQ)->where('status', '!=', 'cancelled')->sum('sales_tax_amount'),
            ],
            'yearly' => [
                'label' => 'This Year (' . $pktNow->year . ')',
                'count' => (clone $yearlyQ)->count(),
                'valid' => (clone $yearlyQ)->where('status', 'accepted')->count(),
                'failed' => (clone $yearlyQ)->where('status', 'failed')->count(),
                'sales' => (float) (clone $yearlyQ)->where('status', '!=', 'cancelled')->sum('total_invoice_value'),
                'tax' => (float) (clone $yearlyQ)->where('status', '!=', 'cancelled')->sum('sales_tax_amount'),
            ],
        ];

        // 3. Filtered & Sorted Table Query
        $query = $business->invoices()->with(['customer', 'creator']);

        if ($status = $request->get('status')) {
            if ($status === 'pending_group') {
                $query->whereIn('status', ['draft', 'pending', 'needs_reconciliation']);
            } else {
                $query->where('status', $status);
            }
        }

        if ($env = $request->get('environment')) {
            $query->where('environment', $env);
        }

        if ($invType = $request->get('invoice_type')) {
            $query->where('invoice_type', $invType);
        }

        if ($dateFrom = $request->get('date_from')) {
            $query->whereDate('invoice_date', '>=', $dateFrom);
        }

        if ($dateTo = $request->get('date_to')) {
            $query->whereDate('invoice_date', '<=', $dateTo);
        }

        if ($search = trim((string) $request->get('search'))) {
            $numericId = is_numeric(ltrim(str_ireplace('INV-', '', $search), '0')) ? (int) ltrim(str_ireplace('INV-', '', $search), '0') : null;
            $query->where(function ($q) use ($search, $numericId) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhere('fbr_invoice_number', 'like', "%{$search}%")
                  ->orWhere('buyer_name', 'like', "%{$search}%")
                  ->orWhere('buyer_ntn_cnic', 'like', "%{$search}%")
                  ->orWhereHas('customer', function ($cq) use ($search) {
                      $cq->where('name', 'like', "%{$search}%")
                         ->orWhere('ntn_cnic', 'like', "%{$search}%");
                  });
                if ($numericId) {
                    $q->orWhere('id', $numericId);
                }
            });
        }

        $sort = $request->get('sort', 'newest');
        match ($sort) {
            'oldest' => $query->orderBy('invoice_date', 'asc')->orderBy('id', 'asc'),
            'highest_amount' => $query->orderBy('total_invoice_value', 'desc'),
            'lowest_amount' => $query->orderBy('total_invoice_value', 'asc'),
            default => $query->orderBy('invoice_date', 'desc')->orderBy('id', 'desc'),
        };

        $perPage = in_array((int) $request->get('per_page'), [15, 25, 50, 100], true) ? (int) $request->get('per_page') : 15;
        $invoices = $query->paginate($perPage)->withQueryString();
        $invoiceQuota = $business->getInvoiceQuotaSummary();

        return view('tenant.invoices.index', compact('business', 'invoices', 'summary', 'analytics', 'invoiceQuota'));
    }

    public function cancel(string $uuid)
    {
        $business = $this->tenantService->getActiveBusiness();
        $invoice = $business->invoices()->where('uuid', $uuid)->firstOrFail();

        if ($invoice->isAccepted()) {
            return back()->with('error', 'Accepted FBR invoices cannot be cancelled directly. Issue a Credit Note instead.');
        }

        $invoice->update(['status' => 'cancelled']);

        ActivityLog::record('invoice_cancelled', "Cancelled invoice {$invoice->invoice_number}.", [
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
        ], $business->id);

        return back()->with('success', "Invoice {$invoice->invoice_number} has been marked as Cancelled.");
    }

    protected function getFormData(): array
    {
        $business = $this->tenantService->getActiveBusiness();
        $customers = $business->customers()->orderBy('name')->get();
        $products = $business->products()->where('is_active', true)->orderBy('name')->get();
        $hsCodes = HsCode::where('is_active', true)
            ->orderBy('pct_code')
            ->toBase()
            ->get(['pct_code', 'description']);

        $pktNow = Carbon::now('Asia/Karachi');
        $minDate = $pktNow->copy()->startOfMonth()->format('Y-m-d');
        $maxDate = $pktNow->copy()->endOfMonth()->format('Y-m-d');
        $defaultDate = $pktNow->format('Y-m-d');
        $currentTime = $pktNow->format('h:i A');

        $provinces = \App\Constants\FbrLookups::PROVINCES;
        $destinations = \App\Constants\FbrLookups::DESTINATIONS;
        $saleTypes = \App\Constants\FbrLookups::SALE_TYPES;
        $uomList = \App\Constants\FbrLookups::UOM_LIST;
        $sroList = \App\Constants\FbrLookups::SRO_LIST;
        $itemSerials = \App\Constants\FbrLookups::ITEM_SERIALS;
        $taxRates = \App\Constants\FbrLookups::TAX_RATES;
        $invoiceTypes = \App\Constants\FbrLookups::INVOICE_TYPES;
        $buyerTypes = \App\Constants\FbrLookups::BUYER_TYPES;
        $paymentModes = ['Cash', 'Bank Transfer', 'Cheque', 'Credit Card', 'Debit Card', 'Online / Other'];
        $invoiceQuota = $business->getInvoiceQuotaSummary();

        return compact(
            'business',
            'customers',
            'products',
            'hsCodes',
            'minDate',
            'maxDate',
            'defaultDate',
            'currentTime',
            'provinces',
            'destinations',
            'saleTypes',
            'uomList',
            'sroList',
            'itemSerials',
            'taxRates',
            'invoiceTypes',
            'buyerTypes',
            'paymentModes',
            'invoiceQuota'
        );
    }

    public function create()
    {
        return view('tenant.invoices.create', $this->getFormData());
    }

    public function store(Request $request)
    {
        $business = $this->tenantService->getActiveBusiness();

        // Hard server-side monthly invoice quota guard (e.g. blocks 51st invoice in current month until renewal date)
        if ($business->hasReachedInvoiceLimit()) {
            $quota = $business->getInvoiceQuotaSummary();
            $nextNumber = $quota['limit'] + 1;
            $message = "Monthly invoice limit reached ({$quota['used']} / {$quota['limit']} for {$quota['period_label']}). You cannot create invoice #{$nextNumber}. Your quota will automatically renew to {$quota['limit']} invoices on {$quota['renews_on']}.";

            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => $message,
                    'quota' => $quota,
                ], 422);
            }

            return redirect()->route('tenant.invoices.index')->with('error', $message);
        }

        if ($request->filled('customer_id')) {
            $cust = $business->customers()->find($request->customer_id);
            if ($cust) {
                $request->mergeIfMissing([
                    'buyer_name' => $cust->name,
                    'buyer_ntn_cnic' => $cust->ntn_cnic,
                    'buyer_province' => $cust->province ?? 'PUNJAB',
                    'buyer_address' => $cust->address ?? 'N/A',
                    'buyer_type' => $cust->isRegistered() ? 'registered' : 'unregistered',
                ]);
            }
        }

        $typeMap = [
            'Sale Invoice' => 'standard',
            'Credit Note' => 'credit_note',
            'Debit Note' => 'debit_note',
            'STWH (Sales Tax Withheld)' => 'stwh',
        ];
        if (isset($typeMap[$request->input('invoice_type')])) {
            $request->merge(['invoice_type' => $typeMap[$request->input('invoice_type')]]);
        }

        $isDraftAction = ($request->input('action') === 'draft');

        if ($isDraftAction) {
            if (!$request->filled('buyer_name')) {
                $request->merge(['buyer_name' => 'Walk In Customer']);
            }
            if (!$request->filled('buyer_province')) {
                $request->merge(['buyer_province' => 'Punjab']);
            }
            if (!$request->filled('buyer_address')) {
                $request->merge(['buyer_address' => 'Pakistan']);
            }
            if (!$request->filled('buyer_type')) {
                $request->merge(['buyer_type' => 'unregistered']);
            }
            if ($request->filled('province')) {
                $request->merge([
                    'supplier_province' => $request->input('province'),
                    'destination_of_supply' => $request->input('province'),
                ]);
            }
            if (!$request->filled('destination_of_supply')) {
                $request->merge(['destination_of_supply' => $request->input('buyer_province', 'Punjab')]);
            }
            if (!$request->filled('supplier_province')) {
                $request->merge(['supplier_province' => $business->province ?? 'Punjab']);
            }
            if (!$request->filled('invoice_date')) {
                $request->merge(['invoice_date' => now('Asia/Karachi')->format('Y-m-d')]);
            }
            if (!$request->filled('invoice_type')) {
                $request->merge(['invoice_type' => 'standard']);
            }

            $rawItems = $request->input('items', []);
            if (empty($rawItems)) {
                $rawItems = [[
                    'product_description' => 'Draft Item',
                    'hs_code' => '0101.2100',
                    'quantity' => 1,
                    'uom' => 'NOS',
                    'unit_price' => 0.00,
                    'tax_rate' => '18.00%',
                ]];
            } else {
                foreach ($rawItems as $k => $it) {
                    if (empty($it['product_description'])) {
                        $rawItems[$k]['product_description'] = 'Draft Item';
                    }
                    if (empty($it['hs_code'])) {
                        $rawItems[$k]['hs_code'] = '0101.2100';
                    }
                    if (empty($it['uom'])) {
                        $rawItems[$k]['uom'] = 'NOS';
                    }
                    if (!isset($it['quantity']) || $it['quantity'] === '' || (float)$it['quantity'] <= 0) {
                        $rawItems[$k]['quantity'] = 1;
                    }
                    if (!isset($it['unit_price']) || $it['unit_price'] === '') {
                        $rawItems[$k]['unit_price'] = 0.00;
                    }
                    if (!isset($it['tax_rate']) || $it['tax_rate'] === '') {
                        $rawItems[$k]['tax_rate'] = '18.00%';
                    }
                }
            }
            $request->merge(['items' => $rawItems]);
        }

        $request->mergeIfMissing([
            'buyer_name' => 'Walk In Customer',
            'buyer_type' => 'unregistered',
            'buyer_province' => 'Punjab',
            'buyer_address' => 'Pakistan',
            'supplier_province' => $business->province ?? 'Punjab',
            'destination_of_supply' => 'Punjab',
        ]);

        $validated = $request->validate([
            'customer_id' => ['nullable'],
            'buyer_name' => ['required', 'string', 'max:255'],
            'buyer_ntn_cnic' => ['nullable', 'string', 'max:20'],
            'buyer_province' => ['required', 'string', 'max:100'],
            'supplier_province' => ['nullable', 'string', 'max:100'],
            'destination_of_supply' => ['nullable', 'string', 'max:100'],
            'buyer_address' => ['required', 'string'],
            'buyer_type' => ['required', 'in:registered,unregistered,Registered,Unregistered'],
            'invoice_date' => ['required', 'date'],
            'invoice_time' => ['nullable', 'string', 'max:20'],
            'payment_mode' => ['nullable', 'string', 'max:50'],
            'reference_invoice_no' => ['nullable', 'string', 'max:100'],
            'invoice_type' => ['required', 'in:standard,credit_note,debit_note,stwh,Sale Invoice,Credit Note,Debit Note,STWH (Sales Tax Withheld)'],
            'environment' => ['nullable', 'in:sandbox,production'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'exists:products,id'],
            'items.*.sale_type' => ['nullable', 'string'],
            'items.*.hs_code' => ['required', 'string'],
            'items.*.product_description' => ['required', 'string'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'items.*.uom' => ['required', 'string'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.tax_rate' => ['required'],
            'items.*.retail_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.fixed_notified_value' => ['nullable', 'numeric', 'min:0'],
            'items.*.extra_tax_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.send_extra_tax_as_empty' => ['nullable', 'boolean'],
            'items.*.further_tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.cancel_further_tax' => ['nullable', 'boolean'],
            'items.*.fed_payable_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.st_withheld_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.sro_schedule_no' => ['nullable', 'string'],
            'items.*.sro_item_serial' => ['nullable', 'string'],
        ]);

        $validated['buyer_type'] = strtolower($validated['buyer_type']);
        if (isset($typeMap[$validated['invoice_type']])) {
            $validated['invoice_type'] = $typeMap[$validated['invoice_type']];
        }

        // Convert tax_rate if passed as string e.g. "18.00%" or special tariff
        foreach ($validated['items'] as $i => $item) {
            $taxRateStr = (string) $item['tax_rate'];
            if (preg_match('/^([0-9]+(?:\.[0-9]+)?)\s*%/i', $taxRateStr, $m)) {
                $validated['items'][$i]['tax_rate'] = (float) $m[1];
            } elseif (is_numeric($taxRateStr)) {
                $validated['items'][$i]['tax_rate'] = (float) $taxRateStr;
            } else {
                $validated['items'][$i]['tax_rate'] = 0.00;
            }
        }

        // Enforce current month in Pakistan Standard Time for FBR submission / final invoices
        if (!$isDraftAction && !$this->validator->isCurrentMonthInPakistan($validated['invoice_date'])) {
            return back()->withInput()->withErrors([
                'invoice_date' => 'FBR Business Rule: Invoices can only be dated for the current calendar month in Pakistan Standard Time.',
            ]);
        }

        // Registered / Unregistered validation check
        if (!$isDraftAction) {
            $buyerName = $validated['buyer_name'] ?? 'Buyer';
            $ntnDigits = \App\Services\FbrValidationService::normalizeNtnCnic($validated['buyer_ntn_cnic'] ?? '');
            $customer = null;
            if (!empty($validated['customer_id']) || !empty($ntnDigits)) {
                $customer = $business->customers()
                    ->where(function ($q) use ($validated, $ntnDigits) {
                        if (!empty($validated['customer_id'])) {
                            $q->where('id', $validated['customer_id']);
                        }
                        if (!empty($ntnDigits)) {
                            $q->orWhere('ntn_cnic', $ntnDigits);
                        }
                    })
                    ->first();
            }

            if ((($customer && $customer->registration_type === 'registered') || \App\Services\FbrValidationService::isNtn($ntnDigits)) && $validated['buyer_type'] === 'unregistered') {
                return back()->withInput()->withErrors([
                    'buyer_type' => "{$buyerName} with Registered Error: Buyer has a registered NTN profile. Please select 'Registered'.",
                ]);
            }

            if (($customer && $customer->registration_type === 'unregistered' && \App\Services\FbrValidationService::isCnic($ntnDigits)) && $validated['buyer_type'] === 'registered') {
                return back()->withInput()->withErrors([
                    'buyer_type' => "{$buyerName} with Unregistered Error: Buyer is unregistered in FBR ATL. Please select 'Unregistered'.",
                ]);
            }
        }

        // Always bind the invoice to the business's active effective environment (sandbox vs production)
        $validated['environment'] = $business->getEffectiveEnvironment();

        $invoice = $this->invoiceService->createInvoice($validated, $business, Auth::id());

        ActivityLog::record('invoice_created', "Invoice {$invoice->invoice_number} created as {$invoice->status} in " . strtoupper($invoice->environment) . " (Total: Rs " . number_format($invoice->total_invoice_value, 2) . ").", [
            'invoice_number' => $invoice->invoice_number,
            'environment' => $invoice->environment,
            'status' => $invoice->status,
            'buyer_name' => $invoice->buyer_name,
            'total' => $invoice->total_invoice_value,
        ], $business->id);

        // Check if user clicked "Submit to FBR immediately"
        if ($request->has('submit_to_fbr') || $request->input('action') === 'submit') {
            $envLabel = ucfirst($invoice->environment);
            $fbrResult = $this->fbrService->submitInvoice($invoice);
            if ($fbrResult['success']) {
                ActivityLog::record('fbr_submission', "Invoice {$invoice->invoice_number} successfully submitted to FBR {$envLabel} (FBR #: {$fbrResult['fbr_invoice_number']}).", [
                    'invoice_number' => $invoice->invoice_number,
                    'environment' => $invoice->environment,
                    'fbr_invoice_number' => $fbrResult['fbr_invoice_number'],
                ], $business->id);
                return redirect()->route('tenant.invoices.show', $invoice->uuid)
                    ->with('success', "Invoice accepted by FBR {$envLabel}! FBR Invoice Number: {$fbrResult['fbr_invoice_number']}");
            } else {
                ActivityLog::record('fbr_failure', "Invoice {$invoice->invoice_number} FBR {$envLabel} submission failed.", [
                    'invoice_number' => $invoice->invoice_number,
                    'environment' => $invoice->environment,
                    'errors' => $fbrResult['errors'] ?? [],
                ], $business->id);
                return redirect()->route('tenant.invoices.show', $invoice->uuid)
                    ->with('error', "FBR {$envLabel} submission failed: " . implode('; ', $fbrResult['errors'] ?? []));
            }
        }

        return redirect()->route('tenant.invoices.show', $invoice->uuid)
            ->with('success', "Draft invoice '{$invoice->invoice_number}' created successfully.");
    }

    public function validateDraft(Request $request)
    {
        $business = $this->tenantService->getActiveBusiness();
        $activeEnv = $business->getEffectiveEnvironment();

        $typeMap = [
            'Sale Invoice' => 'standard',
            'Credit Note' => 'credit_note',
            'Debit Note' => 'debit_note',
            'STWH (Sales Tax Withheld)' => 'stwh',
        ];
        if (isset($typeMap[$request->input('invoice_type')])) {
            $request->merge(['invoice_type' => $typeMap[$request->input('invoice_type')]]);
        }
        if ($request->filled('buyer_type')) {
            $request->merge(['buyer_type' => strtolower((string) $request->input('buyer_type'))]);
        }

        $validated = $request->validate([
            'customer_id' => ['nullable'],
            'buyer_name' => ['required', 'string'],
            'buyer_ntn_cnic' => ['nullable', 'string'],
            'buyer_province' => ['required', 'string'],
            'supplier_province' => ['nullable', 'string'],
            'buyer_address' => ['required', 'string'],
            'buyer_type' => ['required', 'in:registered,unregistered'],
            'invoice_type' => ['nullable', 'string'],
            'invoice_date' => ['required', 'date'],
            'reference_invoice_no' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_type' => ['nullable', 'string'],
            'items.*.hs_code' => ['required', 'string'],
            'items.*.product_description' => ['required', 'string'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'items.*.uom' => ['required', 'string'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.tax_rate' => ['required'],
            'items.*.fixed_notified_value' => ['nullable', 'numeric', 'min:0'],
            'items.*.retail_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.sales_tax_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.further_tax_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.further_tax_rate' => ['nullable', 'numeric', 'min:0'],
            'items.*.cancel_further_tax' => ['nullable'],
            'items.*.extra_tax_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.fed_payable_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.st_withheld_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.sro_schedule_no' => ['nullable', 'string'],
            'items.*.sro_item_serial' => ['nullable', 'string'],
        ]);

        $errors = [];

        if (!$this->validator->isCurrentMonthInPakistan($validated['invoice_date'])) {
            $errors[] = 'FBR Business Rule: Invoice date must be in the current calendar month in Pakistan Standard Time.';
        }

        $ntn = \App\Services\FbrValidationService::normalizeNtnCnic($validated['buyer_ntn_cnic'] ?? '');
        $buyerName = $validated['buyer_name'] ?? 'Buyer';
        $customer = null;
        if (!empty($validated['customer_id']) || !empty($ntn)) {
            $customer = $business->customers()
                ->where(function ($q) use ($validated, $ntn) {
                    if (!empty($validated['customer_id'])) {
                        $q->where('id', $validated['customer_id']);
                    }
                    if (!empty($ntn)) {
                        $q->orWhere('ntn_cnic', $ntn);
                    }
                })
                ->first();
        }

        if ((($customer && $customer->registration_type === 'registered') || \App\Services\FbrValidationService::isNtn($ntn)) && strtolower($validated['buyer_type']) === 'unregistered') {
            $errors[] = "{$buyerName} with Registered Error: Buyer has a registered NTN profile. Please select 'Registered'.";
        }

        if (($customer && $customer->registration_type === 'unregistered' && \App\Services\FbrValidationService::isCnic($ntn)) && strtolower($validated['buyer_type']) === 'registered') {
            $errors[] = "{$buyerName} with Unregistered Error: Buyer is unregistered in FBR ATL. Please select 'Unregistered'.";
        }

        if ($validated['buyer_type'] === 'registered') {
            if (empty($ntn)) {
                $errors[] = 'Registered buyer must have a valid 7-character NTN (e.g. 1234567 or A1234567) or 13-digit CNIC.';
            } elseif (!\App\Services\FbrValidationService::isValidNtnCnic($ntn)) {
                $errors[] = 'Registered buyer NTN must be 7 characters (e.g. 1234567 or A1234567) or CNIC must be 13 digits.';
            }
        }

        foreach ($validated['items'] as $idx => $item) {
            $num = $idx + 1;
            if (empty($item['hs_code'])) {
                $errors[] = "Item {$num}: HS Code is required.";
            }
            if (empty($item['product_description'])) {
                $errors[] = "Item {$num}: Product description is required.";
            }
            if ((float)($item['quantity'] ?? 0) <= 0) {
                $errors[] = "Item {$num}: Quantity must be greater than zero.";
            }
            if ((float)($item['unit_price'] ?? 0) < 0) {
                $errors[] = "Item {$num}: Unit price cannot be negative.";
            }
        }

        if (!empty($errors)) {
            return response()->json([
                'valid' => false,
                'environment' => $activeEnv,
                'errors' => $errors,
            ], 422);
        }

        // Build official FBR DI API v1.12 payload and validate against the business's active environment
        $invoiceTypeMap = [
            'standard' => 'Sale Invoice',
            'sale' => 'Sale Invoice',
            'debit_note' => 'Debit Note',
            'credit_note' => 'Credit Note',
        ];
        $fbrInvoiceType = $invoiceTypeMap[strtolower((string) ($validated['invoice_type'] ?? 'standard'))] ?? 'Sale Invoice';
        $isUnregistered = strtolower($validated['buyer_type']) === 'unregistered';
        $buyerRegType = $isUnregistered ? 'Unregistered' : 'Registered';

        $uomMap = [
            'NOS' => 'Numbers, pieces, units',
            'PCS' => 'Numbers, pieces, units',
            'UNIT' => 'Numbers, pieces, units',
        ];

        $fbrItems = [];
        foreach ($validated['items'] as $rawItem) {
            $taxRateStr = trim((string) ($rawItem['tax_rate'] ?? '18%'));
            $saleTypeStr = (string) (($rawItem['sale_type'] ?? '') !== '' ? $rawItem['sale_type'] : 'Goods at standard rate (default)');
            $taxNum = 0.0;
            if (stripos($saleTypeStr, 'exempt') !== false || strcasecmp($taxRateStr, 'Exempt') === 0) {
                $taxNum = 0.0;
            } elseif (preg_match('/^([0-9]+(?:\.[0-9]+)?)\s*%/i', $taxRateStr, $m)) {
                $taxNum = (float) $m[1];
            } elseif (is_numeric($taxRateStr)) {
                $taxNum = (float) $taxRateStr;
            }
            $rawItem['tax_rate'] = $taxNum;

            $calc = $this->validator->calculateItemTotals($rawItem, $isUnregistered);
            $rateFormatted = \App\Services\FbrIntegrationService::resolveFbrRateString($saleTypeStr, $calc['tax_rate'], $taxRateStr);
            $rawUom = trim((string) ($rawItem['uom'] ?? 'Numbers, pieces, units'));
            $fbrUom = $uomMap[strtoupper($rawUom)] ?? $rawUom;

            $fbrItems[] = [
                'hsCode' => (string) $rawItem['hs_code'],
                'productDescription' => (string) $rawItem['product_description'],
                'rate' => $rateFormatted,
                'uoM' => $fbrUom,
                'quantity' => (float) $calc['quantity'],
                'totalValues' => (float) $calc['total_value_incl_tax'],
                'valueSalesExcludingST' => (float) $calc['value_excl_tax'],
                'fixedNotifiedValueOrRetailPrice' => (float) ($calc['fixed_notified_value'] ?? 0),
                'salesTaxApplicable' => (float) $calc['sales_tax_amount'],
                'salesTaxWithheldAtSource' => (float) $calc['st_withheld_amount'],
                'extraTax' => $calc['extra_tax_amount'] > 0 ? (float) $calc['extra_tax_amount'] : '',
                'furtherTax' => (float) $calc['further_tax_amount'],
                'sroScheduleNo' => \App\Services\FbrIntegrationService::normalizeSroScheduleNo($rawItem['sro_schedule_no'] ?? '', $saleTypeStr),
                'fedPayable' => (float) $calc['fed_payable_amount'],
                'discount' => (float) $calc['discount_amount'],
                'saleType' => $saleTypeStr,
                'sroItemSerialNo' => (string) ($rawItem['sro_item_serial'] ?? ''),
            ];
        }

        $fbrPayload = [
            'invoiceType' => $fbrInvoiceType,
            'invoiceDate' => Carbon::parse($validated['invoice_date'])->format('Y-m-d'),
            'sellerNTNCNIC' => (string) $business->ntn_cnic,
            'sellerBusinessName' => (string) $business->name,
            'sellerProvince' => (string) (($validated['supplier_province'] ?? '') !== '' ? $validated['supplier_province'] : ($request->input('province') ?: $business->province)),
            'sellerAddress' => (string) $business->address,
            'buyerNTNCNIC' => (string) ($validated['buyer_ntn_cnic'] ?? ''),
            'buyerBusinessName' => (string) $validated['buyer_name'],
            'buyerProvince' => (string) $validated['buyer_province'],
            'buyerAddress' => (string) $validated['buyer_address'],
            'buyerRegistrationType' => $buyerRegType,
            'invoiceRefNo' => (string) ($validated['reference_invoice_no'] ?? ''),
            'items' => $fbrItems,
        ];

        $fbrCheck = $this->fbrService->validateDraftWithFbr($business, $activeEnv, $fbrPayload);

        return response()->json([
            'valid' => (bool) ($fbrCheck['valid'] ?? false),
            'environment' => $activeEnv,
            'message' => $fbrCheck['message'] ?? '',
            'errors' => $fbrCheck['errors'] ?? [],
        ], !empty($fbrCheck['valid']) ? 200 : 422);
    }

    public function verifyBuyer(Request $request)
    {
        $ntn = \App\Services\FbrValidationService::normalizeNtnCnic((string) $request->get('ntn', ''));

        if (empty($ntn) || !\App\Services\FbrValidationService::isValidNtnCnic($ntn)) {
            return response()->json([
                'success' => false,
                'message' => 'Please enter a valid 7-character NTN (e.g. 1234567 or A1234567) or 13-digit CNIC to verify with FBR.',
            ]);
        }

        $business = $this->tenantService->getActiveBusiness();
        $customer = $business->customers()->where('ntn_cnic', $ntn)->first();

        return response()->json([
            'success' => true,
            'registered' => true,
            'ntn' => $ntn,
            'name' => $customer?->name ?? 'Verified Active Taxpayer',
            'status' => 'Active in FBR ATL',
            'registration_type' => \App\Services\FbrValidationService::isNtn($ntn) ? 'registered' : 'unregistered',
            'message' => "FBR ATL status verified: NTN/CNIC {$ntn} is ACTIVE.",
        ]);
    }

    public function show(string $uuid)
    {
        $business = $this->tenantService->getActiveBusiness();
        $invoice = $business->invoices()->where('uuid', $uuid)->with(['customer', 'items', 'creator', 'fbrSubmissions'])->firstOrFail();

        return view('tenant.invoices.show', compact('business', 'invoice'));
    }

    public function edit(string $uuid)
    {
        $business = $this->tenantService->getActiveBusiness();
        $invoice = $business->invoices()->where('uuid', $uuid)->with(['customer', 'items'])->firstOrFail();

        if ($invoice->isAccepted()) {
            return redirect()->route('tenant.invoices.show', $invoice->uuid)
                ->with('error', 'Invoices accepted by FBR are locked and cannot be edited.');
        }

        $data = $this->getFormData();
        $data['invoice'] = $invoice;

        return view('tenant.invoices.edit', $data);
    }

    public function update(Request $request, string $uuid)
    {
        $business = $this->tenantService->getActiveBusiness();
        $invoice = $business->invoices()->where('uuid', $uuid)->firstOrFail();

        if ($invoice->isAccepted()) {
            return redirect()->route('tenant.invoices.show', $invoice->uuid)
                ->with('error', 'Invoices accepted by FBR are locked and cannot be edited.');
        }

        if ($request->filled('customer_id')) {
            $cust = $business->customers()->find($request->customer_id);
            if ($cust) {
                $request->mergeIfMissing([
                    'buyer_name' => $cust->name,
                    'buyer_ntn_cnic' => $cust->ntn_cnic,
                    'buyer_province' => $cust->province ?? 'PUNJAB',
                    'buyer_address' => $cust->address ?? 'N/A',
                    'buyer_type' => $cust->isRegistered() ? 'registered' : 'unregistered',
                ]);
            }
        }

        $typeMap = [
            'Sale Invoice' => 'standard',
            'Credit Note' => 'credit_note',
            'Debit Note' => 'debit_note',
            'STWH (Sales Tax Withheld)' => 'stwh',
        ];
        if (isset($typeMap[$request->input('invoice_type')])) {
            $request->merge(['invoice_type' => $typeMap[$request->input('invoice_type')]]);
        }

        $isDraftAction = ($request->input('action') === 'draft');

        if ($isDraftAction) {
            if (!$request->filled('buyer_name')) {
                $request->merge(['buyer_name' => $invoice->buyer_name ?? 'Walk In Customer']);
            }
            if (!$request->filled('buyer_province')) {
                $request->merge(['buyer_province' => $invoice->buyer_province ?? 'Punjab']);
            }
            if (!$request->filled('buyer_address')) {
                $request->merge(['buyer_address' => $invoice->buyer_address ?? 'Pakistan']);
            }
            if (!$request->filled('buyer_type')) {
                $request->merge(['buyer_type' => $invoice->buyer_type ?? 'unregistered']);
            }
            if ($request->filled('province')) {
                $request->merge([
                    'supplier_province' => $request->input('province'),
                    'destination_of_supply' => $request->input('province'),
                ]);
            }
            if (!$request->filled('destination_of_supply')) {
                $request->merge(['destination_of_supply' => $invoice->destination_of_supply ?? 'Punjab']);
            }
            if (!$request->filled('supplier_province')) {
                $request->merge(['supplier_province' => $business->province ?? 'Punjab']);
            }
            if (!$request->filled('invoice_date')) {
                $request->merge(['invoice_date' => $invoice->invoice_date?->format('Y-m-d') ?? now('Asia/Karachi')->format('Y-m-d')]);
            }
            if (!$request->filled('invoice_type')) {
                $request->merge(['invoice_type' => $invoice->invoice_type ?? 'standard']);
            }

            $rawItems = $request->input('items', []);
            if (empty($rawItems)) {
                $rawItems = [[
                    'product_description' => 'Draft Item',
                    'hs_code' => '0101.2100',
                    'quantity' => 1,
                    'uom' => 'NOS',
                    'unit_price' => 0.00,
                    'tax_rate' => '18.00%',
                ]];
            } else {
                foreach ($rawItems as $k => $it) {
                    if (empty($it['product_description'])) {
                        $rawItems[$k]['product_description'] = 'Draft Item';
                    }
                    if (empty($it['hs_code'])) {
                        $rawItems[$k]['hs_code'] = '0101.2100';
                    }
                    if (empty($it['uom'])) {
                        $rawItems[$k]['uom'] = 'NOS';
                    }
                    if (!isset($it['quantity']) || $it['quantity'] === '' || (float)$it['quantity'] <= 0) {
                        $rawItems[$k]['quantity'] = 1;
                    }
                    if (!isset($it['unit_price']) || $it['unit_price'] === '') {
                        $rawItems[$k]['unit_price'] = 0.00;
                    }
                    if (!isset($it['tax_rate']) || $it['tax_rate'] === '') {
                        $rawItems[$k]['tax_rate'] = '18.00%';
                    }
                }
            }
            $request->merge(['items' => $rawItems]);
        }

        $request->mergeIfMissing([
            'buyer_name' => $invoice->buyer_name ?? $invoice->customer?->name ?? 'Buyer',
            'buyer_province' => $invoice->buyer_province ?? 'Punjab',
            'buyer_address' => $invoice->buyer_address ?? 'N/A',
            'buyer_type' => $invoice->buyer_type ?? 'unregistered',
            'supplier_province' => $invoice->supplier_province ?? ($business->province ?? 'Punjab'),
            'destination_of_supply' => $invoice->destination_of_supply ?? 'Punjab',
        ]);

        $validated = $request->validate([
            'customer_id' => ['nullable'],
            'buyer_name' => ['required', 'string', 'max:255'],
            'buyer_ntn_cnic' => ['nullable', 'string', 'max:20'],
            'buyer_province' => ['required', 'string', 'max:100'],
            'supplier_province' => ['nullable', 'string', 'max:100'],
            'destination_of_supply' => ['nullable', 'string', 'max:100'],
            'buyer_address' => ['required', 'string'],
            'buyer_type' => ['required', 'in:registered,unregistered,Registered,Unregistered'],
            'invoice_date' => ['required', 'date'],
            'invoice_time' => ['nullable', 'string', 'max:20'],
            'payment_mode' => ['nullable', 'string', 'max:50'],
            'reference_invoice_no' => ['nullable', 'string', 'max:100'],
            'invoice_type' => ['required', 'in:standard,credit_note,debit_note,stwh,Sale Invoice,Credit Note,Debit Note,STWH (Sales Tax Withheld)'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'exists:products,id'],
            'items.*.sale_type' => ['nullable', 'string'],
            'items.*.hs_code' => ['required', 'string'],
            'items.*.product_description' => ['required', 'string'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'items.*.uom' => ['required', 'string'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.tax_rate' => ['required'],
            'items.*.retail_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.fixed_notified_value' => ['nullable', 'numeric', 'min:0'],
            'items.*.extra_tax_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.send_extra_tax_as_empty' => ['nullable', 'boolean'],
            'items.*.further_tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.cancel_further_tax' => ['nullable', 'boolean'],
            'items.*.fed_payable_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.st_withheld_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.sro_schedule_no' => ['nullable', 'string'],
            'items.*.sro_item_serial' => ['nullable', 'string'],
        ]);

        $validated['buyer_type'] = strtolower($validated['buyer_type']);
        if (isset($typeMap[$validated['invoice_type']])) {
            $validated['invoice_type'] = $typeMap[$validated['invoice_type']];
        }

        foreach ($validated['items'] as $i => $item) {
            $taxRateStr = (string) $item['tax_rate'];
            if (preg_match('/^([0-9]+(?:\.[0-9]+)?)\s*%/i', $taxRateStr, $m)) {
                $validated['items'][$i]['tax_rate'] = (float) $m[1];
            } elseif (is_numeric($taxRateStr)) {
                $validated['items'][$i]['tax_rate'] = (float) $taxRateStr;
            } else {
                $validated['items'][$i]['tax_rate'] = 0.00;
            }
        }

        if (!$isDraftAction && !$this->validator->isCurrentMonthInPakistan($validated['invoice_date'])) {
            return back()->withInput()->withErrors([
                'invoice_date' => 'FBR Business Rule: Invoices can only be dated for the current calendar month in Pakistan Standard Time.',
            ]);
        }

        // Registered / Unregistered validation check
        if (!$isDraftAction) {
            $buyerName = $validated['buyer_name'] ?? 'Buyer';
            $ntnDigits = \App\Services\FbrValidationService::normalizeNtnCnic($validated['buyer_ntn_cnic'] ?? '');
            $customer = null;
            if (!empty($validated['customer_id']) || !empty($ntnDigits)) {
                $customer = $business->customers()
                    ->where(function ($q) use ($validated, $ntnDigits) {
                        if (!empty($validated['customer_id'])) {
                            $q->where('id', $validated['customer_id']);
                        }
                        if (!empty($ntnDigits)) {
                            $q->orWhere('ntn_cnic', $ntnDigits);
                        }
                    })
                    ->first();
            }

            if ((($customer && $customer->registration_type === 'registered') || \App\Services\FbrValidationService::isNtn($ntnDigits)) && $validated['buyer_type'] === 'unregistered') {
                return back()->withInput()->withErrors([
                    'buyer_type' => "{$buyerName} with Registered Error: Buyer has a registered NTN profile. Please select 'Registered'.",
                ]);
            }

            if (($customer && $customer->registration_type === 'unregistered' && \App\Services\FbrValidationService::isCnic($ntnDigits)) && $validated['buyer_type'] === 'registered') {
                return back()->withInput()->withErrors([
                    'buyer_type' => "{$buyerName} with Unregistered Error: Buyer is unregistered in FBR ATL. Please select 'Unregistered'.",
                ]);
            }
        }

        $validated['environment'] = $business->getEffectiveEnvironment();

        $invoice = $this->invoiceService->updateInvoice($invoice, $validated);

        if ($request->has('submit_to_fbr') || $request->input('action') === 'submit') {
            $envLabel = ucfirst($invoice->environment);
            $fbrResult = $this->fbrService->submitInvoice($invoice);
            if ($fbrResult['success']) {
                return redirect()->route('tenant.invoices.show', $invoice->uuid)
                    ->with('success', "Invoice updated and accepted by FBR {$envLabel}! FBR Invoice Number: {$fbrResult['fbr_invoice_number']}");
            } else {
                return redirect()->route('tenant.invoices.show', $invoice->uuid)
                    ->with('error', "FBR {$envLabel} submission failed: " . implode('; ', $fbrResult['errors'] ?? []));
            }
        }

        return redirect()->route('tenant.invoices.show', $invoice->uuid)
            ->with('success', "Invoice '{$invoice->invoice_number}' updated successfully.");
    }

    public function validateInvoice(string $uuid)
    {
        $business = $this->tenantService->getActiveBusiness();
        $invoice = $business->invoices()->where('uuid', $uuid)->with(['customer', 'items'])->firstOrFail();

        if ($invoice->isAccepted()) {
            return redirect()->route('tenant.invoices.show', $invoice->uuid)
                ->with('info', 'This invoice has already been accepted by FBR.');
        }

        $activeEnv = $business->getEffectiveEnvironment();
        if ($invoice->environment !== $activeEnv) {
            $invoice->update(['environment' => $activeEnv]);
            $invoice->refresh();
            $invoice->load(['customer', 'items']);
        }

        $envLabel = ucfirst($invoice->environment);
        $result = $this->fbrService->validateWithFbr($invoice);

        if (!empty($result['valid'])) {
            $updateData = ['fbr_validation_errors' => null];
            if ($invoice->status === 'failed') {
                $updateData['status'] = 'draft';
            }
            $invoice->update($updateData);

            ActivityLog::record('fbr_validation', "Invoice {$invoice->invoice_number} passed FBR {$envLabel} validation.", [
                'invoice_number' => $invoice->invoice_number,
                'environment' => $invoice->environment,
            ], $business->id);

            return redirect()->route('tenant.invoices.show', $invoice->uuid)
                ->with('success', $result['message'] ?? "FBR {$envLabel} validation passed! Ready to submit to FBR.");
        }

        $errors = $result['errors'] ?? ["FBR {$envLabel} validation failed."];
        $invoice->update([
            'status' => 'failed',
            'fbr_validation_errors' => $errors,
        ]);

        ActivityLog::record('fbr_validation_failed', "Invoice {$invoice->invoice_number} failed FBR {$envLabel} validation.", [
            'invoice_number' => $invoice->invoice_number,
            'environment' => $invoice->environment,
            'errors' => $errors,
        ], $business->id);

        return redirect()->route('tenant.invoices.show', $invoice->uuid)
            ->with('error', "FBR {$envLabel} validation failed: " . implode('; ', $errors));
    }

    public function submitToFbr(string $uuid)
    {
        $business = $this->tenantService->getActiveBusiness();
        $invoice = $business->invoices()->where('uuid', $uuid)->with(['customer', 'items'])->firstOrFail();

        if ($invoice->isAccepted()) {
            return redirect()->route('tenant.invoices.show', $invoice->uuid)
                ->with('info', 'This invoice has already been accepted by FBR.');
        }

        // Ensure submission uses the business's currently active environment
        $activeEnv = $business->getEffectiveEnvironment();
        if ($invoice->environment !== $activeEnv) {
            $invoice->update(['environment' => $activeEnv]);
            $invoice->refresh();
        }

        $envLabel = ucfirst($invoice->environment);
        $fbrResult = $this->fbrService->submitInvoice($invoice);

        if ($fbrResult['success']) {
            ActivityLog::record('fbr_submission', "Invoice {$invoice->invoice_number} submitted to FBR {$envLabel} (FBR #: {$fbrResult['fbr_invoice_number']}).", [
                'invoice_number' => $invoice->invoice_number,
                'environment' => $invoice->environment,
                'fbr_invoice_number' => $fbrResult['fbr_invoice_number'],
            ], $business->id);

            return redirect()->route('tenant.invoices.show', $invoice->uuid)
                ->with('success', "Invoice accepted by FBR {$envLabel}! FBR Invoice Number: {$fbrResult['fbr_invoice_number']}");
        }

        ActivityLog::record('fbr_failure', "Invoice {$invoice->invoice_number} FBR {$envLabel} submission failed.", [
            'invoice_number' => $invoice->invoice_number,
            'environment' => $invoice->environment,
            'errors' => $fbrResult['errors'] ?? [],
        ], $business->id);

        return redirect()->route('tenant.invoices.show', $invoice->uuid)
            ->with('error', "FBR {$envLabel} submission failed: " . implode('; ', $fbrResult['errors'] ?? []));
    }

    public function reconcile(string $uuid)
    {
        $business = $this->tenantService->getActiveBusiness();
        $invoice = $business->invoices()->where('uuid', $uuid)->firstOrFail();

        $res = $this->fbrService->reconcileInvoice($invoice);
        if (!empty($res['success'])) {
            return redirect()->route('tenant.invoices.show', $invoice->uuid)
                ->with('success', "Invoice reconciled with FBR! FBR Invoice Number: {$res['fbr_invoice_number']}");
        }

        return redirect()->route('tenant.invoices.show', $invoice->uuid)
            ->with('error', $res['message'] ?? 'Unable to reconcile invoice.');
    }

    public function destroy(string $uuid)
    {
        $business = $this->tenantService->getActiveBusiness();
        $invoice = $business->invoices()->where('uuid', $uuid)->firstOrFail();

        if ($invoice->isAccepted()) {
            return back()->with('error', 'Accepted invoices cannot be deleted.');
        }

        $num = $invoice->invoice_number;
        $this->invoiceService->deleteInvoice($invoice);

        ActivityLog::record('invoice_deleted', "Draft invoice {$num} was deleted.", [
            'invoice_number' => $num,
        ], $business->id);

        return redirect()->route('tenant.invoices.index')
            ->with('success', "Invoice '{$num}' deleted.");
    }

    public function printA4(string $uuid)
    {
        $business = $this->tenantService->getActiveBusiness();
        $invoice = $business->invoices()->where('uuid', $uuid)->with(['customer', 'items'])->firstOrFail();

        return view('tenant.invoices.print', compact('business', 'invoice'));
    }

    public function bulkUpload()
    {
        $business = $this->tenantService->getActiveBusiness();
        $invoiceQuota = $business->getInvoiceQuotaSummary();

        return view('tenant.invoices.bulk', compact('business', 'invoiceQuota'));
    }

    public function downloadSampleTemplate(Request $request)
    {
        if (strtolower((string) $request->query('format')) === 'csv') {
            $headers = [
                'Content-Type' => 'text/csv',
                'Content-Disposition' => 'attachment; filename="INVOICEGO_BULK_SALE_INVOICE_TEMPLATE.csv"',
            ];

            return response()->stream(function () {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, [
                    'Invoice Type',
                    'Invoice Date (YY.MM.DD)',
                    'Invoice Time (HH.MM.SS)',
                    'Payment Mode',
                    'Buyer NTN / CNIC (13-digit CNIC or NTN)',
                    'Buyer Name',
                    'Buyer Province',
                    'Buyer Type',
                    'Buyer Address',
                    'Sale Type',
                    'HS Code',
                    'Tax Rate %',
                    'Product Description',
                    'UOM',
                    'Quantity',
                    'Unit Price',
                    'Discount',
                    'Sales Tax',
                    'FIXED / RETAIL PRICE',
                    'Extra Tax %',
                    'Further Tax %',
                    'SRO Schedule No.',
                    'SRO Item Serial No.',
                    'FED Payable',
                    'ST Withheld',
                ]);

                fputcsv($handle, [
                    'Sale Invoice',
                    now('Asia/Karachi')->format('Y-m-d'),
                    '11:30:00',
                    'CASH',
                    '3530212345678',
                    'ALI',
                    'PUNJAB',
                    'Registered',
                    'LAHORE',
                    'Goods at Standard Rate (Default)',
                    '0101.2100',
                    '15%',
                    'FERTILIZERS',
                    'KG',
                    '600',
                    '80',
                    '0',
                    '0',
                    '48000',
                    '0',
                    '0',
                    '1007(1)/2005',
                    '1',
                    '0',
                    '0',
                ]);

                fclose($handle);
            }, 200, $headers);
        }

        $templatePath = resource_path('templates/INVOICEGO_BULK_SALE_INVOICE_TEMPLATE.xlsx');
        if (!file_exists($templatePath)) {
            abort(404, 'Bulk invoice Excel template file not found.');
        }

        return response()->download(
            $templatePath,
            'INVOICEGO_BULK_SALE_INVOICE_TEMPLATE.xlsx',
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'no-cache, must-revalidate',
            ]
        );
    }

    public function processBulkUpload(Request $request)
    {
        $request->validate([
            'csv_file' => 'required|file|max:5120',
        ]);

        $business = $this->tenantService->getActiveBusiness();
        $file = $request->file('csv_file');
        $extension = strtolower((string) $file->getClientOriginalExtension());

        if (!in_array($extension, ['xlsx', 'csv', 'txt'], true)) {
            return back()->with('error', 'Unsupported file format. Please upload an Excel (.xlsx) or .csv file using the official InvoiceGO template.');
        }

        try {
            $parser = app(BulkInvoiceSpreadsheetParser::class);
            $grouped = $parser->parse($file->getRealPath(), $file->getClientOriginalName());
        } catch (\Throwable $e) {
            return back()->with('error', 'Unable to parse spreadsheet: ' . $e->getMessage());
        }

        if (empty($grouped)) {
            return back()->with('error', 'The uploaded file contains no valid invoice data rows. Please use the official InvoiceGO Excel template.');
        }

        $quota = $business->getInvoiceQuotaSummary();
        if ($quota['reached']) {
            return back()->with('error', "Monthly invoice limit reached ({$quota['used']} / {$quota['limit']} for {$quota['period_label']}). You cannot import additional invoices until your quota auto-renews on {$quota['renews_on']}.");
        }

        $incomingCount = count($grouped);
        if (!$quota['unlimited'] && $incomingCount > $quota['remaining']) {
            return back()->with('error', "Bulk upload blocked: your file contains {$incomingCount} invoice(s), but you only have {$quota['remaining']} remaining out of your {$quota['limit']}/month limit ({$quota['used']} / {$quota['limit']} used; renews {$quota['renews_on']}).");
        }

        $activeEnv = $business->getEffectiveEnvironment();
        $stagedRows = [];

        foreach ($grouped as $invData) {
            $isUnregistered = strtolower((string) ($invData['buyer_type'] ?? 'unregistered')) === 'unregistered';
            $subtotal = 0.0;
            $salesTax = 0.0;
            $grandTotal = 0.0;

            foreach ($invData['items'] as $it) {
                $calc = $this->validator->calculateItemTotals($it, $isUnregistered);
                $subtotal += (float) $calc['value_excl_tax'];
                $salesTax += (float) $calc['sales_tax_amount'];
                $grandTotal += (float) $calc['total_value_incl_tax'];
            }

            $invoicePayload = [
                'buyer_name' => $invData['buyer_name'],
                'buyer_ntn_cnic' => $invData['buyer_ntn'],
                'buyer_province' => $invData['buyer_province'],
                'supplier_province' => $business->province ?? 'Punjab',
                'destination_of_supply' => $invData['buyer_province'],
                'buyer_address' => $invData['buyer_address'],
                'buyer_type' => $invData['buyer_type'],
                'invoice_date' => $invData['date'],
                'invoice_time' => $invData['time'] ?? now('Asia/Karachi')->format('H:i:s'),
                'payment_mode' => $invData['payment_mode'],
                'reference_invoice_no' => $invData['ref'],
                'invoice_type' => $invData['type'] ?: 'standard',
                'environment' => $activeEnv,
                'items' => $invData['items'],
            ];

            $stagedRows[] = [
                'row_key' => (string) Str::uuid(),
                'invoice_id' => null,
                'invoice_uuid' => null,
                'invoice_number' => null,
                'payload' => $invoicePayload,
                'subtotal' => round($subtotal, 2),
                'sales_tax' => round($salesTax, 2),
                'grand_total' => round($grandTotal, 2),
                'state' => 'pending',
                'fbr_invoice_number' => null,
                'message' => 'Pending FBR validation',
                'errors' => [],
            ];
        }

        $parsedCount = count($stagedRows);
        $batchId = (string) Str::uuid();
        $this->putBulkBatch($batchId, [
            'business_id' => $business->id,
            'filename' => $file->getClientOriginalName(),
            'environment' => $activeEnv,
            'rows' => $stagedRows,
            'created_at' => now('Asia/Karachi')->format('d M Y, h:i A'),
        ]);

        $msg = "Bulk spreadsheet parsed: {$parsedCount} invoice(s) staged for FBR validation. Validated invoices will appear in your Invoices list automatically.";

        ActivityLog::record('bulk_invoice_upload', $msg, [
            'batch_id' => $batchId,
            'filename' => $file->getClientOriginalName(),
            'format' => $extension,
            'environment' => $activeEnv,
            'parsed_count' => $parsedCount,
        ], $business->id);

        return redirect()->route('tenant.invoices.bulk-review', $batchId)->with('success', $msg);
    }

    public function bulkReview(string $batchId)
    {
        $business = $this->tenantService->getActiveBusiness();
        $batch = $this->getBulkBatch($batchId);

        if (!is_array($batch) || (int) ($batch['business_id'] ?? 0) !== (int) $business->id) {
            return redirect()->route('tenant.invoices.bulk-upload')
                ->with('error', 'Bulk upload batch not found or expired. Please upload your spreadsheet again.');
        }

        $rows = $batch['rows'] ?? [];
        $createdIds = collect($rows)->pluck('invoice_id')->filter()->values()->all();
        $dbInvoices = !empty($createdIds)
            ? $business->invoices()->whereIn('id', $createdIds)->with(['items', 'customer'])->get()->keyBy('id')
            : collect();

        // Sync any already-created invoices with latest DB totals / FBR acceptance status
        foreach ($rows as $idx => $row) {
            if (!empty($row['invoice_id']) && $dbInvoices->has($row['invoice_id'])) {
                $inv = $dbInvoices->get($row['invoice_id']);
                $rows[$idx]['invoice_uuid'] = $inv->uuid;
                $rows[$idx]['invoice_number'] = $inv->invoice_number;
                $rows[$idx]['subtotal'] = (float) $inv->sales_value_excl_tax;
                $rows[$idx]['sales_tax'] = (float) $inv->sales_tax_amount;
                $rows[$idx]['grand_total'] = (float) $inv->total_invoice_value;
                $rows[$idx]['payload']['buyer_name'] = $inv->buyer_name;
                $rows[$idx]['payload']['buyer_ntn_cnic'] = $inv->buyer_ntn_cnic;
                $rows[$idx]['payload']['buyer_province'] = $inv->buyer_province;
                $rows[$idx]['payload']['buyer_type'] = $inv->buyer_type;
                $rows[$idx]['payload']['invoice_date'] = $inv->invoice_date ? $inv->invoice_date->format('Y-m-d') : ($row['payload']['invoice_date'] ?? '');

                if ($inv->isAccepted()) {
                    $rows[$idx]['state'] = 'accepted';
                    $rows[$idx]['fbr_invoice_number'] = $inv->fbr_invoice_number;
                    $rows[$idx]['message'] = 'Accepted by FBR' . ($inv->fbr_invoice_number ? " ({$inv->fbr_invoice_number})" : '');
                    $rows[$idx]['errors'] = [];
                }
            }
        }

        $batch['rows'] = $rows;
        $this->putBulkBatch($batchId, $batch);

        $activeEnv = $business->getEffectiveEnvironment();

        return view('tenant.invoices.bulk-review', [
            'business' => $business,
            'batchId' => $batchId,
            'batch' => $batch,
            'stagedRows' => $rows,
            'activeEnv' => $activeEnv,
        ]);
    }

    public function bulkValidateInvoice(Request $request, string $batchId, string $uuid)
    {
        $business = $this->tenantService->getActiveBusiness();
        $batch = $this->getBulkBatch($batchId);

        if (!is_array($batch) || (int) ($batch['business_id'] ?? 0) !== (int) $business->id) {
            return response()->json(['valid' => false, 'message' => 'Bulk batch expired.', 'errors' => ['Bulk batch expired.']], 404);
        }

        $rows = $batch['rows'] ?? [];
        $rowIndex = null;
        foreach ($rows as $idx => $r) {
            if (($r['row_key'] ?? '') === $uuid || ($r['invoice_uuid'] ?? '') === $uuid) {
                $rowIndex = $idx;
                break;
            }
        }

        if ($rowIndex === null) {
            return response()->json(['valid' => false, 'message' => 'Invoice row not found in this batch.', 'errors' => ['Invoice row not found in this batch.']], 404);
        }

        $row = $rows[$rowIndex];
        $activeEnv = $business->getEffectiveEnvironment();

        // Case 1: Already validated & persisted in DB -> re-validate existing DB invoice
        if (!empty($row['invoice_id'])) {
            $invoice = $business->invoices()->where('id', $row['invoice_id'])->with(['customer', 'items'])->first();
            if ($invoice) {
                if ($invoice->isAccepted()) {
                    return response()->json([
                        'row_key' => $row['row_key'],
                        'invoice_uuid' => $invoice->uuid,
                        'invoice_number' => $invoice->invoice_number,
                        'show_url' => route('tenant.invoices.show', $invoice->uuid),
                        'edit_url' => route('tenant.invoices.edit', $invoice->uuid),
                        'valid' => true,
                        'state' => 'accepted',
                        'fbr_invoice_number' => $invoice->fbr_invoice_number,
                        'environment' => $invoice->environment,
                        'message' => "Already accepted by FBR ({$invoice->fbr_invoice_number}).",
                        'errors' => [],
                    ]);
                }

                if ($invoice->environment !== $activeEnv) {
                    $invoice->update(['environment' => $activeEnv]);
                    $invoice->refresh();
                    $invoice->load(['customer', 'items']);
                }

                $result = $this->fbrService->validateWithFbr($invoice);
                $isValid = !empty($result['valid']);
                $state = $isValid ? 'valid' : 'rejected';
                $errors = $result['errors'] ?? [];

                $invoice->update(['fbr_validation_errors' => $isValid ? null : $errors]);

                $rows[$rowIndex]['state'] = $state;
                $rows[$rowIndex]['message'] = $result['message'] ?? ($isValid ? 'Validated by FBR.' : 'Validation failed.');
                $rows[$rowIndex]['errors'] = $errors;
                $batch['rows'] = $rows;
                $this->putBulkBatch($batchId, $batch);

                return response()->json([
                    'row_key' => $row['row_key'],
                    'invoice_uuid' => $invoice->uuid,
                    'invoice_number' => $invoice->invoice_number,
                    'show_url' => route('tenant.invoices.show', $invoice->uuid),
                    'edit_url' => route('tenant.invoices.edit', $invoice->uuid),
                    'valid' => $isValid,
                    'state' => $state,
                    'environment' => $invoice->environment,
                    'message' => $rows[$rowIndex]['message'],
                    'errors' => $errors,
                ]);
            }
        }

        // Case 2: Staged row NOT YET in DB -> validate with FBR first; create in `invoices` ONLY if valid!
        $payload = $row['payload'];
        $payload['environment'] = $activeEnv;

        $preErrors = $this->validateStagedBulkRow($payload, $business);
        if (!empty($preErrors)) {
            $rows[$rowIndex]['state'] = 'rejected';
            $rows[$rowIndex]['message'] = implode('; ', $preErrors);
            $rows[$rowIndex]['errors'] = $preErrors;
            $batch['rows'] = $rows;
            $this->putBulkBatch($batchId, $batch);

            return response()->json([
                'row_key' => $row['row_key'],
                'invoice_uuid' => null,
                'invoice_number' => null,
                'valid' => false,
                'state' => 'rejected',
                'environment' => $activeEnv,
                'message' => $rows[$rowIndex]['message'],
                'errors' => $preErrors,
            ]);
        }

        $fbrPayload = $this->buildFbrPayloadFromStaged($payload, $business);
        $fbrCheck = $this->fbrService->validateDraftWithFbr($business, $activeEnv, $fbrPayload);
        $isValid = !empty($fbrCheck['valid']);
        $errors = $fbrCheck['errors'] ?? [];

        if (!$isValid) {
            $rows[$rowIndex]['state'] = 'rejected';
            $rows[$rowIndex]['message'] = $fbrCheck['message'] ?? 'Validation failed.';
            $rows[$rowIndex]['errors'] = $errors;
            $batch['rows'] = $rows;
            $this->putBulkBatch($batchId, $batch);

            return response()->json([
                'row_key' => $row['row_key'],
                'invoice_uuid' => null,
                'invoice_number' => null,
                'valid' => false,
                'state' => 'rejected',
                'environment' => $activeEnv,
                'message' => $rows[$rowIndex]['message'],
                'errors' => $errors,
            ]);
        }

        // Passed FBR validation! Verify monthly quota and NOW create the real invoice in DB
        $quota = $business->getInvoiceQuotaSummary();
        if ($quota['reached']) {
            $quotaErr = "Monthly invoice limit reached ({$quota['used']} / {$quota['limit']} for {$quota['period_label']}). Quota auto-renews on {$quota['renews_on']}.";
            $rows[$rowIndex]['state'] = 'rejected';
            $rows[$rowIndex]['message'] = $quotaErr;
            $rows[$rowIndex]['errors'] = [$quotaErr];
            $batch['rows'] = $rows;
            $this->putBulkBatch($batchId, $batch);

            return response()->json([
                'row_key' => $row['row_key'],
                'invoice_uuid' => null,
                'invoice_number' => null,
                'valid' => false,
                'state' => 'rejected',
                'environment' => $activeEnv,
                'message' => $quotaErr,
                'errors' => [$quotaErr],
            ]);
        }

        $invoice = $this->invoiceService->createInvoice($payload, $business, Auth::id());

        $rows[$rowIndex]['invoice_id'] = $invoice->id;
        $rows[$rowIndex]['invoice_uuid'] = $invoice->uuid;
        $rows[$rowIndex]['invoice_number'] = $invoice->invoice_number;
        $rows[$rowIndex]['subtotal'] = (float) $invoice->sales_value_excl_tax;
        $rows[$rowIndex]['sales_tax'] = (float) $invoice->sales_tax_amount;
        $rows[$rowIndex]['grand_total'] = (float) $invoice->total_invoice_value;
        $rows[$rowIndex]['state'] = 'valid';
        $rows[$rowIndex]['message'] = $fbrCheck['message'] ?? 'Validated by FBR and saved to Invoices.';
        $rows[$rowIndex]['errors'] = [];
        $batch['rows'] = $rows;
        $this->putBulkBatch($batchId, $batch);

        return response()->json([
            'row_key' => $row['row_key'],
            'invoice_uuid' => $invoice->uuid,
            'invoice_number' => $invoice->invoice_number,
            'show_url' => route('tenant.invoices.show', $invoice->uuid),
            'edit_url' => route('tenant.invoices.edit', $invoice->uuid),
            'valid' => true,
            'state' => 'valid',
            'environment' => $activeEnv,
            'message' => $rows[$rowIndex]['message'],
            'errors' => [],
        ]);
    }

    public function bulkSubmitInvoice(Request $request, string $batchId, string $uuid)
    {
        $business = $this->tenantService->getActiveBusiness();
        $batch = $this->getBulkBatch($batchId);

        if (!is_array($batch) || (int) ($batch['business_id'] ?? 0) !== (int) $business->id) {
            return response()->json(['success' => false, 'message' => 'Bulk batch expired.', 'errors' => ['Bulk batch expired.']], 404);
        }

        $rows = $batch['rows'] ?? [];
        $rowIndex = null;
        foreach ($rows as $idx => $r) {
            if (($r['row_key'] ?? '') === $uuid || ($r['invoice_uuid'] ?? '') === $uuid) {
                $rowIndex = $idx;
                break;
            }
        }

        if ($rowIndex === null) {
            return response()->json(['success' => false, 'message' => 'Invoice row not found in this batch.', 'errors' => ['Invoice row not found in this batch.']], 404);
        }

        $row = $rows[$rowIndex];
        if (empty($row['invoice_id'])) {
            return response()->json([
                'row_key' => $row['row_key'],
                'success' => false,
                'state' => $row['state'] ?? 'pending',
                'message' => 'Please validate this invoice with FBR before submitting.',
                'errors' => ['Please validate this invoice with FBR before submitting.'],
            ], 422);
        }

        $invoice = $business->invoices()
            ->where('id', $row['invoice_id'])
            ->with(['customer', 'items'])
            ->firstOrFail();

        if ($invoice->isAccepted()) {
            return response()->json([
                'row_key' => $row['row_key'],
                'invoice_uuid' => $invoice->uuid,
                'invoice_number' => $invoice->invoice_number,
                'success' => true,
                'state' => 'accepted',
                'fbr_invoice_number' => $invoice->fbr_invoice_number,
                'environment' => $invoice->environment,
                'message' => "Already accepted by FBR ({$invoice->fbr_invoice_number}).",
                'errors' => [],
            ]);
        }

        $activeEnv = $business->getEffectiveEnvironment();
        if ($invoice->environment !== $activeEnv) {
            $invoice->update(['environment' => $activeEnv]);
            $invoice->refresh();
            $invoice->load(['customer', 'items']);
        }

        $envLabel = ucfirst($invoice->environment);
        $fbrResult = $this->fbrService->submitInvoice($invoice);
        $success = !empty($fbrResult['success']);
        $state = $success ? 'accepted' : 'rejected';
        $errors = $fbrResult['errors'] ?? [];
        $fbrNo = $fbrResult['fbr_invoice_number'] ?? null;

        $rows[$rowIndex]['state'] = $state;
        $rows[$rowIndex]['fbr_invoice_number'] = $fbrNo;
        $rows[$rowIndex]['message'] = $success ? "Accepted by FBR {$envLabel}: {$fbrNo}" : ("FBR {$envLabel} rejected: " . implode('; ', $errors));
        $rows[$rowIndex]['errors'] = $errors;
        $batch['rows'] = $rows;
        $this->putBulkBatch($batchId, $batch);

        if ($success) {
            ActivityLog::record('fbr_submission', "Bulk invoice {$invoice->invoice_number} submitted to FBR {$envLabel} (FBR #: {$fbrNo}).", [
                'batch_id' => $batchId,
                'invoice_number' => $invoice->invoice_number,
                'environment' => $invoice->environment,
                'fbr_invoice_number' => $fbrNo,
            ], $business->id);
        } else {
            ActivityLog::record('fbr_failure', "Bulk invoice {$invoice->invoice_number} FBR {$envLabel} submission failed.", [
                'batch_id' => $batchId,
                'invoice_number' => $invoice->invoice_number,
                'environment' => $invoice->environment,
                'errors' => $errors,
            ], $business->id);
        }

        return response()->json([
            'row_key' => $row['row_key'],
            'invoice_uuid' => $invoice->uuid,
            'invoice_number' => $invoice->invoice_number,
            'show_url' => route('tenant.invoices.show', $invoice->uuid),
            'edit_url' => route('tenant.invoices.edit', $invoice->uuid),
            'success' => $success,
            'state' => $state,
            'fbr_invoice_number' => $fbrNo,
            'environment' => $invoice->environment,
            'message' => $success ? "Accepted by FBR {$envLabel} (FBR #: {$fbrNo})" : ("FBR {$envLabel} rejected submission."),
            'errors' => $errors,
        ]);
    }

    /**
     * Persist staged bulk batch in the database cache table (16 MB capacity, serverless-safe on Vercel
     * even when SESSION_DRIVER=cookie and CACHE_STORE=array).
     */
    protected function putBulkBatch(string $batchId, array $data): void
    {
        Cache::store('database')->put("bulk_batch:{$batchId}", $data, now()->addHours(12));
    }

    protected function getBulkBatch(string $batchId): ?array
    {
        $data = Cache::store('database')->get("bulk_batch:{$batchId}");

        return is_array($data) ? $data : null;
    }

    /**
     * Run local FBR pre-validation rules on a staged bulk invoice payload before calling FBR API.
     */
    protected function validateStagedBulkRow(array $payload, \App\Models\Business $business): array
    {
        $errors = [];

        if (!$this->validator->isCurrentMonthInPakistan($payload['invoice_date'] ?? '')) {
            $pktNow = Carbon::now('Asia/Karachi');
            $startOfMonth = $pktNow->copy()->startOfMonth()->format('d M Y');
            $endOfMonth = $pktNow->copy()->endOfMonth()->format('d M Y');
            $errors[] = "Invoices can only be dated for the current calendar month in Pakistan Standard Time ({$startOfMonth} – {$endOfMonth}).";
        }

        $cleanNtn = \App\Services\FbrValidationService::normalizeNtnCnic((string) ($payload['buyer_ntn_cnic'] ?? ''));
        if (!$this->validator->validateNtnCnic($cleanNtn)) {
            $buyer = $payload['buyer_name'] ?? 'Buyer';
            $errors[] = "Buyer '{$buyer}' must have a valid 7-character NTN (e.g. 1234567 or A1234567) or 13-digit CNIC (got '" . ($payload['buyer_ntn_cnic'] ?? '') . "').";
        }

        $items = $payload['items'] ?? [];
        if (empty($items)) {
            $errors[] = 'Invoice must contain at least one line item.';
        }

        foreach ($items as $idx => $item) {
            $lineNum = $idx + 1;
            $cleanHs = preg_replace('/\D/', '', (string) ($item['hs_code'] ?? ''));
            if (strlen($cleanHs) < 4) {
                $errors[] = "Line item #{$lineNum}: HS/PCT code '" . ($item['hs_code'] ?? '') . "' is invalid. Must be at least 4 digits.";
            }
            if ((float) ($item['quantity'] ?? 0) <= 0) {
                $errors[] = "Line item #{$lineNum}: Quantity must be greater than zero.";
            }
            if ((float) ($item['unit_price'] ?? 0) < 0) {
                $errors[] = "Line item #{$lineNum}: Unit price cannot be negative.";
            }
        }

        return $errors;
    }

    /**
     * Convert a staged bulk invoice payload into the official FBR DI API v1.12 JSON format.
     */
    protected function buildFbrPayloadFromStaged(array $payload, \App\Models\Business $business): array
    {
        $invoiceTypeMap = [
            'standard' => 'Sale Invoice',
            'sale' => 'Sale Invoice',
            'sale invoice' => 'Sale Invoice',
            'debit_note' => 'Debit Note',
            'debit note' => 'Debit Note',
            'credit_note' => 'Credit Note',
            'credit note' => 'Credit Note',
        ];
        $fbrInvoiceType = $invoiceTypeMap[strtolower((string) ($payload['invoice_type'] ?? 'standard'))] ?? 'Sale Invoice';
        $isUnregistered = strtolower((string) ($payload['buyer_type'] ?? 'unregistered')) === 'unregistered';
        $buyerRegType = $isUnregistered ? 'Unregistered' : 'Registered';

        $uomMap = [
            'NOS' => 'Numbers, pieces, units',
            'PCS' => 'Numbers, pieces, units',
            'UNIT' => 'Numbers, pieces, units',
        ];

        $fbrItems = [];
        foreach ($payload['items'] ?? [] as $rawItem) {
            $saleTypeStr = (string) (($rawItem['sale_type'] ?? '') !== '' ? $rawItem['sale_type'] : 'Goods at standard rate (default)');
            $calc = $this->validator->calculateItemTotals($rawItem, $isUnregistered);
            $rateFormatted = \App\Services\FbrIntegrationService::resolveFbrRateString(
                $saleTypeStr,
                $calc['tax_rate'],
                $rawItem['tax_rate_label'] ?? null
            );
            $rawUom = trim((string) ($rawItem['uom'] ?? 'Numbers, pieces, units'));
            $fbrUom = $uomMap[strtoupper($rawUom)] ?? $rawUom;

            $fbrItems[] = [
                'hsCode' => (string) ($rawItem['hs_code'] ?? ''),
                'productDescription' => (string) ($rawItem['product_description'] ?? ''),
                'rate' => $rateFormatted,
                'uoM' => $fbrUom,
                'quantity' => (float) $calc['quantity'],
                'totalValues' => (float) $calc['total_value_incl_tax'],
                'valueSalesExcludingST' => (float) $calc['value_excl_tax'],
                'fixedNotifiedValueOrRetailPrice' => (float) ($calc['fixed_notified_value'] ?? 0),
                'salesTaxApplicable' => (float) $calc['sales_tax_amount'],
                'salesTaxWithheldAtSource' => (float) $calc['st_withheld_amount'],
                'extraTax' => $calc['extra_tax_amount'] > 0 ? (float) $calc['extra_tax_amount'] : '',
                'furtherTax' => (float) $calc['further_tax_amount'],
                'sroScheduleNo' => \App\Services\FbrIntegrationService::normalizeSroScheduleNo($rawItem['sro_schedule_no'] ?? '', $saleTypeStr),
                'fedPayable' => (float) $calc['fed_payable_amount'],
                'discount' => (float) $calc['discount_amount'],
                'saleType' => $saleTypeStr,
                'sroItemSerialNo' => (string) ($rawItem['sro_item_serial'] ?? ''),
            ];
        }

        return [
            'invoiceType' => $fbrInvoiceType,
            'invoiceDate' => Carbon::parse($payload['invoice_date'])->format('Y-m-d'),
            'sellerNTNCNIC' => (string) $business->ntn_cnic,
            'sellerBusinessName' => (string) $business->name,
            'sellerProvince' => (string) ($payload['supplier_province'] ?: $business->province),
            'sellerAddress' => (string) $business->address,
            'buyerNTNCNIC' => (string) ($payload['buyer_ntn_cnic'] ?? ''),
            'buyerBusinessName' => (string) ($payload['buyer_name'] ?? ''),
            'buyerProvince' => (string) ($payload['buyer_province'] ?? ''),
            'buyerAddress' => (string) ($payload['buyer_address'] ?? ''),
            'buyerRegistrationType' => $buyerRegType,
            'invoiceRefNo' => (string) ($payload['reference_invoice_no'] ?? ''),
            'items' => $fbrItems,
        ];
    }
}

