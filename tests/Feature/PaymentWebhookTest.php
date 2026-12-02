<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Organization;
use App\Models\Package;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.razorpay.webhook_secret' => 'test_razorpay_webhook_secret']);
    }

    public function test_razorpay_webhook_rejects_invalid_signature(): void
    {
        $payload = json_encode([
            'event' => 'payment.captured',
            'event_id' => 'evt_invalid_1',
            'payload' => ['payment' => ['entity' => ['id' => 'pay_123', 'amount' => 99900, 'currency' => 'INR']]],
        ]);

        $response = $this->postJson('/api/v1/webhooks/payments/razorpay', json_decode($payload, true), [
            'X-Razorpay-Signature' => 'tampered_signature',
        ]);

        $response->assertStatus(400);
    }

    public function test_duplicate_razorpay_webhook_is_idempotent_and_credits_wallet_only_once(): void
    {
        $org = Organization::factory()->create(['wallet_balance' => 100.00]);
        $package = Package::factory()->create(['price' => 999.00, 'currency' => 'INR', 'credits' => 1000]);
        $payment = Payment::create([
            'organization_id' => $org->id,
            'package_id' => $package->id,
            'reference' => 'PAY-TEST1001',
            'gateway' => 'razorpay',
            'gateway_order_id' => 'order_test_1',
            'amount' => 999.00,
            'currency' => 'INR',
            'credits' => 1000,
            'status' => PaymentStatus::PENDING->value,
        ]);

        $body = json_encode([
            'event' => 'payment.captured',
            'event_id' => 'evt_unique_1001',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_rzp_1001',
                        'order_id' => 'order_test_1',
                        'amount' => 99900,
                        'currency' => 'INR',
                        'notes' => [
                            'payment_reference' => 'PAY-TEST1001',
                        ],
                    ],
                ],
            ],
        ]);

        $signature = hash_hmac('sha256', $body, 'test_razorpay_webhook_secret');

        $first = $this->call('POST', '/api/v1/webhooks/payments/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $signature,
        ], $body);

        $first->assertOk()->assertJsonPath('status', 'credited');

        $second = $this->call('POST', '/api/v1/webhooks/payments/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $signature,
        ], $body);

        $second->assertOk()->assertJsonPath('status', 'duplicate_ignored');

        $org->refresh();
        $payment->refresh();

        $this->assertEquals(1100.00, (float) $org->wallet_balance);
        $this->assertEquals(PaymentStatus::PAID->value, $payment->status);
        $this->assertDatabaseCount('wallet_transactions', 1);
        $this->assertDatabaseCount('webhook_events', 1);
    }

    public function test_support_role_cannot_access_payments(): void
    {
        $support = User::factory()->create(['role' => UserRole::SUPPORT->value]);
        $this->actingAs($support, 'sanctum')->getJson('/api/v1/payments')->assertStatus(403);
        $this->actingAs($support, 'sanctum')->postJson('/api/v1/payments/checkout', [])->assertStatus(403);
    }
}
