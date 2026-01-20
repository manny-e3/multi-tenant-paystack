<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class PaymentGatewayTest extends TestCase
{
    use RefreshDatabase;

    protected $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        // Create a test tenant
        $this->tenant = \App\Models\Tenant::create([
            'name' => 'Test App',
            'app_identifier' => 'test-app',
            'paystack_public_key' => 'pk_test_xxxxx',
            'paystack_secret_key' => 'sk_test_xxxxx',
            'webhook_url' => 'https://test-app.com/webhook',
            'redirect_url' => 'https://test-app.com/callback',
            'is_active' => true,
            'is_test_mode' => true,
        ]);
    }

    public function test_payment_initialization_with_valid_data()
    {
        // Mock Paystack response
        \Http::fake([
            'api.paystack.co/transaction/initialize' => \Http::response([
                'status' => true,
                'message' => 'Authorization URL created',
                'data' => [
                    'authorization_url' => 'https://checkout.paystack.com/test123',
                    'access_code' => 'test_access_code',
                    'reference' => 'TXN_TEST123',
                ],
            ], 200),
        ]);

        $response = $this->postJson('/api/gateway/pay/initialize', [
            'app_id' => 'test-app',
            'email' => 'test@example.com',
            'amount' => 5000,
            'currency' => 'NGN',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'message' => 'Transaction initialized successfully',
            ])
            ->assertJsonStructure([
                'data' => [
                    'authorization_url',
                    'access_code',
                    'reference',
                ],
            ]);

        // Verify transaction was created in database
        $this->assertDatabaseHas('transactions', [
            'tenant_id' => $this->tenant->id,
            'email' => 'test@example.com',
            'amount' => 5000,
            'status' => 'pending',
        ]);
    }

    public function test_payment_initialization_fails_with_invalid_app_id()
    {
        $response = $this->postJson('/api/gateway/pay/initialize', [
            'app_id' => 'invalid-app',
            'email' => 'test@example.com',
            'amount' => 5000,
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'status' => false,
            ]);
    }

    public function test_payment_initialization_validates_required_fields()
    {
        $response = $this->postJson('/api/gateway/pay/initialize', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['app_id', 'email', 'amount']);
    }

    public function test_callback_verifies_and_updates_transaction()
    {
        // Create a pending transaction
        $transaction = \App\Models\Transaction::create([
            'tenant_id' => $this->tenant->id,
            'reference' => 'TXN_CALLBACK_TEST',
            'email' => 'test@example.com',
            'amount' => 5000,
            'currency' => 'NGN',
            'status' => 'pending',
        ]);

        // Mock Paystack verification response
        \Http::fake([
            'api.paystack.co/transaction/verify/*' => \Http::response([
                'status' => true,
                'message' => 'Verification successful',
                'data' => [
                    'status' => 'success',
                    'reference' => 'TXN_CALLBACK_TEST',
                    'amount' => 500000,
                    'channel' => 'card',
                ],
            ], 200),
        ]);

        $response = $this->get('/api/gateway/pay/callback?reference=TXN_CALLBACK_TEST');

        // Should redirect to tenant's redirect URL
        $response->assertRedirect();
        $this->assertStringContainsString($this->tenant->redirect_url, $response->headers->get('Location'));

        // Verify transaction was updated
        $transaction->refresh();
        $this->assertEquals('successful', $transaction->status);
        $this->assertNotNull($transaction->paid_at);
    }

    public function test_webhook_validates_signature()
    {
        $transaction = \App\Models\Transaction::create([
            'tenant_id' => $this->tenant->id,
            'reference' => 'TXN_WEBHOOK_TEST',
            'email' => 'test@example.com',
            'amount' => 5000,
            'currency' => 'NGN',
            'status' => 'pending',
        ]);

        $payload = json_encode([
            'event' => 'charge.success',
            'data' => [
                'reference' => 'TXN_WEBHOOK_TEST',
                'status' => 'success',
                'amount' => 500000,
                'channel' => 'card',
            ],
        ]);

        // Invalid signature
        $response = $this->postJson('/api/gateway/webhook/paystack', json_decode($payload, true), [
            'x-paystack-signature' => 'invalid_signature',
        ]);

        $response->assertStatus(401);
    }

    public function test_webhook_processes_charge_success_event()
    {
        $transaction = \App\Models\Transaction::create([
            'tenant_id' => $this->tenant->id,
            'reference' => 'TXN_WEBHOOK_SUCCESS',
            'email' => 'test@example.com',
            'amount' => 5000,
            'currency' => 'NGN',
            'status' => 'pending',
        ]);

        $payload = json_encode([
            'event' => 'charge.success',
            'data' => [
                'reference' => 'TXN_WEBHOOK_SUCCESS',
                'status' => 'success',
                'amount' => 500000,
                'channel' => 'card',
            ],
        ]);

        // Generate valid signature
        $signature = hash_hmac('sha512', $payload, $this->tenant->paystack_secret_key);

        // Mock HTTP for forwarding to tenant
        \Http::fake();

        $response = $this->postJson('/api/gateway/webhook/paystack', json_decode($payload, true), [
            'x-paystack-signature' => $signature,
        ]);

        $response->assertStatus(200);

        // Verify transaction was updated
        $transaction->refresh();
        $this->assertEquals('successful', $transaction->status);
        $this->assertTrue($transaction->webhook_processed);
        $this->assertNotNull($transaction->paid_at);
    }

    public function test_webhook_idempotency_prevents_duplicate_processing()
    {
        $transaction = \App\Models\Transaction::create([
            'tenant_id' => $this->tenant->id,
            'reference' => 'TXN_IDEMPOTENT',
            'email' => 'test@example.com',
            'amount' => 5000,
            'currency' => 'NGN',
            'status' => 'successful',
            'webhook_processed' => true,
        ]);

        $payload = json_encode([
            'event' => 'charge.success',
            'data' => [
                'reference' => 'TXN_IDEMPOTENT',
                'status' => 'success',
            ],
        ]);

        $signature = hash_hmac('sha512', $payload, $this->tenant->paystack_secret_key);

        \Http::fake();

        $response = $this->postJson('/api/gateway/webhook/paystack', json_decode($payload, true), [
            'x-paystack-signature' => $signature,
        ]);

        $response->assertStatus(200)
            ->assertJson(['message' => 'Already processed']);
    }
}
