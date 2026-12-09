<?php

namespace App\Http\Controllers\Api\Delivery;

use App\Http\Controllers\Controller;
use App\Http\Requests\Delivery\UpdateDeliveryOrderStatusRequest;
use App\Models\Account;
use App\Services\Delivery\DeliveryOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(private readonly DeliveryOrderService $deliveryOrderService) {}

    public function pending(Request $request): JsonResponse
    {
        /** @var Account $shipper */
        $shipper = $request->user();

        $result = $this->deliveryOrderService->listPendingOrders((int) $shipper->account_id, [
            'search' => $request->query('search'),
            'payment_id' => $request->query('payment_id'),
            'page' => $request->query('page'),
            'per_page' => $request->query('per_page'),
        ]);

        return response()->json($result);
    }

    public function myOrders(Request $request): JsonResponse
    {
        /** @var Account $shipper */
        $shipper = $request->user();

        $result = $this->deliveryOrderService->listMyOrders((int) $shipper->account_id, [
            'status' => $request->query('status'),
            'search' => $request->query('search'),
            'page' => $request->query('page'),
            'per_page' => $request->query('per_page'),
        ]);

        return response()->json($result);
    }

    public function show(Request $request, int $orderId): JsonResponse
    {
        /** @var Account $shipper */
        $shipper = $request->user();

        return response()->json([
            'data' => $this->deliveryOrderService->getOrder((int) $shipper->account_id, $orderId),
        ]);
    }

    public function accept(Request $request, int $orderId): JsonResponse
    {
        /** @var Account $shipper */
        $shipper = $request->user();

        $order = $this->deliveryOrderService->acceptOrder($shipper, $orderId);

        return response()->json([
            'message' => "Accepted order #ORD-{$orderId} successfully.",
            'data' => $order,
            'summary' => $this->deliveryOrderService->getShipperSummary((int) $shipper->account_id),
        ]);
    }

    public function updateStatus(UpdateDeliveryOrderStatusRequest $request, int $orderId): JsonResponse
    {
        /** @var Account $shipper */
        $shipper = $request->user();
        $validated = $request->validated();

        $order = $this->deliveryOrderService->updateOrderStatus(
            $shipper,
            $orderId,
            (string) $validated['status_name'],
            $validated['cancel_reason'] ?? null
        );

        return response()->json([
            'message' => "Order #ORD-{$orderId} status updated to {$order['current_status']}.",
            'data' => $order,
            'summary' => $this->deliveryOrderService->getShipperSummary((int) $shipper->account_id),
        ]);
    }
}
