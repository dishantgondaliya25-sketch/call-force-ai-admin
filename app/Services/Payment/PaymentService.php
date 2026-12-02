<?php

namespace App\Services\Payment;

use App\Enums\PaymentStatus;
use App\Models\Organization;
use App\Models\Package;
use App\Models\Payment;
use App\Models\WalletTransaction;
use App\Models\WebhookEvent;
use App\Services\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class PaymentService
{
    public function __construct(
        private readonly RazorpayGateway $razorpay,
        private readonly StripeGateway $stripe,
        private readonly LocalDemoGateway $demo,
    ) {
    }

    public function resolveGateway(?string $requested = null): PaymentGatewayInterface
    {
        $choice = $requested ?: (string) config('services.payment.default_gateway', 'razorpay');

        return match ($choice) {
            'razorpay' => $this->razorpay->isConfigured() ? $this->razorpay : $this->demo,
            'stripe' => $this->stripe->isConfigured() ? $this->stripe : $this->demo,
            'demo' => $this->demo,
            default => throw new RuntimeException("Unsupported payment gateway: {$choice}"),
        };
    }

    public function resolveWebhookGateway(string $gateway): PaymentGatewayInterface
    {
        return match ($gateway) {
            'razorpay' => $this->razorpay,
            'stripe' => $this->stripe,
            default => throw new InvalidWebhookSignatureException("Webhook verification is not supported for gateway: {$gateway}"),
        };
    }

    public function initiateCheckout(Organization $organization, Package $package, ?int $userId, ?string $requestedGateway = null): array
    {
        $gateway = $this->resolveGateway($requestedGateway);

        $payment = Payment::create([
            'organization_id' => $organization->id,
            'package_id' => $package->id,
            'initiated_by' => $userId,
            'reference' => 'PAY-' . strtoupper(Str::random(10)),
            'gateway' => $gateway->gatewayName(),
            'amount' => $package->price,
            'currency' => $package->currency,
            'credits' => $package->credits,
            'status' => PaymentStatus::PENDING->value,
            'metadata' => [
                'requested_gateway' => $requestedGateway ?? config('services.payment.default_gateway'),
                'package_name' => $package->name,
            ],
        ]);

        $order = $gateway->createOrder($payment);

        $payment->update([
            'gateway_order_id' => $order['gateway_order_id'] ?? null,
            'metadata' => array_merge($payment->metadata ?? [], [
                'mode' => $order['mode'],
            ]),
        ]);

        AuditLogger::log('payment.initiated', $payment, null, [
            'organization_id' => $organization->id,
            'package_id' => $package->id,
            'gateway' => $payment->gateway,
            'amount' => $payment->amount,
            'credits' => $payment->credits,
        ], $userId);

        return [
            'payment' => $payment->fresh(['organization:id,name,wallet_balance', 'package:id,name,price,credits']),
            'checkout' => $order['checkout_payload'],
            'mode' => $order['mode'],
        ];
    }

    public function handleVerifiedWebhook(string $gatewayName, string $rawPayload, array $headers): array
    {
        $gateway = $this->resolveWebhookGateway($gatewayName);
        $event = $gateway->verifyAndParseWebhook($rawPayload, $headers);

        return DB::transaction(function () use ($gatewayName, $event) {
            if (WebhookEvent::query()
                ->where('gateway', $gatewayName)
                ->where('event_id', $event['event_id'])
                ->exists()
            ) {
                return [
                    'status' => 'duplicate_ignored',
                    'message' => 'Duplicate webhook event ignored.',
                    'event_id' => $event['event_id'],
                ];
            }

            try {
                $webhookRecord = WebhookEvent::create([
                    'gateway' => $gatewayName,
                    'event_id' => $event['event_id'],
                    'payment_reference' => $event['payment_reference'],
                    'event_type' => $event['event_type'],
                    'payload' => $event['raw'],
                    'status' => 'processed',
                    'processed_at' => now(),
                ]);
            } catch (QueryException $e) {
                return [
                    'status' => 'duplicate_ignored',
                    'message' => 'Concurrent duplicate webhook event ignored.',
                    'event_id' => $event['event_id'],
                ];
            }

            $payment = $this->findPaymentForWebhook($event);
            if (! $payment) {
                $webhookRecord->update(['status' => 'ignored']);

                return [
                    'status' => 'ignored',
                    'message' => 'Matching payment record not found.',
                    'event_id' => $event['event_id'],
                ];
            }

            $webhookRecord->update(['payment_reference' => $payment->reference]);

            if (! $event['paid']) {
                $webhookRecord->update(['status' => 'ignored']);

                return [
                    'status' => 'ignored',
                    'message' => 'Non-settlement webhook event recorded.',
                    'event_id' => $event['event_id'],
                ];
            }

            $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            $expectedMinor = (int) round(((float) $lockedPayment->amount) * 100);
            if ($event['amount_minor'] !== $expectedMinor || strtoupper($event['currency']) !== strtoupper($lockedPayment->currency)) {
                $webhookRecord->update(['status' => 'failed']);
                throw new RuntimeException('Webhook payment amount or currency mismatch.');
            }

            if ($lockedPayment->status === PaymentStatus::PAID->value) {
                $webhookRecord->update(['status' => 'ignored']);

                return [
                    'status' => 'already_paid',
                    'message' => 'Payment already settled; wallet not credited again.',
                    'payment_id' => $lockedPayment->id,
                ];
            }

            $this->creditOrganizationWallet(
                $lockedPayment,
                $event['gateway_payment_id'],
                "Credit purchase ({$lockedPayment->credits} credits) via {$gatewayName} webhook",
                null
            );

            return [
                'status' => 'credited',
                'message' => 'Payment verified and wallet credited.',
                'payment_id' => $lockedPayment->id,
            ];
        });
    }

    public function verifyRazorpayClientCallback(Payment $payment, string $orderId, string $paymentId, string $signature, ?int $userId): Payment
    {
        if (! $this->razorpay->verifyClientSignature($orderId, $paymentId, $signature)) {
            throw new InvalidWebhookSignatureException('Invalid Razorpay client payment signature.');
        }

        return DB::transaction(function () use ($payment, $paymentId, $userId) {
            $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->status === PaymentStatus::PAID->value) {
                return $lockedPayment;
            }

            $this->creditOrganizationWallet(
                $lockedPayment,
                $paymentId,
                "Credit purchase ({$lockedPayment->credits} credits) via Razorpay checkout",
                $userId
            );

            return $lockedPayment->fresh();
        });
    }

    public function completeLocalDemoPayment(Payment $payment, ?int $userId): Payment
    {
        if ($payment->gateway !== 'demo') {
            throw new RuntimeException('Only local demo payments can be completed via the local demo adapter.');
        }

        return DB::transaction(function () use ($payment, $userId) {
            $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->status === PaymentStatus::PAID->value) {
                return $lockedPayment;
            }

            $demoPaymentId = 'demo_pay_' . Str::lower(Str::random(12));

            $this->creditOrganizationWallet(
                $lockedPayment,
                $demoPaymentId,
                "Local demo credit purchase ({$lockedPayment->credits} credits)",
                $userId
            );

            return $lockedPayment->fresh(['organization:id,name,wallet_balance', 'package:id,name,credits']);
        });
    }

    private function findPaymentForWebhook(array $event): ?Payment
    {
        if (! empty($event['payment_reference'])) {
            $found = Payment::query()->where('reference', $event['payment_reference'])->first();
            if ($found) {
                return $found;
            }
        }

        if (! empty($event['gateway_order_id'])) {
            return Payment::query()->where('gateway_order_id', $event['gateway_order_id'])->first();
        }

        return null;
    }

    private function creditOrganizationWallet(Payment $payment, ?string $gatewayPaymentId, string $description, ?int $userId): void
    {
        $organization = Organization::query()->whereKey($payment->organization_id)->lockForUpdate()->firstOrFail();

        $balanceBefore = (float) $organization->wallet_balance;
        $balanceAfter = $balanceBefore + (float) $payment->credits;

        $organization->update([
            'wallet_balance' => $balanceAfter,
        ]);

        $payment->update([
            'status' => PaymentStatus::PAID->value,
            'gateway_payment_id' => $gatewayPaymentId ?? $payment->gateway_payment_id,
            'paid_at' => now(),
        ]);

        WalletTransaction::create([
            'organization_id' => $organization->id,
            'payment_id' => $payment->id,
            'type' => 'credit',
            'amount' => $payment->credits,
            'balance_before' => $balanceBefore,
            'balance_after' => $balanceAfter,
            'description' => $description,
            'created_by' => $userId,
        ]);

        AuditLogger::log('payment.credited', $payment, [
            'status' => PaymentStatus::PENDING->value,
            'wallet_balance' => $balanceBefore,
        ], [
            'status' => PaymentStatus::PAID->value,
            'wallet_balance' => $balanceAfter,
            'credits' => $payment->credits,
        ], $userId);
    }
}
