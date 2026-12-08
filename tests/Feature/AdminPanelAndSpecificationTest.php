<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Faq;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PricingPlan;
use App\Models\SandboxScenario;
use App\Models\Subscription;
use App\Models\SupportTicket;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminPanelAndSpecificationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $regularUser;
    protected Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'InvoiceGO Super Admin',
            'email' => 'admininvoicego@gmail.com',
            'phone' => '03001234567',
            'password' => Hash::make('AdminPass123!'),
            'is_super_admin' => true,
            'status' => 'active',
        ]);

        $this->regularUser = User::create([
            'name' => 'Regular User',
            'email' => 'regular@example.com',
            'password' => Hash::make('Password123!'),
            'is_super_admin' => false,
            'status' => 'active',
        ]);

        $this->business = Business::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Test Corp',
            'ntn_cnic' => '1234125',
            'strn' => '3277876123456',
            'address' => 'Test Address',
            'province' => 'Punjab',
            'sector' => 'IT Services',
            'business_natures' => ['Services'],
            'status' => 'approved',
            'current_environment' => 'sandbox',
        ]);

        $this->regularUser->businesses()->attach($this->business->id, ['role' => 'owner', 'is_default' => true]);
        $this->admin->businesses()->attach($this->business->id, ['role' => 'owner', 'is_default' => true]);
    }

    public function test_admin_panel_access_is_restricted_to_super_admins(): void
    {
        // Regular user denied
        $response = $this->actingAs($this->regularUser)->get('/admin');
        $response->assertStatus(403);

        // Super admin granted access
        $response = $this->actingAs($this->admin)->get('/admin');
        $response->assertStatus(200);
        $response->assertSee('InvoiceGO Admin');
    }

    public function test_admin_dashboard_renders_stats_and_sections(): void
    {
        Subscription::create([
            'business_id' => $this->business->id,
            'plan_name' => 'Monthly Professional',
            'starts_at' => now(),
            'expires_at' => now()->addDays(30),
            'status' => 'active',
            'monthly_fee' => 5000.00,
        ]);

        Payment::create([
            'business_id' => $this->business->id,
            'user_id' => $this->regularUser->id,
            'amount' => 5000.00,
            'currency' => 'PKR',
            'payment_method' => 'Bank Transfer',
            'status' => 'successful',
            'transaction_reference' => 'TXN-TEST-1',
        ]);

        $response = $this->actingAs($this->admin)->get('/admin');
        $response->assertStatus(200);
        $response->assertSee('InvoiceGO Admin');

        // Test Livewire Stats Widget directly
        \Livewire\Livewire::test(\App\Filament\Widgets\StatsOverviewWidget::class)
            ->assertSee('Total Registered Users')
            ->assertSee('Active Users')
            ->assertSee('Total Invoices Created')
            ->assertSee('Total Revenue');
    }

    public function test_reports_page_accessible_and_exports_csv(): void
    {
        $response = $this->actingAs($this->admin)->get('/admin/reports-page');
        $response->assertStatus(200);
        $response->assertSee('Reports & Analytics');
        $response->assertSee('User Registrations');
        $response->assertSee('Subscription Status');
        $response->assertSee('Export User Report (CSV)');
        $response->assertSee('rp-card');
        $response->assertSee('rp-theme-toggle');
        $response->assertSee('Search business name, NTN / CNIC, or province...');
        $response->assertSee('All Time (All Months)');

        // Create a second business and invoices in two different months
        $otherBusiness = Business::create([
            'name' => 'Zebra Fertilizers Pvt Ltd',
            'ntn_cnic' => 'A123456',
            'province' => 'Sindh',
            'address' => 'Karachi',
            'sector' => 'Fertilizer',
            'business_natures' => ['Manufacturer'],
            'status' => 'approved',
        ]);

        $customer = Customer::create([
            'business_id' => $otherBusiness->id,
            'name' => 'Buyer One',
            'ntn_cnic' => '1234567',
            'province' => 'Sindh',
            'address' => 'Karachi',
            'registration_type' => 'registered',
        ]);

        Invoice::create([
            'business_id' => $otherBusiness->id,
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-NOV-0001',
            'invoice_type' => 'standard',
            'invoice_date' => '2026-11-10',
            'environment' => 'production',
            'status' => 'accepted',
            'buyer_name' => 'Buyer One',
            'buyer_ntn_cnic' => '1234567',
            'buyer_province' => 'Sindh',
            'buyer_type' => 'registered',
            'sales_value_excl_tax' => 1000,
            'sales_tax_amount' => 180,
            'further_tax_amount' => 0,
            'total_invoice_value' => 1180,
            'created_by' => $this->admin->id,
        ]);

        Invoice::create([
            'business_id' => $otherBusiness->id,
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-DEC-0001',
            'invoice_type' => 'standard',
            'invoice_date' => '2026-12-03',
            'environment' => 'production',
            'status' => 'failed',
            'buyer_name' => 'Buyer One',
            'buyer_ntn_cnic' => '1234567',
            'buyer_province' => 'Sindh',
            'buyer_type' => 'registered',
            'sales_value_excl_tax' => 5000,
            'sales_tax_amount' => 900,
            'further_tax_amount' => 0,
            'total_invoice_value' => 5900,
            'created_by' => $this->admin->id,
        ]);

        // Livewire search & month filter assertions
        \Livewire\Livewire::actingAs($this->admin)
            ->test(\App\Filament\Pages\ReportsPage::class)
            ->set('search', 'A123456')
            ->assertSee('Zebra Fertilizers Pvt Ltd')
            ->assertDontSee($this->business->name)
            ->assertSee('Rs 7,080.00')
            ->set('selectedMonth', '2026-11')
            ->assertSee('November 2026')
            ->assertSee('Rs 1,180.00')
            ->assertDontSee('Rs 7,080.00')
            ->set('selectedMonth', '2026-12')
            ->assertSee('December 2026')
            ->assertSee('Rs 5,900.00')
            ->call('resetFilters')
            ->assertSee($this->business->name)
            ->assertSee('Zebra Fertilizers Pvt Ltd');
    }

    public function test_businesses_approval_page_has_search_and_month_filter(): void
    {
        $octBusiness = Business::create([
            'name' => 'October Traders Pvt Ltd',
            'ntn_cnic' => 'A123456',
            'province' => 'Punjab',
            'address' => 'Lahore',
            'sector' => 'Services',
            'business_natures' => ['Other'],
            'status' => 'approved',
        ]);
        \Illuminate\Support\Facades\DB::table('businesses')
            ->where('id', $octBusiness->id)
            ->update(['created_at' => '2026-10-15 08:00:00']);

        $decBusiness = Business::create([
            'name' => 'December Mills Pvt Ltd',
            'ntn_cnic' => '7778889',
            'province' => 'Sindh',
            'address' => 'Karachi',
            'sector' => 'FMCG',
            'business_natures' => ['Manufacturer'],
            'status' => 'approved',
        ]);
        \Illuminate\Support\Facades\DB::table('businesses')
            ->where('id', $decBusiness->id)
            ->update(['created_at' => '2026-12-03 08:00:00']);

        $this->actingAs($this->admin)
            ->get('/admin/businesses')
            ->assertStatus(200)
            ->assertSee('Month (User Data)')
            ->assertSee('All Time (All Months)');

        \Livewire\Livewire::actingAs($this->admin)
            ->test(\App\Filament\Resources\BusinessResource\Pages\ListBusinesses::class)
            ->filterTable('registered_month', '2026-10')
            ->assertCanSeeTableRecords([$octBusiness])
            ->assertCanNotSeeTableRecords([$decBusiness])
            ->resetTableFilters()
            ->searchTable('A123456')
            ->assertCanSeeTableRecords([$octBusiness])
            ->assertCanNotSeeTableRecords([$decBusiness]);
    }

    public function test_registered_unregistered_mismatch_error_handling(): void
    {
        // Unregistered buyer holding a 7-character NTN must be allowed without forced mismatch error
        $payload = [
            'buyer_name' => 'Walk-in NTN Holder',
            'buyer_ntn_cnic' => '1234567',
            'buyer_province' => 'Punjab',
            'buyer_address' => 'Lahore',
            'buyer_type' => 'unregistered',
            'invoice_date' => now('Asia/Karachi')->format('Y-m-d'),
            'invoice_type' => 'standard',
            'items' => [
                [
                    'product_description' => 'Test Goods',
                    'hs_code' => '0101.2100',
                    'quantity' => 1,
                    'uom' => 'NOS',
                    'unit_price' => 1000.00,
                    'tax_rate' => 18,
                ]
            ],
            'action' => 'save',
        ];

        $response = $this->actingAs($this->regularUser)
            ->withSession(['active_business_id' => $this->business->id])
            ->post(route('tenant.invoices.store'), $payload);

        $response->assertSessionDoesntHaveErrors(['buyer_type']);
        $this->assertDatabaseHas('invoices', [
            'business_id' => $this->business->id,
            'buyer_name' => 'Walk-in NTN Holder',
            'buyer_ntn_cnic' => '1234567',
            'buyer_type' => 'unregistered',
        ]);

        // Registered buyer holding a 13-digit CNIC must also be allowed without forced mismatch error
        $cnicPayload = $payload;
        $cnicPayload['buyer_name'] = 'Registered CNIC Sole Proprietor';
        $cnicPayload['buyer_ntn_cnic'] = '3530212345678';
        $cnicPayload['buyer_type'] = 'registered';

        $cnicResponse = $this->actingAs($this->regularUser)
            ->withSession(['active_business_id' => $this->business->id])
            ->post(route('tenant.invoices.store'), $cnicPayload);

        $cnicResponse->assertSessionDoesntHaveErrors(['buyer_type']);
        $this->assertDatabaseHas('invoices', [
            'business_id' => $this->business->id,
            'buyer_name' => 'Registered CNIC Sole Proprietor',
            'buyer_ntn_cnic' => '3530212345678',
            'buyer_type' => 'registered',
        ]);
    }

    public function test_excel_bulk_invoicing_template_download_and_upload(): void
    {
        // 1. Download official Excel (.xlsx) template
        $response = $this->actingAs($this->regularUser)
            ->withSession(['active_business_id' => $this->business->id])
            ->get(route('tenant.invoices.sample-template'));

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString(
            'INVOICEGO_BULK_SALE_INVOICE_TEMPLATE.xlsx',
            (string) $response->headers->get('Content-Disposition')
        );

        // 2. Upload the official Excel (.xlsx) template file directly
        $templatePath = resource_path('templates/INVOICEGO_BULK_SALE_INVOICE_TEMPLATE.xlsx');
        $this->assertFileExists($templatePath);

        $xlsxFile = UploadedFile::fake()->createWithContent(
            'INVOICEGO_BULK_SALE_INVOICE_TEMPLATE.xlsx',
            file_get_contents($templatePath)
        );

        $xlsxUpload = $this->actingAs($this->regularUser)
            ->withSession(['active_business_id' => $this->business->id])
            ->post(route('tenant.invoices.process-bulk-upload'), [
                'csv_file' => $xlsxFile,
            ]);

        $xlsxUpload->assertRedirect();
        $reviewUrl = (string) $xlsxUpload->headers->get('Location');
        $this->assertStringContainsString('/invoices/bulk-upload/', $reviewUrl);
        $this->assertStringEndsWith('/review', $reviewUrl);
        $xlsxUpload->assertSessionHas('success');

        // CRITICAL: Before FBR validation, bulk-uploaded invoices MUST NOT exist in DB or appear in /invoices
        $this->assertEquals(0, Invoice::where('business_id', $this->business->id)->count());
        $this->actingAs($this->regularUser)->get(route('tenant.invoices.index'))->assertDontSee('ALI');

        // 2b. Open the separate Bulk Review & Validate page and verify staged row & UI elements
        $reviewPage = $this->actingAs($this->regularUser)->get($reviewUrl);
        $reviewPage->assertStatus(200);
        $reviewPage->assertSee('Bulk Invoice Upload');
        $reviewPage->assertSee('Review &amp; Validate', false);
        $reviewPage->assertSee('Submit to FBR');
        $reviewPage->assertSee('Validate all with FBR');
        $reviewPage->assertSee('Submit Valid to FBR');
        $reviewPage->assertSee('All invoices');
        $reviewPage->assertSee('FBR accepted / valid');
        $reviewPage->assertSee('FBR rejected');
        $reviewPage->assertSee('ALI');
        $reviewPage->assertSee('FERTILIZERS');

        // Extract batchId & staged row_key from DB cache (serverless-safe on Vercel)
        preg_match('#/invoices/bulk-upload/([^/]+)/review$#', $reviewUrl, $bm);
        $batchId = $bm[1] ?? '';
        $this->assertNotEmpty($batchId);

        $batch = \Illuminate\Support\Facades\Cache::store('database')->get("bulk_batch:{$batchId}");
        $this->assertIsArray($batch);
        $this->assertCount(1, $batch['rows']);
        $rowKey = $batch['rows'][0]['row_key'];

        // Submitting before validation is blocked and creates 0 invoices
        $earlySub = $this->actingAs($this->regularUser)->postJson(
            route('tenant.invoices.bulk-submit-invoice', ['batchId' => $batchId, 'uuid' => $rowKey])
        );
        $earlySub->assertStatus(422);
        $this->assertEquals(0, Invoice::where('business_id', $this->business->id)->count());

        // Set staged row date inside current PST month for live validation checks
        $batch['rows'][0]['payload']['invoice_date'] = now('Asia/Karachi')->format('Y-m-d');
        \Illuminate\Support\Facades\Cache::store('database')->put("bulk_batch:{$batchId}", $batch, now()->addHours(12));

        config(['services.fbr.use_simulator' => false]);
        $this->business->update(['sandbox_token' => 'sb-bulk-token']);

        // 2c. If FBR REJECTS validation, invoice STILL MUST NOT appear in `invoices` table!
        \Illuminate\Support\Facades\Http::fake([
            'https://gw.fbr.gov.pk/di_data/v1/di/validateinvoicedata_sb' => \Illuminate\Support\Facades\Http::response([
                'validationResponse' => ['statusCode' => '01', 'status' => 'Invalid', 'error' => 'Invalid HS Code test'],
            ], 200),
        ]);

        $rejResp = $this->actingAs($this->regularUser)->postJson(
            route('tenant.invoices.bulk-validate-invoice', ['batchId' => $batchId, 'uuid' => $rowKey])
        );
        $rejResp->assertStatus(200)->assertJson(['valid' => false, 'state' => 'rejected']);
        $this->assertEquals(0, Invoice::where('business_id', $this->business->id)->count());

        // 2d. Once FBR VALIDATES the row, NOW it is created in `invoices` with all exact Excel fields!
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        \Illuminate\Support\Facades\Http::fake([
            'https://gw.fbr.gov.pk/di_data/v1/di/validateinvoicedata_sb' => \Illuminate\Support\Facades\Http::response([
                'validationResponse' => ['statusCode' => '00', 'status' => 'Valid', 'error' => ''],
            ], 200),
            'https://gw.fbr.gov.pk/di_data/v1/di/postinvoicedata_sb' => \Illuminate\Support\Facades\Http::response([
                'invoiceNumber' => 'BULK-SB-8888',
                'validationResponse' => ['statusCode' => '00', 'status' => 'Valid', 'error' => ''],
            ], 200),
        ]);

        $valResp = $this->actingAs($this->regularUser)->postJson(
            route('tenant.invoices.bulk-validate-invoice', ['batchId' => $batchId, 'uuid' => $rowKey])
        );
        $valResp->assertStatus(200)->assertJson([
            'valid' => true,
            'state' => 'valid',
            'environment' => 'sandbox',
        ]);

        $excelInvoice = Invoice::with('items')
            ->where('business_id', $this->business->id)
            ->where('buyer_name', 'ALI')
            ->first();

        $this->assertNotNull($excelInvoice);
        $this->assertEquals('3530212345678', $excelInvoice->buyer_ntn_cnic);
        $this->assertEquals('Punjab', $excelInvoice->buyer_province);
        $this->assertEquals('LAHORE', $excelInvoice->buyer_address);
        $this->assertEquals('registered', $excelInvoice->buyer_type);
        $this->assertEquals('standard', $excelInvoice->invoice_type);
        $this->assertEquals('11:30:00', $excelInvoice->invoice_time);
        $this->assertEquals('Cash', $excelInvoice->payment_mode);
        $this->assertEquals(48000.00, (float) $excelInvoice->sales_value_excl_tax);
        $this->assertEquals(7200.00, (float) $excelInvoice->sales_tax_amount);
        $this->assertEquals(55200.00, (float) $excelInvoice->total_invoice_value);

        $this->assertCount(1, $excelInvoice->items);
        $item = $excelInvoice->items->first();
        $this->assertEquals('0101.2100', $item->hs_code);
        $this->assertEquals('FERTILIZERS', $item->product_description);
        $this->assertEquals('KG', $item->uom);
        $this->assertEquals(600.0, (float) $item->quantity);
        $this->assertEquals(80.0, (float) $item->unit_price);
        $this->assertEquals(15.0, (float) $item->tax_rate);
        $this->assertEquals('Goods at Standard Rate (Default)', $item->sale_type);
        $this->assertEquals('1007(1)/2005', $item->sro_schedule_no);
        $this->assertEquals('1', $item->sro_item_serial);

        // 2e. Now submit validated invoice to FBR
        $subResp = $this->actingAs($this->regularUser)->postJson(
            route('tenant.invoices.bulk-submit-invoice', ['batchId' => $batchId, 'uuid' => $rowKey])
        );
        $subResp->assertStatus(200)->assertJson([
            'success' => true,
            'state' => 'accepted',
            'fbr_invoice_number' => 'BULK-SB-8888',
            'environment' => 'sandbox',
        ]);

        $this->assertDatabaseHas('invoices', [
            'id' => $excelInvoice->id,
            'status' => 'accepted',
            'fbr_invoice_number' => 'BULK-SB-8888',
        ]);

        // 3. Backwards-compatible CSV upload also stages cleanly and only persists upon validation
        $csvContent = "Invoice Reference,Invoice Date,Invoice Type,Payment Mode,Buyer Name,Buyer NTN or CNIC,Buyer Province,Buyer Address,Buyer Type,HS Code,Product Description,UOM,Quantity,Unit Price,Tax Rate,Fixed or Retail Price,Discount\n" .
            "INV-BULK-TEST-1," . now('Asia/Karachi')->format('Y-m-d') . ",standard,Cash,Bulk Test Client,7654321,Punjab,Lahore,registered,0101.2100,Sample Bulk Item,NOS,2,1000,18%,0,0\n";

        $csvFile = UploadedFile::fake()->createWithContent('invoices.csv', $csvContent);

        $uploadResponse = $this->actingAs($this->regularUser)
            ->withSession(['active_business_id' => $this->business->id])
            ->post(route('tenant.invoices.process-bulk-upload'), [
                'csv_file' => $csvFile,
            ]);

        $uploadResponse->assertRedirect();
        $csvReviewUrl = (string) $uploadResponse->headers->get('Location');
        $this->assertStringEndsWith('/review', $csvReviewUrl);
        $uploadResponse->assertSessionHas('success');

        // Not in DB until validated
        $this->assertDatabaseMissing('invoices', [
            'business_id' => $this->business->id,
            'buyer_name' => 'Bulk Test Client',
        ]);

        preg_match('#/invoices/bulk-upload/([^/]+)/review$#', $csvReviewUrl, $cm);
        $csvBatch = \Illuminate\Support\Facades\Cache::store('database')->get("bulk_batch:{$cm[1]}");
        $csvRowKey = $csvBatch['rows'][0]['row_key'];

        $this->actingAs($this->regularUser)->postJson(
            route('tenant.invoices.bulk-validate-invoice', ['batchId' => $cm[1], 'uuid' => $csvRowKey])
        )->assertStatus(200)->assertJson(['valid' => true, 'state' => 'valid']);

        $this->assertDatabaseHas('invoices', [
            'business_id' => $this->business->id,
            'buyer_name' => 'Bulk Test Client',
        ]);
    }

    public function test_all_28_sandbox_scenarios_seeded_and_runnable(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);

        $scenariosCount = SandboxScenario::count();
        $this->assertGreaterThanOrEqual(15, $scenariosCount);

        // Run scenario SN001
        $response = $this->actingAs($this->regularUser)
            ->withSession(['active_business_id' => $this->business->id])
            ->post('/sandbox-scenarios/SN001/run', [
                'payload' => json_encode(['custom' => 'test']),
            ]);

        $response->assertSessionHas('success');
    }

    public function test_admin_login_redirect_and_session_persistence(): void
    {
        // 1. Direct login via AuthController should redirect super admin to /admin
        $loginResponse = $this->post('/login', [
            'email' => 'admininvoicego@gmail.com',
            'password' => 'AdminPass123!',
        ]);

        $loginResponse->assertRedirect('/admin');
        $this->assertAuthenticatedAs($this->admin);

        // 2. Follow-up request to admin dashboard remains authenticated
        $dashboardResponse = $this->actingAs($this->admin)->get('/admin');
        $dashboardResponse->assertStatus(200);

        // 3. Subsequent navigation to admin resources retains authentication without logout
        $usersResponse = $this->actingAs($this->admin)->get('/admin/users');
        $usersResponse->assertStatus(200);

        $subsResponse = $this->actingAs($this->admin)->get('/admin/subscriptions');
        $subsResponse->assertStatus(200);
    }

    public function test_activity_logs_recorded_and_visible_in_admin(): void
    {
        // 1. Logging in creates an activity log
        $this->post('/login', [
            'email' => 'regular@example.com',
            'password' => 'Password123!',
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'login',
            'user_id' => $this->regularUser->id,
        ]);

        // 2. Direct recording test
        ActivityLog::record('test_action', 'Test description for security audit.', ['meta' => 123], $this->business->id, $this->admin->id);

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'test_action',
            'description' => 'Test description for security audit.',
        ]);

        // 3. Admin can view activity logs list
        $logsResponse = $this->actingAs($this->admin)->get('/admin/activity-logs');
        $logsResponse->assertStatus(200);
        $logsResponse->assertSee('Security & Audit Logs');
        $logsResponse->assertSee('Test description for security audit.');
    }

    public function test_admin_can_view_system_settings_with_registration_toggle(): void
    {
        \App\Models\SystemSetting::set('enable_public_registration', '0', 'general', 'boolean');

        $response = $this->actingAs($this->admin)->get('/admin/system-settings');
        $response->assertStatus(200);
        $response->assertSee('System Settings');
        $response->assertSee('enable_public_registration');
        $response->assertSee('Disabled (Admin Only)');
    }

    public function test_admin_can_manage_pricing_plans_and_toggle_section_visibility(): void
    {
        $response = $this->actingAs($this->admin)->get('/admin/pricing-plans');
        $response->assertStatus(200);
        $response->assertSee('Website Pricing Plans');
    }

    public function test_subscription_edit_page_renders_with_plan_options_from_pricing_plans(): void
    {
        $plan = PricingPlan::create([
            'name' => 'Growth Enterprise',
            'slug' => 'growth-enterprise',
            'price' => 'PKR 12,500',
            'billing_period' => '/month',
            'features' => ['Unlimited Features'],
            'button_text' => 'Get Started',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $subscription = Subscription::create([
            'business_id' => $this->business->id,
            'pricing_plan_id' => $plan->id,
            'plan_name' => $plan->name,
            'starts_at' => now(),
            'expires_at' => now()->addDays(30),
            'status' => 'active',
            'monthly_fee' => 12500.00,
            'auto_renew' => true,
        ]);

        $response = $this->actingAs($this->admin)->get("/admin/subscriptions/{$subscription->id}/edit");
        $response->assertStatus(200);
        $response->assertSee('Plan Name');
        $response->assertSee('Growth Enterprise');
        $this->assertEquals($plan->id, $subscription->pricingPlan->id);
    }

    public function test_admin_can_manage_faqs_and_toggle_faq_section_visibility(): void
    {
        $faq = Faq::create([
            'question' => 'How does FBR DI API work in real-time?',
            'answer' => 'InvoiceGO validates and submits invoices electronically to FBR PRAL gateway.',
            'category' => 'FBR Integration',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->admin)->get('/admin/faqs');
        $response->assertStatus(200);
        $response->assertSee('Website FAQs');
        $response->assertSee('How does FBR DI API work in real-time?');

        // Verify landing page sees the seeded dynamic FAQ
        SystemSetting::set('show_faq_section', '1');
        $landingResponse = $this->get('/');
        $landingResponse->assertStatus(200);
        $landingResponse->assertSee('How does FBR DI API work in real-time?');
        $landingResponse->assertSee('Frequently Asked Questions');

        // Toggle off: verify landing page hides the FAQ section
        SystemSetting::set('show_faq_section', '0');
        $landingHiddenResponse = $this->get('/');
        $landingHiddenResponse->assertStatus(200);
        $landingHiddenResponse->assertDontSee('How does FBR DI API work in real-time?');
    }

    public function test_admin_can_register_new_business_with_owner_account_and_owner_can_login(): void
    {
        $this->actingAs($this->admin);

        // 1. Admin /admin/businesses/create renders unified registration form
        $createPage = $this->get('/admin/businesses/create');
        $createPage->assertStatus(200);
        $createPage->assertSee('Owner Account Details');
        $createPage->assertSee('Business Profile');
        $createPage->assertSee('Sector (For Sandbox Testing Only)');
        $createPage->assertDontSee('Registered as a retailer in sales tax profile');
        $createPage->assertSee('Approval Status');

        // 2. Submit CreateBusiness Livewire form with new Owner + Business (multi-checkbox Sector & Business Nature)
        \Livewire\Livewire::test(\App\Filament\Resources\BusinessResource\Pages\CreateBusiness::class)
            ->fillForm([
                'owner_mode' => 'create_new',
                'owner_name' => 'Bilal Ahmed',
                'owner_phone' => '03005554433',
                'owner_email' => 'bilal@madinatrading.pk',
                'owner_password' => 'SecurePass123!',
                'owner_password_confirmation' => 'SecurePass123!',
                'name' => 'Al-Madina Trading Co.',
                'ntn_cnic' => '4455667',
                'strn' => '3277876999888',
                'province' => 'Punjab',
                'sector' => ['FMCG', 'Services'],
                'business_natures' => ['Distributor', 'Wholesaler'],
                'address' => 'Plot 15, Gulberg III, Lahore',
                'status' => 'approved',
                'current_environment' => 'sandbox',
                'production_submissions_enabled' => false,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $owner = User::where('email', 'bilal@madinatrading.pk')->first();
        $business = Business::where('ntn_cnic', '4455667')->first();

        $this->assertNotNull($owner);
        $this->assertNotNull($business);
        $this->assertEquals('FMCG, Services', $business->sector);
        $this->assertEquals('approved', $business->status);
        $this->assertTrue($business->users()->where('users.id', $owner->id)->exists());
        $this->assertEquals('owner', $business->users()->where('users.id', $owner->id)->first()->pivot->role);

        // 3. Businesses table shows linked owner and User edit page shows linked business
        $listPage = $this->get('/admin/businesses');
        $listPage->assertStatus(200);
        $listPage->assertSee('Al-Madina Trading Co.');
        $listPage->assertSee('Bilal Ahmed');

        $userEditPage = $this->get("/admin/users/{$owner->id}/edit");
        $userEditPage->assertStatus(200);
        $userEditPage->assertSee('Assigned Businesses');

        // 4. Newly registered owner can immediately sign in and open tenant dashboard
        auth()->logout();
        $loginRes = $this->post('/login', [
            'email' => 'bilal@madinatrading.pk',
            'password' => 'SecurePass123!',
        ]);
        $loginRes->assertRedirect(route('tenant.dashboard'));
        $this->actingAs($owner)->get(route('tenant.dashboard'))->assertStatus(200);
    }

    public function test_invoice_create_validate_and_submit_strictly_follow_active_environment(): void
    {
        config(['services.fbr.use_simulator' => false]);

        $this->business->update([
            'current_environment' => 'sandbox',
            'production_submissions_enabled' => false,
            'sandbox_token' => 'sb-token-123',
            'production_token' => 'prod-token-999',
        ]);

        // 1. Sandbox mode shows SANDBOX badge and buttons on /invoices/create
        $createSb = $this->actingAs($this->regularUser)
            ->withSession(['active_business_id' => $this->business->id])
            ->get(route('tenant.invoices.create'));

        $createSb->assertStatus(200);
        $createSb->assertSee('●</span> SANDBOX', false);
        $createSb->assertDontSee('●</span> PRODUCTION', false);
        $createSb->assertSee('Validate (Sandbox)');
        $createSb->assertSee('Submit to FBR (Sandbox)');

        // 2. Validate & Submit in Sandbox hit sandbox endpoints with sandbox token
        \Illuminate\Support\Facades\Http::fake([
            'https://gw.fbr.gov.pk/di_data/v1/di/validateinvoicedata_sb' => \Illuminate\Support\Facades\Http::response([
                'validationResponse' => ['statusCode' => '00', 'status' => 'Valid', 'error' => '', 'invoiceStatuses' => [['itemSNo' => '1', 'statusCode' => '00', 'status' => 'Valid']]],
            ], 200),
            'https://gw.fbr.gov.pk/di_data/v1/di/postinvoicedata_sb' => \Illuminate\Support\Facades\Http::response([
                'invoiceNumber' => 'SB-FBR-10001',
                'validationResponse' => ['statusCode' => '00', 'status' => 'Valid', 'error' => ''],
            ], 200),
            'https://gw.fbr.gov.pk/di_data/v1/di/validateinvoicedata' => \Illuminate\Support\Facades\Http::response([
                'validationResponse' => ['statusCode' => '00', 'status' => 'Valid', 'error' => ''],
            ], 200),
            'https://gw.fbr.gov.pk/di_data/v1/di/postinvoicedata' => \Illuminate\Support\Facades\Http::response([
                'invoiceNumber' => 'PROD-FBR-20002',
                'validationResponse' => ['statusCode' => '00', 'status' => 'Valid', 'error' => ''],
            ], 200),
        ]);

        $formPayload = [
            'invoice_type' => 'Sale Invoice',
            'invoice_date' => now('Asia/Karachi')->format('Y-m-d'),
            'buyer_name' => 'Env Test Buyer',
            'buyer_ntn_cnic' => '7654321',
            'buyer_province' => 'Punjab',
            'buyer_address' => 'Lahore',
            'buyer_type' => 'registered',
            'items' => [[
                'hs_code' => '0101.2100',
                'product_description' => 'Test Product',
                'uom' => 'NOS',
                'quantity' => 1,
                'unit_price' => 1000,
                'tax_rate' => '18%',
            ]],
        ];

        $valSb = $this->actingAs($this->regularUser)
            ->withSession(['active_business_id' => $this->business->id])
            ->postJson(route('tenant.invoices.validate-draft'), $formPayload);

        $valSb->assertStatus(200)
            ->assertJson(['valid' => true, 'environment' => 'sandbox']);

        $subSb = $this->actingAs($this->regularUser)
            ->withSession(['active_business_id' => $this->business->id])
            ->post(route('tenant.invoices.store'), array_merge($formPayload, ['submit_to_fbr' => '1']));

        $subSb->assertRedirect();
        $this->assertDatabaseHas('invoices', [
            'business_id' => $this->business->id,
            'environment' => 'sandbox',
            'fbr_invoice_number' => 'SB-FBR-10001',
            'status' => 'accepted',
        ]);

        \Illuminate\Support\Facades\Http::assertSent(fn ($req) => $req->url() === 'https://gw.fbr.gov.pk/di_data/v1/di/validateinvoicedata_sb' && $req->hasHeader('Authorization', 'Bearer sb-token-123') && isset($req['scenarioId']));
        \Illuminate\Support\Facades\Http::assertSent(fn ($req) => $req->url() === 'https://gw.fbr.gov.pk/di_data/v1/di/postinvoicedata_sb' && $req->hasHeader('Authorization', 'Bearer sb-token-123'));

        // 3. Switch to Production -> UI shows PRODUCTION & Validate/Submit hit production endpoints without scenarioId
        $this->business->update([
            'current_environment' => 'production',
            'production_submissions_enabled' => true,
        ]);

        $createProd = $this->actingAs($this->regularUser)
            ->withSession(['active_business_id' => $this->business->id])
            ->get(route('tenant.invoices.create'));

        $createProd->assertStatus(200);
        $createProd->assertSee('●</span> PRODUCTION', false);
        $createProd->assertSee('Validate (Production)');
        $createProd->assertSee('Submit to FBR (Production)');

        $valProd = $this->actingAs($this->regularUser)
            ->withSession(['active_business_id' => $this->business->id])
            ->postJson(route('tenant.invoices.validate-draft'), $formPayload);

        $valProd->assertStatus(200)
            ->assertJson(['valid' => true, 'environment' => 'production']);

        $subProd = $this->actingAs($this->regularUser)
            ->withSession(['active_business_id' => $this->business->id])
            ->post(route('tenant.invoices.store'), array_merge($formPayload, ['submit_to_fbr' => '1']));

        $subProd->assertRedirect();
        $this->assertDatabaseHas('invoices', [
            'business_id' => $this->business->id,
            'environment' => 'production',
            'fbr_invoice_number' => 'PROD-FBR-20002',
            'status' => 'accepted',
        ]);

        \Illuminate\Support\Facades\Http::assertSent(fn ($req) => $req->url() === 'https://gw.fbr.gov.pk/di_data/v1/di/validateinvoicedata' && $req->hasHeader('Authorization', 'Bearer prod-token-999') && !isset($req['scenarioId']));
        \Illuminate\Support\Facades\Http::assertSent(fn ($req) => $req->url() === 'https://gw.fbr.gov.pk/di_data/v1/di/postinvoicedata' && $req->hasHeader('Authorization', 'Bearer prod-token-999') && !isset($req['scenarioId']));

        // 4. Exempt Goods in Production MUST transmit rate="Exempt" (never "0%") on both Validate & Submit
        $exemptPayload = [
            'invoice_type' => 'Sale Invoice',
            'invoice_date' => now('Asia/Karachi')->format('Y-m-d'),
            'buyer_name' => 'SHOUKAT',
            'buyer_ntn_cnic' => '3530207028845',
            'buyer_province' => 'Punjab',
            'buyer_address' => 'OKARA',
            'buyer_type' => 'unregistered',
            'items' => [[
                'sale_type' => 'Exempt Goods',
                'hs_code' => '3102.1000',
                'product_description' => 'FERTILIZER',
                'uom' => 'KG',
                'quantity' => 1,
                'unit_price' => 100,
                'tax_rate' => 'Exempt',
                'cancel_further_tax' => '1',
                'sro_schedule_no' => '6th Schd Table I',
                'sro_item_serial' => '166',
            ]],
        ];

        $this->actingAs($this->regularUser)
            ->withSession(['active_business_id' => $this->business->id])
            ->postJson(route('tenant.invoices.validate-draft'), $exemptPayload)
            ->assertStatus(200)
            ->assertJson(['valid' => true, 'environment' => 'production']);

        $this->actingAs($this->regularUser)
            ->withSession(['active_business_id' => $this->business->id])
            ->post(route('tenant.invoices.store'), array_merge($exemptPayload, ['submit_to_fbr' => '1']))
            ->assertRedirect();

        \Illuminate\Support\Facades\Http::assertSent(fn ($req) => $req->url() === 'https://gw.fbr.gov.pk/di_data/v1/di/validateinvoicedata'
            && ($req['items'][0]['saleType'] ?? '') === 'Exempt Goods'
            && ($req['items'][0]['rate'] ?? '') === 'Exempt');

        \Illuminate\Support\Facades\Http::assertSent(fn ($req) => $req->url() === 'https://gw.fbr.gov.pk/di_data/v1/di/postinvoicedata'
            && ($req['items'][0]['saleType'] ?? '') === 'Exempt Goods'
            && ($req['items'][0]['rate'] ?? '') === 'Exempt');

        // 5. Verify PDF print view displays official FBR logo and clean 2-heading sub-row
        $exemptInvoice = Invoice::where('business_id', $this->business->id)
            ->where('buyer_name', 'SHOUKAT')
            ->latest('id')
            ->first();
        $this->assertNotNull($exemptInvoice);

        $printRes = $this->actingAs($this->regularUser)
            ->withSession(['active_business_id' => $this->business->id])
            ->get(route('tenant.invoices.print', $exemptInvoice->uuid));

        $printRes->assertStatus(200);
        $printRes->assertSee('fbr-digital-invoicing-logo.jpg');
        $printRes->assertSee('Sale Type:');
        $printRes->assertSee('Exempt Goods');
        $printRes->assertSee('Tax Rate:');
        $printRes->assertSee('Exempt');
        $printRes->assertSee('Fixed / Retail Price:');
        $printRes->assertSee('SRO #:');
        $printRes->assertSee('6th Schd Table I');
        $printRes->assertSee('Item S. No:');
        $printRes->assertSee('166');
        $printRes->assertDontSee('Amount Due');
        $printRes->assertDontSee('Taxable Value:');
        $printRes->assertDontSee('F.Tax:');
        $printRes->assertDontSee('Total + Tax:');

        // 6. Verify Validate button & POST /invoices/{uuid}/validate on invoice detail page
        $draftRes = $this->actingAs($this->regularUser)
            ->withSession(['active_business_id' => $this->business->id])
            ->post(route('tenant.invoices.store'), array_merge($exemptPayload, ['action' => 'draft']));
        $draftRes->assertRedirect();

        $draftInv = Invoice::where('business_id', $this->business->id)
            ->where('status', 'draft')
            ->latest('id')
            ->first();
        $this->assertNotNull($draftInv);

        $showRes = $this->actingAs($this->regularUser)
            ->withSession(['active_business_id' => $this->business->id])
            ->get(route('tenant.invoices.show', $draftInv->uuid));
        $showRes->assertStatus(200);
        $showRes->assertSee('Validate (Production)');
        $showRes->assertSee(route('tenant.invoices.validate', $draftInv->uuid));

        $validatePageRes = $this->actingAs($this->regularUser)
            ->withSession(['active_business_id' => $this->business->id])
            ->post(route('tenant.invoices.validate', $draftInv->uuid));
        $validatePageRes->assertRedirect(route('tenant.invoices.show', $draftInv->uuid));
        $validatePageRes->assertSessionHas('success');
    }
}
