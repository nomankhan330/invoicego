<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\SandboxScenario;
use App\Models\User;
use App\Services\Contracts\TenantServiceInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FbrAndSandboxRedesignTest extends TestCase
{
    use RefreshDatabase;

    protected function createBusiness(): Business
    {
        return Business::create([
            'name' => 'Test Business',
            'ntn_cnic' => '1234125',
            'strn' => '9988776655',
            'province' => 'Punjab',
            'address' => 'Test Address',
            'sector' => 'All Other Sectors',
            'business_natures' => ['Manufacturer'],
            'status' => 'approved',
            'current_environment' => 'sandbox',
            'production_submissions_enabled' => false,
            'fbr_sandbox_url' => 'https://gw.fbr.gov.pk/di_data/v1/di/postinvoicedata_sb',
            'fbr_sandbox_validation_url' => 'https://gw.fbr.gov.pk/di_data/v1/di/validatedata_sb',
            'fbr_sandbox_token' => 'test-sandbox-token',
        ]);
    }

    public function test_sandbox_scenarios_screen_renders_with_redesigned_layout_and_json_tab(): void
    {
        $user = User::factory()->create();
        $business = $this->createBusiness();
        $user->businesses()->attach($business->id, ['role' => 'owner']);

        $scenario = SandboxScenario::create([
            'scenario_code' => 'SN001',
            'title' => 'Standard Rate Sale to Registered Buyer',
            'description' => 'Test scenario 1',
            'payload_template' => [
                'InvoiceType' => 'Standard',
                'InvoiceDate' => '2026-11-23',
                'SellerNTN' => '1234125',
                'BuyerNTN' => '7654321',
                'BuyerName' => 'Alpha Corp',
                'Items' => [
                    [
                        'ItemCode' => 'ITEM01',
                        'ItemDescription' => 'Test Item',
                        'Quantity' => 1,
                        'SaleValue' => 1000,
                        'TaxRate' => 18,
                        'SalesTax' => 180,
                    ]
                ]
            ],
            'expected_outcome' => 'success',
            'is_mandatory' => true,
        ]);

        $this->actingAs($user);
        app(TenantServiceInterface::class)->setActiveBusiness($business);

        $response = $this->get(route('tenant.sandbox-scenarios'));

        $response->assertStatus(200);
        $response->assertSee('Sandbox scenarios');
        $response->assertSee('SN001');
        $response->assertSee('Reset to template');
        $response->assertSee('Form');
        $response->assertSee('JSON');
        $response->assertSee('Check schema & preview request');
        $response->assertSee('Validate with FBR sandbox');
        $response->assertSee('Validate & submit to sandbox');
        $response->assertSee('Attempt history');
    }

    public function test_sandbox_scenario_can_be_validated_with_custom_json_payload(): void
    {
        Http::fake([
            'https://gw.fbr.gov.pk/*' => Http::response([
                'Status' => 'Valid',
                'Message' => 'Invoice payload conforms to FBR schema',
            ], 200),
        ]);

        $user = User::factory()->create();
        $business = $this->createBusiness();
        $user->businesses()->attach($business->id, ['role' => 'owner']);

        $scenario = SandboxScenario::create([
            'scenario_code' => 'SN001',
            'title' => 'Standard Rate Sale to Registered Buyer',
            'description' => 'Test scenario 1',
            'payload_template' => ['InvoiceType' => 'Standard'],
            'expected_outcome' => 'success',
            'is_mandatory' => true,
        ]);

        $this->actingAs($user);
        app(TenantServiceInterface::class)->setActiveBusiness($business);

        $customPayload = [
            'InvoiceType' => 'Standard',
            'SellerNTN' => '1234125',
            'BuyerNTN' => '7654321',
            'CustomField' => 'EditedInJsonTab',
        ];

        $response = $this->postJson(route('tenant.sandbox-scenarios.validate', $scenario->id), [
            'custom_payload' => json_encode($customPayload),
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);
        $response->assertJsonPath('details.scenario', 'SN001');
    }

    public function test_fbr_integration_screen_renders_with_exact_layout(): void
    {
        $user = User::factory()->create();
        $business = $this->createBusiness();
        $user->businesses()->attach($business->id, ['role' => 'owner']);

        $this->actingAs($user);
        app(TenantServiceInterface::class)->setActiveBusiness($business);

        $response = $this->get(route('tenant.fbr-integration'));

        $response->assertStatus(200);
        $response->assertSee('FBR integration');
        $response->assertSee('Active Environment:');
        $response->assertSee('SANDBOX (Testing)');
        $response->assertSee('ACTIVE ENV');
        $response->assertSee('test-sandbox-token');
        $response->assertSee('SANDBOX');
        $response->assertSee('Sandbox credentials');
        $response->assertSee('Sandbox URL (post)');
        $response->assertSee('Sandbox validation URL');
        $response->assertSee('Sandbox token / API key');
        $response->assertSee('PRODUCTION');
        $response->assertSee('Production credentials');
        $response->assertSee('Production URL (post)');
        $response->assertSee('Production validation URL');
        $response->assertSee('Production token / API key');
        $response->assertSee('Production submission');
        $response->assertSee('Enable production');
        $response->assertSee('Recent FBR calls');
    }

    public function test_fbr_sandbox_credentials_can_be_saved_and_verified(): void
    {
        Http::fake([
            'https://gw.fbr.gov.pk/*' => Http::response(['status' => 'OK'], 200),
        ]);

        $user = User::factory()->create();
        $business = $this->createBusiness();
        $user->businesses()->attach($business->id, ['role' => 'owner']);

        $this->actingAs($user);
        app(TenantServiceInterface::class)->setActiveBusiness($business);

        $response = $this->post(route('tenant.fbr-integration.sandbox.save'), [
            'fbr_sandbox_url' => 'https://gw.fbr.gov.pk/di_data/v1/di/postinvoicedata_sb',
            'fbr_sandbox_validation_url' => 'https://gw.fbr.gov.pk/di_data/v1/di/validatedata_sb',
            'fbr_sandbox_token' => 'updated-sb-token-123',
        ]);

        $response->assertRedirect(route('tenant.fbr-integration'));
        $business->refresh();
        $this->assertEquals('updated-sb-token-123', $business->fbr_sandbox_token);

        // Verify Sandbox connection
        $verifyResponse = $this->post(route('tenant.fbr-integration.sandbox.verify'));
        $verifyResponse->assertRedirect(route('tenant.fbr-integration'));
        $business->refresh();
        $this->assertEquals('connected', $business->sandbox_connection_status);
        $this->assertNotNull($business->sandbox_verified_at);

        $pageAfterVerify = $this->get(route('tenant.fbr-integration'));
        $pageAfterVerify->assertStatus(200);
        $pageAfterVerify->assertSee('updated-sb-token-123');
        $pageAfterVerify->assertSee('Connected &amp; Verified', false);
    }

    public function test_fbr_production_submission_toggle(): void
    {
        $user = User::factory()->create();
        $business = $this->createBusiness();
        $business->update([
            'production_submissions_enabled' => false,
            'fbr_production_token' => 'prod-token',
        ]);
        $user->businesses()->attach($business->id, ['role' => 'owner']);

        $this->actingAs($user);
        app(TenantServiceInterface::class)->setActiveBusiness($business);

        $response = $this->post(route('tenant.fbr-integration.production.toggle'), [
            'enable' => 1,
        ]);

        $response->assertRedirect(route('tenant.fbr-integration'));
        $business->refresh();
        $this->assertTrue((bool)$business->production_submissions_enabled);
        $this->assertEquals('production', $business->current_environment);

        // Disable
        $this->post(route('tenant.fbr-integration.production.toggle'), [
            'enable' => 0,
        ]);
        $business->refresh();
        $this->assertFalse((bool)$business->production_submissions_enabled);
        $this->assertEquals('sandbox', $business->current_environment);
    }

    public function test_official_28_fbr_sandbox_scenarios_match_scenario_data_specification(): void
    {
        $this->seed(\Database\Seeders\SandboxScenarioSeeder::class);

        $this->assertEquals(28, SandboxScenario::count());

        $sn001 = SandboxScenario::where('scenario_code', 'SN001')->firstOrFail();
        $this->assertEquals('Sale of Standard Rate Goods to Registered Buyers', $sn001->title);
        $this->assertEquals('Registered', $sn001->sample_payload['buyerRegistrationType']);
        $this->assertEquals('2046004', $sn001->sample_payload['buyerNTNCNIC']);
        $this->assertEquals('Numbers, pieces, units', $sn001->sample_payload['items'][0]['uoM']);
        $this->assertEquals(180, $sn001->sample_payload['items'][0]['salesTaxApplicable']);
        $this->assertSame('', $sn001->sample_payload['items'][0]['extraTax']);
        $this->assertEquals('Goods at standard rate (default)', $sn001->sample_payload['items'][0]['saleType']);

        $sn003 = SandboxScenario::where('scenario_code', 'SN003')->firstOrFail();
        $this->assertEquals('7214.1010', $sn003->sample_payload['items'][0]['hsCode']);
        $this->assertEquals('MT', $sn003->sample_payload['items'][0]['uoM']);
        $this->assertEquals(36900, $sn003->sample_payload['items'][0]['salesTaxApplicable']);
        $this->assertEquals('Steel melting and re-rolling', $sn003->sample_payload['items'][0]['saleType']);

        $sn006 = SandboxScenario::where('scenario_code', 'SN006')->firstOrFail();
        $this->assertEquals('Exempt', $sn006->sample_payload['items'][0]['rate']);
        $this->assertEquals('6th Schd Table I', $sn006->sample_payload['items'][0]['sroScheduleNo']);
        $this->assertEquals('100', $sn006->sample_payload['items'][0]['sroItemSerialNo']);

        $sn022 = SandboxScenario::where('scenario_code', 'SN022')->firstOrFail();
        $this->assertEquals('3104.2000', $sn022->sample_payload['items'][0]['hsCode']);
        $this->assertEquals('18% along with rupees 60 per kilogram', $sn022->sample_payload['items'][0]['rate']);
        $this->assertEquals('KG', $sn022->sample_payload['items'][0]['uoM']);
        $this->assertEquals(78, $sn022->sample_payload['items'][0]['salesTaxApplicable']);
        $this->assertEquals('Potassium Chlorate', $sn022->sample_payload['items'][0]['saleType']);

        $sn028 = SandboxScenario::where('scenario_code', 'SN028')->firstOrFail();
        $this->assertEquals('Sale of Goods at Reduced Rate to End Consumers by Retailers', $sn028->title);
        $this->assertEquals(99.01, $sn028->sample_payload['items'][0]['valueSalesExcludingST']);
        $this->assertEquals(0.99, $sn028->sample_payload['items'][0]['salesTaxApplicable']);
        $this->assertEquals('82', $sn028->sample_payload['items'][0]['sroItemSerialNo']);
    }

    public function test_sandbox_scenario_run_endpoint_returns_json_for_fetch_requests(): void
    {
        $this->seed(\Database\Seeders\SandboxScenarioSeeder::class);

        $user = User::factory()->create();
        $business = $this->createBusiness();
        $user->businesses()->attach($business->id, ['role' => 'owner']);

        $this->actingAs($user);
        app(TenantServiceInterface::class)->setActiveBusiness($business);

        $response = $this->postJson(route('tenant.sandbox-scenarios.run', 'SN001'), [
            'payload' => json_encode(['scenarioId' => 'SN001']),
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);
        $response->assertJsonPath('result.scenario_code', 'SN001');
    }

    public function test_live_fbr_verify_connection_shows_real_401_errors(): void
    {
        config(['services.fbr.use_simulator' => false]);

        Http::fake([
            'https://gw.fbr.gov.pk/pdi/v1/provinces' => Http::response([
                'fault' => [
                    'code' => 900901,
                    'message' => 'Invalid Credentials',
                    'description' => 'Access failure for API: /pdi/v1',
                ],
            ], 401),
        ]);

        $user = User::factory()->create();
        $business = $this->createBusiness();
        $user->businesses()->attach($business->id, ['role' => 'owner']);

        $this->actingAs($user);
        app(TenantServiceInterface::class)->setActiveBusiness($business);

        $response = $this->post(route('tenant.fbr-integration.sandbox.verify'), [
            'sandbox_token' => 'wrong-token-123',
        ]);

        $response->assertRedirect(route('tenant.fbr-integration'));
        $response->assertSessionHas('error');
        $response->assertSessionHas('fbr_http_status', 401);
        $response->assertSessionHas('fbr_errors');
        $this->assertStringContainsString('Invalid Credentials', implode(' ', session('fbr_errors')));

        $business->refresh();
        $this->assertEquals('failed', $business->sandbox_connection_status);
    }

    public function test_live_fbr_sandbox_submit_returns_real_invoice_number_and_all_item_errors(): void
    {
        config(['services.fbr.use_simulator' => false]);
        $this->seed(\Database\Seeders\SandboxScenarioSeeder::class);

        $user = User::factory()->create();
        $business = $this->createBusiness();
        $user->businesses()->attach($business->id, ['role' => 'owner']);

        $this->actingAs($user);
        app(TenantServiceInterface::class)->setActiveBusiness($business);

        Http::fake([
            'https://gw.fbr.gov.pk/di_data/v1/di/postinvoicedata_sb' => Http::sequence()
                ->push([
                    'invoiceNumber' => '',
                    'dated' => '2026-11-24 15:30:00',
                    'validationResponse' => [
                        'statusCode' => '01',
                        'status' => 'Invalid',
                        'errorCode' => '0003',
                        'error' => 'Seller NTN/CNIC is not registered for Digital Invoicing',
                        'invoiceStatuses' => [
                            [
                                'itemSNo' => '1',
                                'statusCode' => '01',
                                'status' => 'Invalid',
                                'errorCode' => '0052',
                                'error' => 'Provided HS Code does not match UoM',
                            ],
                        ],
                    ],
                ], 200)
                ->push([
                    'invoiceNumber' => '1234125DI1795515999001',
                    'dated' => '2026-11-24 15:35:00',
                    'validationResponse' => [
                        'statusCode' => '00',
                        'status' => 'Valid',
                        'error' => '',
                        'invoiceStatuses' => [
                            [
                                'itemSNo' => '1',
                                'statusCode' => '00',
                                'status' => 'Valid',
                                'invoiceNo' => '1234125DI1795515999001-1',
                                'errorCode' => '',
                                'error' => '',
                            ],
                        ],
                    ],
                ], 200),
        ]);

        // 1. Live FBR rejection with header + item-level errors
        $failRes = $this->postJson(route('tenant.sandbox-scenarios.run', 'SN001'), [
            'payload' => json_encode(['scenarioId' => 'SN001']),
        ]);

        $failRes->assertStatus(200);
        $failRes->assertJson(['success' => false, 'http_status' => 200]);
        $errors = $failRes->json('errors');
        $this->assertCount(2, $errors);
        $this->assertStringContainsString('0003', $errors[0]);
        $this->assertStringContainsString('0052', $errors[1]);

        // 2. Live FBR acceptance with real invoiceNumber
        $okRes = $this->postJson(route('tenant.sandbox-scenarios.run', 'SN001'), [
            'payload' => json_encode(['scenarioId' => 'SN001']),
        ]);

        $okRes->assertStatus(200);
        $okRes->assertJson([
            'success' => true,
            'invoice_number' => '1234125DI1795515999001',
        ]);
    }

    public function test_malformed_trailing_comma_fbr_200_error_and_missing_invoice_number_are_strictly_rejected(): void
    {
        config(['services.fbr.use_simulator' => false]);
        $this->seed(\Database\Seeders\SandboxScenarioSeeder::class);

        $user = User::factory()->create();
        $business = $this->createBusiness();
        $user->businesses()->attach($business->id, ['role' => 'owner']);

        $this->actingAs($user);
        app(TenantServiceInterface::class)->setActiveBusiness($business);

        // Exact malformed trailing-comma JSON returned by live FBR PRAL gateway for SN011
        $malformedTrailingCommaBody = "{\n\t\"dated\": \"2026-11-30 15:11:31\",\n\t\"validationResponse\": {\"statusCode\":\"01\",\"status\":\"Invalid\",\"errorCode\":\"0012\",\"error\":\"Provided buyer registration type is not valid.\",\"invoiceStatuses\":null},\n\t\"sourceInvoiceNo\":\"\",\n}";

        Http::fake([
            'https://gw.fbr.gov.pk/di_data/v1/di/postinvoicedata_sb' => Http::sequence()
                ->push($malformedTrailingCommaBody, 200, ['Content-Type' => 'application/json'])
                ->push([
                    'invoiceNumber' => '',
                    'dated' => '2026-11-30 15:12:00',
                    'validationResponse' => [
                        'statusCode' => '00',
                        'status' => 'Valid',
                        'error' => '',
                    ],
                ], 200),
        ]);

        // 1. Malformed trailing-comma HTTP 200 with statusCode 01 must be REJECTED and parsed cleanly
        $res1 = $this->postJson(route('tenant.sandbox-scenarios.run', 'SN011'), [
            'payload' => json_encode(['scenarioId' => 'SN011']),
        ]);

        $res1->assertStatus(200);
        $res1->assertJson([
            'success' => false,
            'http_status' => 200,
            'invoice_number' => null,
        ]);
        $this->assertStringContainsString('0012', implode(' ', $res1->json('errors') ?? []));
        $this->assertDatabaseHas('business_sandbox_progress', [
            'business_id' => $business->id,
            'status' => 'failed',
        ]);

        // 2. HTTP 200 without official FBR invoiceNumber must ALSO be locked/rejected (no fake FBR-SB-... fallback)
        $res2 = $this->postJson(route('tenant.sandbox-scenarios.run', 'SN011'), [
            'payload' => json_encode(['scenarioId' => 'SN011']),
        ]);

        $res2->assertStatus(200);
        $res2->assertJson([
            'success' => false,
            'http_status' => 200,
            'invoice_number' => null,
        ]);
        $this->assertStringContainsString('without an official FBR Invoice Number', implode(' ', $res2->json('errors') ?? []));
    }
}
