<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\HsCode;
use App\Models\Product;
use App\Services\Contracts\TenantServiceInterface;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function __construct(
        protected TenantServiceInterface $tenantService
    ) {}

    public function index(Request $request)
    {
        $business = $this->tenantService->getActiveBusiness();

        // Business-scoped KPI stats
        $baseQuery = $business->products();
        $totalProducts = (clone $baseQuery)->count();
        $fbrReadyCount = (clone $baseQuery)->where(function ($q) {
            $q->whereNotNull('hs_code')->where('hs_code', '!=', '')
              ->orWhereNotNull('hs_code_id');
        })->count();
        $avgUnitPrice = (float) ((clone $baseQuery)->avg('unit_price') ?? 0);
        $sroOrRetailCount = (clone $baseQuery)->where(function ($q) {
            $q->whereNotNull('sro_schedule_no')->where('sro_schedule_no', '!=', '')
              ->orWhere('retail_price', '>', 0);
        })->count();
        $avgTaxRate = (float) ((clone $baseQuery)->avg('default_tax_rate') ?? 18.0);

        $stats = [
            'total' => $totalProducts,
            'fbr_ready' => $fbrReadyCount,
            'avg_price' => $avgUnitPrice,
            'sro_or_retail' => $sroOrRetailCount,
            'avg_tax_rate' => $avgTaxRate,
        ];

        $query = $business->products()->with('hsCode');

        if ($search = trim((string) $request->get('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('sku', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%")
                  ->orWhere('hs_code', 'like', "%{$search}%")
                  ->orWhereHas('hsCode', function ($hq) use ($search) {
                      $hq->where('pct_code', 'like', "%{$search}%");
                  });
            });
        }

        if ($saleTypeFilter = $request->get('sale_type')) {
            $query->where('sale_type', $saleTypeFilter);
        }

        if ($request->filled('tax_rate')) {
            $query->where('default_tax_rate', (float) $request->get('tax_rate'));
        }

        $sort = $request->get('sort', 'newest');
        match ($sort) {
            'price_high' => $query->orderByDesc('unit_price'),
            'price_low' => $query->orderBy('unit_price'),
            'sku_asc' => $query->orderBy('sku'),
            default => $query->latest(),
        };

        $products = $query->paginate(15)->withQueryString();
        $hsCodes = HsCode::where('is_active', true)
            ->orderBy('pct_code')
            ->toBase()
            ->get(['pct_code', 'description']);

        $uomList = \App\Constants\FbrLookups::UOM_LIST;
        $saleTypes = array_combine(\App\Constants\FbrLookups::SALE_TYPES, \App\Constants\FbrLookups::SALE_TYPES);
        $sroList = array_merge(['' => 'None / Not Applicable'], array_combine(\App\Constants\FbrLookups::SRO_LIST, \App\Constants\FbrLookups::SRO_LIST));
        $taxRates = \App\Constants\FbrLookups::TAX_RATES;

        return view('tenant.products.index', compact('business', 'products', 'stats', 'hsCodes', 'uomList', 'saleTypes', 'sroList', 'taxRates'));
    }

    /**
     * Parse both numeric tax rates (e.g. 18.00, '18.00%') and FBR special tariff strings ('Exempt', 'DTRE', 'Rs.200').
     *
     * @return array{rate: float, label: string}
     */
    protected function parseTaxRateInput(mixed $rawInput): array
    {
        $raw = trim((string) ($rawInput ?? ''));
        if ($raw === '') {
            return ['rate' => 18.00, 'label' => '18.00%'];
        }

        if (preg_match('/^([0-9]+(?:\.[0-9]+)?)\s*%?$/', $raw, $m)) {
            $num = round(min(100.0, max(0.0, (float) $m[1])), 2);
            $label = str_ends_with($raw, '%') && in_array($raw, \App\Constants\FbrLookups::TAX_RATES, true)
                ? $raw
                : number_format($num, 2) . '%';

            return ['rate' => $num, 'label' => $label];
        }

        if (preg_match('/^([0-9]+(?:\.[0-9]+)?)\s*%/', $raw, $m)) {
            return ['rate' => round((float) $m[1], 2), 'label' => $raw];
        }

        return ['rate' => 0.00, 'label' => $raw];
    }

    public function create()
    {
        return redirect()->route('tenant.products.index');
    }

    public function store(Request $request)
    {
        $business = $this->tenantService->getActiveBusiness();

        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:100'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'description' => ['required', 'string'],
            'hs_code' => ['required', 'string', 'max:20'],
            'uom' => ['required', 'string', 'max:30'],
            'sale_type' => ['required', 'string', 'max:100'],
            'default_tax_rate' => ['nullable', 'max:80'],
            'sro_schedule_no' => ['nullable', 'string', 'max:100'],
            'sro_item_serial' => ['nullable', 'string', 'max:100'],
            'retail_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        $hsCodeRecord = HsCode::where('pct_code', $validated['hs_code'])->first();
        $parsedTax = $this->parseTaxRateInput($validated['default_tax_rate'] ?? null);

        $createData = [
            'sku' => $validated['sku'],
            'name' => $validated['description'], // keep description as canonical item name
            'description' => $validated['description'],
            'hs_code_id' => $hsCodeRecord?->id,
            'hs_code' => $validated['hs_code'],
            'uom' => $validated['uom'],
            'sale_type' => $validated['sale_type'],
            'unit_price' => $validated['unit_price'],
            'default_tax_rate' => $parsedTax['rate'],
            'sro_schedule_no' => $validated['sro_schedule_no'] ?? null,
            'sro_item_serial' => $validated['sro_item_serial'] ?? null,
            'retail_price' => $validated['retail_price'] ?? null,
            'is_active' => true,
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('products', 'tax_rate_label')) {
            $createData['tax_rate_label'] = $parsedTax['label'];
        }

        $product = $business->products()->create($createData);

        ActivityLog::record('product_created', "Created product {$product->sku} ({$product->name}).", [
            'sku' => $product->sku,
            'hs_code' => $product->hs_code,
            'unit_price' => $product->unit_price,
        ], $business->id);

        return redirect()->route('tenant.products.index')
            ->with('success', "Product '{$product->sku}' added successfully.");
    }

    public function update(Request $request, $id)
    {
        $business = $this->tenantService->getActiveBusiness();
        $product = $business->products()->findOrFail($id);

        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:100'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'description' => ['required', 'string'],
            'hs_code' => ['required', 'string', 'max:20'],
            'uom' => ['required', 'string', 'max:30'],
            'sale_type' => ['required', 'string', 'max:100'],
            'default_tax_rate' => ['nullable', 'max:80'],
            'sro_schedule_no' => ['nullable', 'string', 'max:100'],
            'sro_item_serial' => ['nullable', 'string', 'max:100'],
            'retail_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        $hsCodeRecord = HsCode::where('pct_code', $validated['hs_code'])->first();
        $parsedTax = $this->parseTaxRateInput($validated['default_tax_rate'] ?? null);

        $updateData = [
            'sku' => $validated['sku'],
            'name' => $validated['description'],
            'description' => $validated['description'],
            'hs_code_id' => $hsCodeRecord?->id,
            'hs_code' => $validated['hs_code'],
            'uom' => $validated['uom'],
            'sale_type' => $validated['sale_type'],
            'unit_price' => $validated['unit_price'],
            'default_tax_rate' => $parsedTax['rate'],
            'sro_schedule_no' => $validated['sro_schedule_no'] ?? null,
            'sro_item_serial' => $validated['sro_item_serial'] ?? null,
            'retail_price' => $validated['retail_price'] ?? null,
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('products', 'tax_rate_label')) {
            $updateData['tax_rate_label'] = $parsedTax['label'];
        }

        $product->update($updateData);

        ActivityLog::record('product_updated', "Updated product {$product->sku}.", [
            'sku' => $product->sku,
            'unit_price' => $product->unit_price,
        ], $business->id);

        return redirect()->route('tenant.products.index')
            ->with('success', "Product '{$product->sku}' updated successfully.");
    }

    public function destroy($id)
    {
        $business = $this->tenantService->getActiveBusiness();
        $product = $business->products()->findOrFail($id);
        $sku = $product->sku;
        $product->delete();

        ActivityLog::record('product_deleted', "Deleted product {$sku}.", null, $business->id);

        return redirect()->route('tenant.products.index')
            ->with('success', "Product '{$sku}' deleted.");
    }
}
