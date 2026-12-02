<?php

namespace App\Services\Payment;

use App\Models\Payment;
use Illuminate\Support\Str;

/**
 * Clearly separated Local Demo Payment Adapter used only when real Razorpay/Stripe
 * test credentials are unavailable or when local demo checkout is explicitly selected.
 */
class LocalDemoGateway implements PaymentGatewayInterface
{
    public function gatewayName(): string
    {
        return 'demo';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function createOrder(Payment $payment): array
    {
        $orderId = 'demo_order_' . Str::lower(Str::random(12));

        return [
            'mode' => 'local_demo',
            'gateway_order_id' => $orderId,
            'checkout_payload' => [
                'is_demo' => true,
                'notice' => 'Local Demo Payment Adapter active (no real gateway credentials configured).',
                'order_id' => $orderId,
                'amount' => (int) round(((float) $payment->amount) * 100),
                'currency' => strtoupper($payment->currency),
                'reference' => $payment->reference,
            ],
        ];
    }

    public function verifyAndParseWebhook(string $rawPayload, array $headers): array
    {
        throw new InvalidWebhookSignatureException('Local demo adapter does not process real gateway webhooks.');
    }
}
