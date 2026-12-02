<?php

namespace App\Services\Payment;

use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class StripeGateway implements PaymentGatewayInterface
{
    public function gatewayName(): string
    {
        return 'stripe';
    }

    public function isConfigured(): bool
    {
        return filled(config('services.stripe.secret'));
    }

    public function createOrder(Payment $payment): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Stripe test credentials are not configured in environment.');
        }

        $amountCents = (int) round(((float) $payment->amount) * 100);
        $frontendUrl = rtrim((string) config('app.url'), '/');

        $response = Http::withToken((string) config('services.stripe.secret'))
            ->asForm()
            ->timeout(15)
            ->post('https://api.stripe.com/v1/checkout/sessions', [
                'mode' => 'payment',
                'success_url' => "{$frontendUrl}/payments?status=success&reference={$payment->reference}",
                'cancel_url' => "{$frontendUrl}/payments?status=cancelled&reference={$payment->reference}",
                'client_reference_id' => $payment->reference,
                'line_items[0][price_data][currency]' => strtolower($payment->currency),
                'line_items[0][price_data][product_data][name]' => "Call Force AI ({$payment->credits} credits)",
                'line_items[0][price_data][unit_amount]' => $amountCents,
                'line_items[0][quantity]' => 1,
                'metadata[payment_reference]' => $payment->reference,
                'metadata[organization_id]' => (string) $payment->organization_id,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Failed to create Stripe checkout session: ' . $response->body());
        }

        $session = $response->json();

        return [
            'mode' => 'stripe_test',
            'gateway_order_id' => $session['id'] ?? null,
            'checkout_payload' => [
                'session_id' => $session['id'] ?? null,
                'checkout_url' => $session['url'] ?? null,
                'publishable_key' => config('services.stripe.key'),
                'amount' => $amountCents,
                'currency' => strtoupper($payment->currency),
                'reference' => $payment->reference,
            ],
        ];
    }

    public function verifyAndParseWebhook(string $rawPayload, array $headers): array
    {
        $secret = (string) config('services.stripe.webhook_secret');
        $sigHeader = (string) ($headers['stripe-signature'][0] ?? $headers['Stripe-Signature'][0] ?? '');

        if ($secret === '') {
            throw new RuntimeException('Stripe webhook secret is not configured.');
        }

        if ($sigHeader === '') {
            throw new InvalidWebhookSignatureException('Missing Stripe-Signature header.');
        }

        $parts = [];
        foreach (explode(',', $sigHeader) as $segment) {
            [$k, $v] = array_pad(explode('=', trim($segment), 2), 2, null);
            if ($k && $v) {
                $parts[$k][] = $v;
            }
        }

        $timestamp = $parts['t'][0] ?? null;
        $signatures = $parts['v1'] ?? [];

        if (! $timestamp || empty($signatures)) {
            throw new InvalidWebhookSignatureException('Malformed Stripe-Signature header.');
        }

        if (abs(time() - (int) $timestamp) > 300) {
            throw new InvalidWebhookSignatureException('Stripe webhook timestamp outside tolerance.');
        }

        $signedPayload = "{$timestamp}.{$rawPayload}";
        $expected = hash_hmac('sha256', $signedPayload, $secret);
        $valid = false;
        foreach ($signatures as $sig) {
            if (hash_equals($expected, $sig)) {
                $valid = true;
                break;
            }
        }

        if (! $valid) {
            throw new InvalidWebhookSignatureException('Invalid Stripe webhook signature.');
        }

        $payload = json_decode($rawPayload, true);
        if (! is_array($payload)) {
            throw new RuntimeException('Invalid JSON webhook payload.');
        }

        $eventType = (string) ($payload['type'] ?? '');
        $object = $payload['data']['object'] ?? [];

        return [
            'event_id' => (string) ($payload['id'] ?? sha1($rawPayload)),
            'event_type' => $eventType,
            'payment_reference' => $object['metadata']['payment_reference'] ?? $object['client_reference_id'] ?? null,
            'gateway_order_id' => $object['id'] ?? null,
            'gateway_payment_id' => $object['payment_intent'] ?? $object['id'] ?? null,
            'amount_minor' => (int) ($object['amount_total'] ?? $object['amount'] ?? 0),
            'currency' => strtoupper((string) ($object['currency'] ?? 'INR')),
            'paid' => in_array($eventType, ['checkout.session.completed', 'payment_intent.succeeded'], true),
            'raw' => $payload,
        ];
    }
}
