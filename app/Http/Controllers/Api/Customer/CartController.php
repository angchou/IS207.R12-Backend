<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\AddCartItemRequest;
use App\Http\Requests\Customer\SyncCartRequest;
use App\Http\Requests\Customer\UpdateCartItemRequest;
use App\Services\Customer\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function __construct(private readonly CartService $cartService) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->cartService->getHydratedCart((int) $request->user()->account_id),
        ]);
    }

    public function addItem(AddCartItemRequest $request): JsonResponse
    {
        $cart = $this->cartService->addItem(
            (int) $request->user()->account_id,
            $request->validated()
        );

        return response()->json([
            'message' => 'Item added to cart.',
            'data' => $cart,
        ], 201);
    }

    public function sync(SyncCartRequest $request): JsonResponse
    {
        $cart = $this->cartService->syncItems(
            (int) $request->user()->account_id,
            $request->validated()['items']
        );

        return response()->json([
            'message' => 'Cart synchronized.',
            'data' => $cart,
        ]);
    }

    public function updateItem(UpdateCartItemRequest $request, int $cartDetailId): JsonResponse
    {
        $cart = $this->cartService->updateItem(
            (int) $request->user()->account_id,
            $cartDetailId,
            $request->validated()
        );

        return response()->json([
            'message' => 'Cart item updated.',
            'data' => $cart,
        ]);
    }

    public function removeItem(Request $request, int $cartDetailId): JsonResponse
    {
        $cart = $this->cartService->removeItem(
            (int) $request->user()->account_id,
            $cartDetailId
        );

        return response()->json([
            'message' => 'Cart item removed.',
            'data' => $cart,
        ]);
    }

    public function clear(Request $request): JsonResponse
    {
        $cart = $this->cartService->clearCart((int) $request->user()->account_id);

        return response()->json([
            'message' => 'Cart cleared.',
            'data' => $cart,
        ]);
    }
}
