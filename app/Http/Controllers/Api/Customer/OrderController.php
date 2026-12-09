<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\CancelOrderRequest;
use App\Http\Requests\Customer\PlaceOrderRequest;
use App\Http\Requests\Customer\RateOrderRequest;
use App\Models\Account;
use App\Services\Customer\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orderService) {}

    public function index(Request $request): JsonResponse
    {
        $result = $this->orderService->listOrders((int) $request->user()->account_id, [
            'status' => $request->query('status'),
            'rated' => $request->query('rated'),
            'page' => $request->query('page'),
            'per_page' => $request->query('per_page'),
        ]);

        return response()->json($result);
    }

    public function show(Request $request, int $orderId): JsonResponse
    {
        $order = $this->orderService->getOrder((int) $request->user()->account_id, $orderId);

        return response()->json([
            'data' => $order,
        ]);
    }

    public function store(PlaceOrderRequest $request): JsonResponse
    {
        /** @var Account $account */
        $account = $request->user();
        $result = $this->orderService->placeOrder($account, $request->validated());

        return response()->json([
            'message' => 'Order placed successfully.',
            'data' => $result['order'],
            'user_point' => $result['user_point'],
            'payment_session' => $result['payment_session'],
        ], 201);
    }

    public function cancel(CancelOrderRequest $request, int $orderId): JsonResponse
    {
        /** @var Account $account */
        $account = $request->user();
        $result = $this->orderService->cancelOrder(
            $account,
            $orderId,
            $request->validated()['cancel_reason'] ?? null
        );

        return response()->json([
            'message' => 'Order cancelled successfully.',
            'data' => $result['order'],
            'user_point' => $result['user_point'],
        ]);
    }

    public function rate(RateOrderRequest $request, int $orderId): JsonResponse
    {
        /** @var Account $account */
        $account = $request->user();
        $order = $this->orderService->rateOrder(
            $account,
            $orderId,
            (int) $request->validated()['rating']
        );

        return response()->json([
            'message' => 'Thank you for rating your order!',
            'data' => $order,
        ]);
    }
}
