<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Services\Customer\OrderService;
use App\Services\Payment\PaymentGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService,
        private readonly PaymentGatewayService $paymentGatewayService,
    ) {}

    public function status(Request $request, int $orderId): JsonResponse
    {
        $order = $this->orderService->getOrder((int) $request->user()->account_id, $orderId);
        $paymentSession = $this->paymentGatewayService->getSessionForOrder($order);

        return response()->json([
            'data' => $order,
            'payment_session' => $paymentSession,
        ]);
    }

    public function demoPay(Request $request, int $orderId): JsonResponse
    {
        /** @var Account $account */
        $account = $request->user();

        $result = $this->paymentGatewayService->confirmDemoPayment(
            $account,
            $orderId,
            fn (int $accountId, int $id): array => $this->orderService->getOrder($accountId, $id)
        );

        return response()->json([
            'message' => $result['already_paid']
                ? 'This order has already been paid.'
                : 'Demo MoMo payment confirmed! A receipt email has been sent.',
            'data' => $result['order'],
            'payment_session' => $result['payment_session'],
        ]);
    }

    public function momoIpn(Request $request): JsonResponse
    {
        $result = $this->paymentGatewayService->handleMoMoIpn(
            $request->all(),
            fn (int $accountId, int $id): array => $this->orderService->getOrder($accountId, $id)
        );

        return response()->json($result);
    }
}
