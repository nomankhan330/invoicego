<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Services\BulkInvoiceSpreadsheetParser;
use App\Services\Contracts\TenantServiceInterface;
use App\Services\FbrIntegrationService;
use App\Services\InvoiceService;
use Filament\Panel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function makeBusiness(string $name = 'Tenant A', string $status = 'approved'): Business
    {
        return Business::create([
            'name' => $name,
            'ntn_cnic' => (string) random_int(1000000, 9999999),
            'strn' => '9988776655',
            'province' => 'Punjab',
            'address' => 'Test Address',
            'sector' => 'All Other Sectors',
            'business_natures' => ['Manufacturer'],
            'status' => $status,
            'current_environment' => 'sandbox',
            'production_submissions_enabled' => false,
            'fbr_sandbox_token' => 'secret-sandbox-token-123',
            'fbr_production_token' => 'secret-prod-token-456',
        ]);
    }

    public function test_images_route_blocks_path_traversal_and_serves_valid_images(): void
    {
        $this->get('/images/../../.env')->assertStatus(404);
        $this->get('/images/%2e%2e/%2e%2e/.env')->assertStatus(404);
        $this->get('/images/nonexistent.php')->assertStatus(404);

        if (file_exists(public_path('images/fbr-digital-invoicing-logo.jpg'))) {
            $this->get('/images/fbr-digital-invoicing-logo.jpg')->assertStatus(200);
        }
    }

    public function test_demo_approve_is_blocked_for_non_admin_in_production_environment(): void
    {
        $user = User::factory()->create(['is_super_admin' => false]);
        $business = $this->makeBusiness('Pending Corp', 'pending');
        $user->businesses()->attach($business->id, ['role' => 'owner']);

        $this->actingAs($user);
        app(TenantServiceInterface::class)->setActiveBusiness($business);

        $this->app->detectEnvironment(fn () => 'production');

        $response = $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('tenant.pending.approve'));

        $response->assertStatus(403);
        $this->assertEquals('pending', $business->fresh()->status);
    }

    public function test_fbr_integration_blocks_ssrf_and_non_fbr_urls(): void
    {
        $this->assertTrue(FbrIntegrationService::isAllowedFbrUrl('https://gw.fbr.gov.pk/di_data/v1/di/postinvoicedata'));
        $this->assertTrue(FbrIntegrationService::isAllowedFbrUrl('https://sandbox.fbr.gov.pk/di_data/v1/di/postinvoicedata_sb'));
        $this->assertFalse(FbrIntegrationService::isAllowedFbrUrl('http://gw.fbr.gov.pk/di_data/v1/di/postinvoicedata'));
        $this->assertFalse(FbrIntegrationService::isAllowedFbrUrl('http://127.0.0.1/admin'));
        $this->assertFalse(FbrIntegrationService::isAllowedFbrUrl('https://169.254.169.254/latest/meta-data/'));
        $this->assertFalse(FbrIntegrationService::isAllowedFbrUrl('https://gw.fbr.gov.pk.evil.com/steal'));
        $this->assertFalse(FbrIntegrationService::isAllowedFbrUrl('https://user:pass@gw.fbr.gov.pk/di'));

        $user = User::factory()->create();
        $business = $this->makeBusiness('SSRF Corp');
        $user->businesses()->attach($business->id, ['role' => 'owner']);

        $this->actingAs($user);
        app(TenantServiceInterface::class)->setActiveBusiness($business);

        $response = $this->post(route('tenant.fbr-integration.sandbox.save'), [
            'sandbox_url' => 'https://attacker.example/steal-token',
            'sandbox_validation_url' => 'https://gw.fbr.gov.pk/di_data/v1/di/validateinvoicedata_sb',
            'sandbox_token' => 'my-token',
        ]);

        $response->assertRedirect(route('tenant.fbr-integration'));
        $response->assertSessionHas('error');
        $this->assertNotEquals('https://attacker.example/steal-token', $business->fresh()->sandbox_url);
    }

    public function test_business_hides_tokens_in_serialization_and_encrypts_fbr_tokens_at_rest(): void
    {
        $business = $this->makeBusiness('Crypto Corp');

        // Tokens must never leak in toArray() / JSON serialization
        $serialized = $business->toArray();
        $this->assertArrayNotHasKey('sandbox_token', $serialized);
        $this->assertArrayNotHasKey('production_token', $serialized);
        $this->assertArrayNotHasKey('fbr_sandbox_token', $serialized);
        $this->assertArrayNotHasKey('fbr_production_token', $serialized);

        // Raw DB columns must be encrypted, while accessors return plaintext
        $rawRow = DB::table('businesses')->where('id', $business->id)->first();
        $this->assertNotEquals('secret-sandbox-token-123', $rawRow->sandbox_token);
        $this->assertNotEquals('secret-prod-token-456', $rawRow->production_token);
        $this->assertEquals('secret-sandbox-token-123', $business->fresh()->sandbox_token);
        $this->assertEquals('secret-sandbox-token-123', $business->fresh()->fbr_sandbox_token);
        $this->assertEquals('secret-prod-token-456', $business->fresh()->production_token);
        $this->assertEquals('secret-prod-token-456', $business->fresh()->fbr_production_token);
    }

    public function test_invoice_service_prevents_cross_tenant_customer_and_product_idor(): void
    {
        $userA = User::factory()->create();
        $businessA = $this->makeBusiness('Tenant A');
        $businessB = $this->makeBusiness('Tenant B');
        $userA->businesses()->attach($businessA->id, ['role' => 'owner']);

        $victimCustomer = Customer::create([
            'business_id' => $businessB->id,
            'name' => 'Secret Victim Buyer',
            'ntn_cnic' => '9998887',
            'province' => 'Sindh',
            'address' => 'Confidential HQ',
            'registration_type' => 'registered',
        ]);

        $victimProduct = Product::create([
            'business_id' => $businessB->id,
            'name' => 'Secret Victim Product',
            'hs_code' => '0101.2100',
            'uom' => 'NOS',
            'default_price' => 500,
            'default_tax_rate' => 18,
        ]);

        $invoice = app(InvoiceService::class)->createInvoice([
            'customer_id' => $victimCustomer->id,
            'buyer_name' => 'Own Buyer',
            'buyer_ntn_cnic' => '1112223',
            'buyer_province' => 'Punjab',
            'buyer_type' => 'unregistered',
            'invoice_date' => '2026-05-15',
            'items' => [
                [
                    'product_id' => $victimProduct->id,
                    'product_description' => 'Own Item',
                    'hs_code' => '0101.2100',
                    'uom' => 'NOS',
                    'quantity' => 1,
                    'unit_price' => 100,
                    'tax_rate' => 18,
                ],
            ],
        ], $businessA, $userA->id);

        $this->assertNotEquals($victimCustomer->id, $invoice->customer_id);
        $this->assertEquals($businessA->id, $invoice->customer->business_id);
        $this->assertEquals('Own Buyer', $invoice->buyer_name);
        $this->assertNull($invoice->items->first()->product_id);
    }

    public function test_suspended_super_admin_cannot_access_filament_panel(): void
    {
        $activeAdmin = User::factory()->create([
            'is_super_admin' => true,
            'status' => 'active',
        ]);
        $suspendedAdmin = User::factory()->create([
            'is_super_admin' => true,
            'status' => 'suspended',
        ]);

        $panel = Panel::make()->id('admin');

        $this->assertTrue($activeAdmin->canAccessPanel($panel));
        $this->assertFalse($suspendedAdmin->canAccessPanel($panel));
    }

    public function test_security_headers_are_present_on_http_responses(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy');
    }

    public function test_xlsx_parser_rejects_xxe_doctype_payloads(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'xxe_') . '.xlsx';
        $zip = new ZipArchive();
        $zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><!DOCTYPE foo [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><worksheet><sheetData/></worksheet>');
        $zip->close();

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Disallowed XML entity declaration');
            app(BulkInvoiceSpreadsheetParser::class)->parse($tmpFile, 'xlsx');
        } finally {
            @unlink($tmpFile);
        }
    }

    public function test_csv_report_export_neutralizes_formula_injection(): void
    {
        $user = User::factory()->create();
        $business = $this->makeBusiness('Export Corp');
        $user->businesses()->attach($business->id, ['role' => 'owner']);

        $customer = Customer::create([
            'business_id' => $business->id,
            'name' => '=CMD|"/C calc"!A0',
            'ntn_cnic' => '1234567',
            'province' => 'Punjab',
            'address' => 'Lahore',
            'registration_type' => 'registered',
        ]);

        Invoice::create([
            'business_id' => $business->id,
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-202605-0001',
            'invoice_type' => 'standard',
            'invoice_date' => now('Asia/Karachi')->toDateString(),
            'environment' => 'sandbox',
            'status' => 'accepted',
            'buyer_name' => '=CMD|"/C calc"!A0',
            'buyer_ntn_cnic' => '1234567',
            'buyer_province' => 'Punjab',
            'buyer_type' => 'registered',
            'sales_value_excl_tax' => 1000,
            'sales_tax_amount' => 180,
            'further_tax_amount' => 0,
            'total_invoice_value' => 1180,
            'created_by' => $user->id,
        ]);

        $this->actingAs($user);
        app(TenantServiceInterface::class)->setActiveBusiness($business);

        $response = $this->get(route('tenant.reports', ['export' => 'csv', 'environment' => 'sandbox']));

        $response->assertStatus(200);
        $csvContent = $response->streamedContent();
        $this->assertStringContainsString("'=CMD|", $csvContent);
    }

    public function test_alphanumeric_company_ntn_is_accepted_and_normalized_across_application(): void
    {
        // Unit validation checks
        $this->assertTrue(\App\Services\FbrValidationService::isValidNtnCnic('A123456'));
        $this->assertTrue(\App\Services\FbrValidationService::isValidNtnCnic('a123456'));
        $this->assertTrue(\App\Services\FbrValidationService::isValidNtnCnic('1234567'));
        $this->assertTrue(\App\Services\FbrValidationService::isValidNtnCnic('1234567-8'));
        $this->assertTrue(\App\Services\FbrValidationService::isValidNtnCnic('A123456-7'));
        $this->assertTrue(\App\Services\FbrValidationService::isValidNtnCnic('3530269862297'));
        $this->assertTrue(\App\Services\FbrValidationService::isValidNtnCnic('35302-6986229-7'));
        $this->assertTrue(\App\Services\FbrValidationService::isNtn('A123456'));
        $this->assertTrue(\App\Services\FbrValidationService::isNtn('A123456-7'));
        $this->assertFalse(\App\Services\FbrValidationService::isValidNtnCnic('ABCDEFG'));
        $this->assertFalse(\App\Services\FbrValidationService::isValidNtnCnic('A12345'));
        $this->assertFalse(\App\Services\FbrValidationService::isValidNtnCnic('353026986229A'));
        $this->assertEquals('A123456', \App\Services\FbrValidationService::normalizeNtnCnic(' a123456 '));
        $this->assertEquals('A123456', \App\Services\FbrValidationService::normalizeNtnCnic('a123456-7'));
        $this->assertEquals('1234567', \App\Services\FbrValidationService::normalizeNtnCnic('1234567-8'));
        $this->assertSame(1, preg_match(\App\Services\FbrValidationService::NTN_CNIC_INPUT_REGEX, 'A123456-7'));
        $this->assertSame(1, preg_match(\App\Services\FbrValidationService::NTN_CNIC_INPUT_REGEX, '1234567-8'));

        // Registration flow accepts alphanumeric company NTN and normalizes to uppercase
        $regResponse = $this->post(route('register.post'), [
            'name' => 'Test Company Owner',
            'phone' => '03001234567',
            'email' => 'alphanum-company@example.com',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'business_name' => 'Alpha Testing Pvt Ltd',
            'ntn_cnic' => 'a123456',
            'strn' => '3277876123456',
            'business_address' => 'Lahore',
            'province' => 'Punjab',
            'sector' => 'All Other Sectors',
            'business_natures' => ['Manufacturer'],
        ]);

        $regResponse->assertSessionHasNoErrors();
        $this->assertDatabaseHas('businesses', [
            'name' => 'Alpha Testing Pvt Ltd',
            'ntn_cnic' => 'A123456',
        ]);

        // Customer creation accepts alphanumeric company NTN
        $user = User::factory()->create();
        $business = $this->makeBusiness('Seller Co');
        $user->businesses()->attach($business->id, ['role' => 'owner']);
        $this->actingAs($user);
        app(TenantServiceInterface::class)->setActiveBusiness($business);

        $custResponse = $this->post(route('tenant.customers.store'), [
            'name' => 'Beta Company Pvt Ltd',
            'registration_type' => 'registered',
            'ntn_cnic' => 'A123456',
            'province' => 'Punjab',
            'address' => 'Karachi',
        ]);

        $custResponse->assertSessionHasNoErrors();
        $this->assertDatabaseHas('customers', [
            'business_id' => $business->id,
            'name' => 'Beta Company Pvt Ltd',
            'ntn_cnic' => 'A123456',
        ]);
    }

    public function test_co_owner_super_admins_are_visible_audited_and_locked_against_peer_tampering(): void
    {
        $superAdmin1 = User::factory()->create([
            'name' => 'Partner One',
            'email' => 'partner1@invoicego.pk',
            'is_super_admin' => true,
            'admin_role' => 'super_admin',
            'status' => 'active',
        ]);

        // Create Super Admin 2 via Artisan CLI
        $this->artisan('invoicego:create-super-admin', [
            '--name' => 'Partner Two',
            '--email' => 'partner2@invoicego.pk',
            '--password' => 'PartnerTwoPass123!',
        ])->assertExitCode(0);

        $superAdmin2 = User::where('email', 'partner2@invoicego.pk')->firstOrFail();
        $this->assertTrue($superAdmin2->isSuperAdmin());
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $superAdmin2->id,
            'action' => 'super_admin_provisioned',
        ]);

        // Super Admin can also create another Super Admin via Admin UI without business fields
        $this->actingAs($superAdmin1);
        \Livewire\Livewire::test(\App\Filament\Resources\UserResource\Pages\CreateUser::class)
            ->fillForm([
                'name' => 'Partner Three',
                'email' => 'partner3@invoicego.pk',
                'phone' => '03001234567',
                'status' => 'active',
                'admin_role' => 'super_admin',
                'password' => 'PartnerThreePass123!',
                'password_confirmation' => 'PartnerThreePass123!',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $superAdmin3 = User::where('email', 'partner3@invoicego.pk')->firstOrFail();
        $this->assertTrue($superAdmin3->isSuperAdmin());

        // Super Admin 1 CAN view Staff tab & see Partner Two, and CAN edit own profile
        $this->get('/admin/users?activeTab=staff')
            ->assertStatus(200)
            ->assertSee('Partner Two')
            ->assertSee('Super Admin (Protected)');
        $this->get("/admin/users/{$superAdmin1->id}/edit")->assertStatus(200);

        // Super Admin 1 CANNOT edit, delete, suspend, deactivate, or reset password of Super Admin 2
        $this->assertFalse($superAdmin2->canBeEditedBy($superAdmin1));
        $this->assertFalse($superAdmin2->canBeRestrictedOrDeletedBy($superAdmin1));
        $this->assertFalse($superAdmin1->canBeRestrictedOrDeletedBy($superAdmin1));
        $this->get("/admin/users/{$superAdmin2->id}/edit")->assertStatus(403);

        // Non-super-admin manager cannot view/edit/delete Super Admin or escalate role on CreateUser
        $regularAdmin = User::factory()->create([
            'is_super_admin' => false,
            'admin_role' => 'admin',
            'status' => 'active',
        ]);
        $this->actingAs($regularAdmin);
        $this->assertFalse($superAdmin2->canBeEditedBy($regularAdmin));
        $this->assertFalse($superAdmin2->canBeRestrictedOrDeletedBy($regularAdmin));

        \Livewire\Livewire::test(\App\Filament\Resources\UserResource\Pages\CreateUser::class)
            ->fillForm([
                'business_name' => 'Escalation Test Co',
                'business_type' => 'Company',
                'business_ntn' => '5544332',
                'business_city' => 'Lahore',
                'business_province' => 'Punjab',
                'business_address' => 'Lahore',
                'name' => 'Attempted Escalation',
                'email' => 'escalated@example.com',
                'phone' => '03007778899',
                'status' => 'active',
                'admin_role' => 'super_admin',
                'password' => 'StrongPass123!',
                'password_confirmation' => 'StrongPass123!',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $escalated = User::where('email', 'escalated@example.com')->firstOrFail();
        $this->assertFalse($escalated->isSuperAdmin());
        $this->assertEquals('user', $escalated->effectiveAdminRole());

        // Audit logs remain immutable from Admin Panel
        $this->actingAs($superAdmin1);
        $this->assertFalse(\App\Filament\Resources\ActivityLogResource::canCreate());
        $this->assertFalse(\App\Filament\Resources\ActivityLogResource::canDeleteAny());
    }

    public function test_support_impersonation_is_restricted_exclusively_to_superadmin2_and_is_audited(): void
    {
        $superAdmin1 = User::factory()->create([
            'name' => 'Super Admin 1',
            'email' => 'superadmin@invoicego.pk',
            'is_super_admin' => true,
            'admin_role' => 'super_admin',
            'status' => 'active',
        ]);

        $superAdmin2 = User::factory()->create([
            'name' => 'Super Admin 2',
            'email' => 'superadmin2@invoicego.pk',
            'is_super_admin' => true,
            'admin_role' => 'super_admin',
            'status' => 'active',
        ]);

        $owner = User::factory()->create([
            'name' => 'Client Owner',
            'email' => 'client-owner@example.com',
            'is_super_admin' => false,
            'admin_role' => 'user',
            'status' => 'active',
            'last_login_at' => null,
        ]);

        $business = $this->makeBusiness('Client Co');
        $owner->businesses()->attach($business->id, ['role' => 'owner', 'is_default' => true]);

        // Only superadmin2@invoicego.pk is allowed to impersonate
        $this->assertFalse($superAdmin1->canImpersonateBusinesses());
        $this->assertFalse($owner->canImpersonateBusinesses());
        $this->assertTrue($superAdmin2->canImpersonateBusinesses());

        // Super Admin 1 must NOT see "Login as Business" and gets 403 on POST endpoint
        $this->actingAs($superAdmin1);
        $this->get('/admin/businesses')
            ->assertStatus(200)
            ->assertDontSee('Login as Business');

        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('admin.impersonate.business', $business->uuid))
            ->assertStatus(403);

        // Super Admin 2 CAN see "Login as Business", impersonate, view portal, and return cleanly
        $this->actingAs($superAdmin2);
        $this->get('/admin/businesses')
            ->assertStatus(200)
            ->assertSee('Login as Business');

        $startRes = $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('admin.impersonate.business', $business->uuid));

        $startRes->assertRedirect(route('tenant.dashboard'));
        $this->assertAuthenticatedAs($owner);
        $this->assertNull($owner->fresh()->last_login_at);

        // Support Banner and Return button appear on tenant dashboard
        $this->get(route('tenant.dashboard'))
            ->assertStatus(200)
            ->assertSee('Support Mode:')
            ->assertSee('superadmin2@invoicego.pk')
            ->assertSee('Return to Admin Panel');

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $superAdmin2->id,
            'business_id' => $business->id,
            'action' => 'support_impersonation_started',
        ]);

        // Leaving impersonation restores superadmin2@invoicego.pk and audits exit
        $leaveRes = $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('impersonate.leave'));

        $leaveRes->assertRedirect('/admin/businesses');
        $this->assertAuthenticatedAs($superAdmin2);
        $this->assertFalse(session()->has('impersonator_id'));

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $superAdmin2->id,
            'business_id' => $business->id,
            'action' => 'support_impersonation_ended',
        ]);
    }
}
