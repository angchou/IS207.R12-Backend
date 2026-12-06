<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AssignOrderShipperRequest;
use App\Http\Requests\Admin\UpdateOrderStatusRequest;
use App\Services\Admin\OrderManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(private readonly OrderManagementService $orderService) {}

    public function index(Request $request): JsonResponse
    {
        $result = $this->orderService->listOrders([
            'status' => $request->query('status'),
            'search' => $request->query('search'),
            'payment_id' => $request->query('payment_id'),
            'timeframe' => $request->query('timeframe'),
            'page' => $request->query('page'),
            'per_page' => $request->query('per_page'),
        ]);

        return response()->json($result);
    }

    public function show(int $orderId): JsonResponse
    {
        $order = $this->orderService->getOrder($orderId);

        return response()->json([
            'data' => $order,
        ]);
    }

    public function updateStatus(UpdateOrderStatusRequest $request, int $orderId): JsonResponse
    {
        $order = $this->orderService->updateStatus($orderId, $request->validated());

        return response()->json([
            'message' => 'Order status updated successfully.',
            'data' => $order,
        ]);
    }

    public function assignShipper(AssignOrderShipperRequest $request, int $orderId): JsonResponse
    {
        $validated = $request->validated();
        $deliveryId = isset($validated['delivery_id']) ? (int) $validated['delivery_id'] : null;

        $order = $this->orderService->assignShipper($orderId, $deliveryId);

        return response()->json([
            'message' => $deliveryId !== null
                ? 'Delivery staff assigned successfully.'
                : 'Delivery staff unassigned successfully.',
            'data' => $order,
        ]);
    }
}
