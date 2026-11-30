<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreShippingInfoRequest;
use App\Models\ShippingInfo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShippingInfoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $items = ShippingInfo::query()
            ->where('account_id', $request->user()->account_id)
            ->orderByDesc('info_id')
            ->get();

        return response()->json([
            'data' => $items,
        ]);
    }

    public function store(StoreShippingInfoRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $shippingInfo = ShippingInfo::create([
            'account_id' => $request->user()->account_id,
            'receiver_name' => trim($validated['receiver_name']),
            'phone_number' => trim($validated['phone_number']),
            'city' => trim($validated['city']),
            'district' => trim($validated['district']),
            'address' => trim($validated['address']),
        ]);

        return response()->json([
            'message' => 'Shipping address saved.',
            'data' => $shippingInfo,
        ], 201);
    }

    public function update(StoreShippingInfoRequest $request, int $infoId): JsonResponse
    {
        $shippingInfo = ShippingInfo::query()
            ->where('info_id', $infoId)
            ->where('account_id', $request->user()->account_id)
            ->firstOrFail();

        $validated = $request->validated();
        $shippingInfo->update([
            'receiver_name' => trim($validated['receiver_name']),
            'phone_number' => trim($validated['phone_number']),
            'city' => trim($validated['city']),
            'district' => trim($validated['district']),
            'address' => trim($validated['address']),
        ]);

        return response()->json([
            'message' => 'Shipping address updated.',
            'data' => $shippingInfo->fresh(),
        ]);
    }

    public function destroy(Request $request, int $infoId): JsonResponse
    {
        $deleted = ShippingInfo::query()
            ->where('info_id', $infoId)
            ->where('account_id', $request->user()->account_id)
            ->delete();

        if ($deleted === 0) {
            return response()->json(['message' => 'Shipping address not found.'], 404);
        }

        return response()->json([
            'message' => 'Shipping address deleted.',
        ]);
    }
}
