<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Package;
use App\Models\Payment;
use App\Models\WalletTransaction;
use App\Services\Payment\InvalidWebhookSignatureException;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $paymentService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Payment::query()
            ->with(['organization:id,name,slug', 'package:id,name,credits'])
            ->orderByDesc('id');

        if ($search = $request->string('search')->trim()->value()) {
            $query->where(function ($q) use ($search) {
                $q->where('reference', 'like', "%{$search}%")
                    ->orWhere('gateway_order_id', 'like', "%{$search}%")
                    ->orWhere('gateway_payment_id', 'like', "%{$search}%")
                    ->orWhereHas('organization', fn ($oq) => $oq->where('name', 'like', "%{$search}%"));
            });
        }

        if ($status = $request->string('status')->trim()->value()) {
            $query->where('status', $status);
        }

        if ($gateway = $request->string('gateway')->trim()->value()) {
            $query->where('gateway', $gateway);
        }

        if ($orgId = $request->integer('organization_id')) {
            $query->where('organization_id', $orgId);
        }

        return response()->json(
            $query->paginate($request->integer('per_page', 15))
        );
    }

    public function walletTransactions(Request $request): JsonResponse
    {
        $query = WalletTransaction::query()
            ->with(['organization:id,name,slug', 'payment:id,reference,gateway'])
            ->orderByDesc('id');

        if ($orgId = $request->integer('organization_id')) {
            $query->where('organization_id', $orgId);
        }

        if ($type = $request->string('type')->trim()->value()) {
            $query->where('type', $type);
        }

        return response()->json(
            $query->paginate($request->integer('per_page', 15))
        );
    }

    public function gatewayStatus(): JsonResponse
    {
        return response()->json([
            'default_gateway' => config('services.payment.default_gateway', 'razorpay'),
            'razorpay_configured' => filled(config('services.razorpay.key_id')) && filled(config('services.razorpay.key_secret')),
            'stripe_configured' => filled(config('services.stripe.secret')),
            'local_demo_available' => true,
        ]);
    }

    public function checkout(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'organization_id' => ['required', 'integer', 'exists:organizations,id'],
            'package_id' => ['required', 'integer', 'exists:packages,id'],
            'gateway' => ['sometimes', Rule::in(['razorpay', 'stripe', 'demo'])],
        ]);

        $organization = Organization::query()->findOrFail($validated['organization_id']);
        $package = Package::query()->findOrFail($validated['package_id']);

        if ($organization->status !== 'active') {
            return response()->json([
                'message' => 'Cannot initiate checkout for an inactive organization.',
            ], 422);
        }

        if ($package->status !== 'active') {
            return response()->json([
                'message' => 'Selected package is currently inactive.',
            ], 422);
        }

        try {
            $result = $this->paymentService->initiateCheckout(
                $organization,
                $package,
                $request->user()->id,
                $validated['gateway'] ?? null
            );

            return response()->json($result, 201);
        } catch (RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function verifyClient(Request $request, Payment $payment): JsonResponse
    {
        $validated = $request->validate([
            'razorpay_order_id' => ['required', 'string'],
            'razorpay_payment_id' => ['required', 'string'],
            'razorpay_signature' => ['required', 'string'],
        ]);

        try {
            $updated = $this->paymentService->verifyRazorpayClientCallback(
                $payment,
                $validated['razorpay_order_id'],
                $validated['razorpay_payment_id'],
                $validated['razorpay_signature'],
                $request->user()->id
            );

            return response()->json([
                'message' => 'Payment verified and wallet credited.',
                'data' => $updated->load(['organization:id,name,wallet_balance', 'package:id,name,credits']),
            ]);
        } catch (InvalidWebhookSignatureException $e) {
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }

    public function demoComplete(Request $request, Payment $payment): JsonResponse
    {
        try {
            $updated = $this->paymentService->completeLocalDemoPayment($payment, $request->user()->id);

            return response()->json([
                'message' => 'Local demo payment settled and wallet credited.',
                'is_demo' => true,
                'data' => $updated,
            ]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
