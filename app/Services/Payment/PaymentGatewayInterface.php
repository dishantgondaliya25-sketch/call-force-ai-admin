<?php

namespace App\Services\Payment;

use App\Models\Payment;

interface PaymentGatewayInterface
{
    public function gatewayName(): string;

    public function isConfigured(): bool;

    /**
     * Create a test order/session on the gateway or local demo adapter.
     *
     * @return array<string, mixed>
     */
    public function createOrder(Payment $payment): array;

    /**
     * Verify webhook cryptographic signature and extract normalized payment event payload.
     *
     * @return array{
     *     event_id: string,
     *     event_type: string,
     *     payment_reference: ?string,
     *     gateway_order_id: ?string,
     *     gateway_payment_id: ?string,
     *     amount_minor: int,
     *     currency: string,
     *     paid: bool,
     *     raw: array<string, mixed>
     * }
     */
    public function verifyAndParseWebhook(string $rawPayload, array $headers): array;
}
