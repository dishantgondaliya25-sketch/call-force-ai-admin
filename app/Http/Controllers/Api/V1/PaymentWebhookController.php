<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Payment\InvalidWebhookSignatureException;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class PaymentWebhookController extends Controller
{
    public function __construct(private readonly PaymentService $paymentService)
    {
    }

    public function handle(Request $request, string $gateway): JsonResponse
    {
        try {
            $result = $this->paymentService->handleVerifiedWebhook(
                $gateway,
                $request->getContent(),
                $request->headers->all()
            );

            return response()->json($result);
        } catch (InvalidWebhookSignatureException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 400);
        } catch (RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
