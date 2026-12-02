<?php

namespace App\Services\Payment;

use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class RazorpayGateway implements PaymentGatewayInterface
{
    public function gatewayName(): string
    {
        return 'razorpay';
    }

    public function isConfigured(): bool
    {
        return filled(config('services.razorpay.key_id'))
            && filled(config('services.razorpay.key_secret'));
    }

    public function createOrder(Payment $payment): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Razorpay test credentials are not configured in environment.');
        }

        $amountPaise = (int) round(((float) $payment->amount) * 100);

        $response = Http::withBasicAuth(
            (string) config('services.razorpay.key_id'),
            (string) config('services.razorpay.key_secret')
        )
            ->timeout(15)
            ->post('https://api.razorpay.com/v1/orders', [
                'amount' => $amountPaise,
                'currency' => strtoupper($payment->currency),
                'receipt' => $payment->reference,
                'notes' => [
                    'payment_reference' => $payment->reference,
                    'organization_id' => (string) $payment->organization_id,
                    'package_id' => (string) $payment->package_id,
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Failed to create Razorpay order: ' . $response->body());
        }

        $order = $response->json();

        return [
            'mode' => 'razorpay_test',
            'gateway_order_id' => $order['id'] ?? null,
            'checkout_payload' => [
                'key' => config('services.razorpay.key_id'),
                'order_id' => $order['id'] ?? null,
                'amount' => $amountPaise,
                'currency' => strtoupper($payment->currency),
                'name' => config('app.name'),
                'description' => "Credit Package ({$payment->credits} credits)",
                'reference' => $payment->reference,
            ],
        ];
    }

    public function verifyClientSignature(string $orderId, string $paymentId, string $signature): bool
    {
        $secret = (string) config('services.razorpay.key_secret');
        if ($secret === '' || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', "{$orderId}|{$paymentId}", $secret);

        return hash_equals($expected, $signature);
    }

    public function verifyAndParseWebhook(string $rawPayload, array $headers): array
    {
        $secret = (string) config('services.razorpay.webhook_secret');
        $signature = (string) ($headers['x-razorpay-signature'][0] ?? $headers['X-Razorpay-Signature'][0] ?? '');

        if ($secret === '') {
            throw new RuntimeException('Razorpay webhook secret is not configured.');
        }

        if ($signature === '') {
            throw new InvalidWebhookSignatureException('Missing X-Razorpay-Signature header.');
        }

        $expected = hash_hmac('sha256', $rawPayload, $secret);
        if (! hash_equals($expected, $signature)) {
            throw new InvalidWebhookSignatureException('Invalid Razorpay webhook signature.');
        }

        $payload = json_decode($rawPayload, true);
        if (! is_array($payload)) {
            throw new RuntimeException('Invalid JSON webhook payload.');
        }

        $eventType = (string) ($payload['event'] ?? '');
        $entity = $payload['payload']['payment']['entity'] ?? [];
        $eventId = (string) ($headers['x-razorpay-event-id'][0] ?? $payload['event_id'] ?? ($eventType . ':' . ($entity['id'] ?? sha1($rawPayload))));

        return [
            'event_id' => $eventId,
            'event_type' => $eventType,
            'payment_reference' => $entity['notes']['payment_reference'] ?? null,
            'gateway_order_id' => $entity['order_id'] ?? null,
            'gateway_payment_id' => $entity['id'] ?? null,
            'amount_minor' => (int) ($entity['amount'] ?? 0),
            'currency' => strtoupper((string) ($entity['currency'] ?? 'INR')),
            'paid' => in_array($eventType, ['payment.captured', 'order.paid'], true),
            'raw' => $payload,
        ];
    }
}
