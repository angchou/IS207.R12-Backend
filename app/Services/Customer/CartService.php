<?php

namespace App\Services\Customer;

use App\Models\Cart;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CartService
{
    public function __construct(private readonly CatalogService $catalogService) {}

    /**
     * Get or create the cart for a customer account.
     */
    public function getOrCreateCart(int $accountId): Cart
    {
        return Cart::firstOrCreate(['account_id' => $accountId]);
    }

    /**
     * Return hydrated cart summary with O(1) constant queries.
     *
     * @return array<string, mixed>
     */
    public function getHydratedCart(int $accountId): array
    {
        $cart = $this->getOrCreateCart($accountId);

        $detailRows = DB::table('cart_details')
            ->leftJoin('product_sizes', 'product_sizes.product_size_id', '=', 'cart_details.product_size_id')
            ->leftJoin('products', 'products.product_id', '=', 'product_sizes.product_id')
            ->leftJoin('sizes', 'sizes.size_id', '=', 'product_sizes.size_id')
            ->leftJoin('combos', 'combos.combo_id', '=', 'cart_details.combo_id')
            ->select(
                'cart_details.cart_detail_id',
                'cart_details.cart_id',
                'cart_details.product_size_id',
                'cart_details.combo_id',
                'cart_details.quantity',
                'product_sizes.product_id',
                'product_sizes.price as product_price',
                'products.product_name',
                'products.image as product_image',
                'products.status as product_status',
                'sizes.size_name',
                'combos.combo_name',
                'combos.price as combo_price',
                'combos.image as combo_image',
                'combos.status as combo_status'
            )
            ->where('cart_details.cart_id', $cart->cart_id)
            ->orderBy('cart_details.cart_detail_id')
            ->get();

        if ($detailRows->isEmpty()) {
            return [
                'cart_id' => (int) $cart->cart_id,
                'items' => [],
                'item_count' => 0,
                'subtotal' => 0.0,
            ];
        }

        $detailIds = $detailRows->pluck('cart_detail_id')->map(static fn ($id): int => (int) $id)->all();

        $addonRows = DB::table('addon_cart_details')
            ->join('add_ons', 'add_ons.addon_id', '=', 'addon_cart_details.addon_id')
            ->select(
                'addon_cart_details.cart_detail_id',
                'add_ons.addon_id',
                'add_ons.addon_name',
                'add_ons.price',
                'add_ons.image',
                'add_ons.description'
            )
            ->whereIn('addon_cart_details.cart_detail_id', $detailIds)
            ->orderBy('add_ons.addon_id')
            ->get();

        $addonsByDetail = [];
        foreach ($addonRows as $row) {
            $cdId = (int) $row->cart_detail_id;
            $addonsByDetail[$cdId][] = [
                'addon_id' => (int) $row->addon_id,
                'addon_name' => (string) $row->addon_name,
                'price' => round((float) $row->price, 2),
                'image' => $row->image !== null ? (string) $row->image : null,
                'description' => $row->description !== null ? (string) $row->description : null,
            ];
        }

        $catalog = $this->catalogService->getCatalog()['data'];
        $productAddonsMap = [];
        foreach ($catalog['products'] as $product) {
            $productAddonsMap[$product['product_id']] = $product['addons'];
        }
        $comboOrderableMap = [];
        foreach ($catalog['combos'] as $combo) {
            $comboOrderableMap[$combo['combo_id']] = (bool) $combo['is_orderable'];
        }

        $items = [];
        $itemCount = 0;
        $subtotalCents = 0;

        foreach ($detailRows as $row) {
            $cdId = (int) $row->cart_detail_id;
            $quantity = (int) $row->quantity;
            $isCombo = $row->combo_id !== null;
            $addons = $isCombo ? [] : ($addonsByDetail[$cdId] ?? []);
            $unitPrice = $isCombo ? round((float) $row->combo_price, 2) : round((float) $row->product_price, 2);
            $unitCents = (int) round($unitPrice * 100);
            $addonsCents = 0;
            foreach ($addons as $addon) {
                $addonsCents += (int) round($addon['price'] * 100);
            }
            $itemUnitCents = $unitCents + $addonsCents;
            $lineTotalCents = $itemUnitCents * $quantity;

            $itemCount += $quantity;
            $subtotalCents += $lineTotalCents;

            $productId = $row->product_id !== null ? (int) $row->product_id : null;
            $comboId = $row->combo_id !== null ? (int) $row->combo_id : null;
            $isAvailable = $isCombo
                ? ($row->combo_status === 'AVAILABLE' && ($comboOrderableMap[$comboId] ?? false))
                : ($row->product_status === 'AVAILABLE');

            $items[] = [
                'cart_detail_id' => $cdId,
                'type' => $isCombo ? 'combo' : 'product',
                'product_size_id' => $row->product_size_id !== null ? (int) $row->product_size_id : null,
                'combo_id' => $comboId,
                'product_id' => $productId,
                'name' => $isCombo ? (string) $row->combo_name : (string) $row->product_name,
                'image' => $isCombo ? ($row->combo_image !== null ? (string) $row->combo_image : '') : ($row->product_image !== null ? (string) $row->product_image : ''),
                'size_name' => $isCombo ? 'Standard Combo Box' : (string) $row->size_name,
                'unit_price' => $unitPrice,
                'addons' => $addons,
                'available_addons' => $productId !== null ? ($productAddonsMap[$productId] ?? []) : [],
                'quantity' => $quantity,
                'item_unit_price' => round($itemUnitCents / 100, 2),
                'item_total' => round($lineTotalCents / 100, 2),
                'is_available' => $isAvailable,
            ];
        }

        return [
            'cart_id' => (int) $cart->cart_id,
            'items' => $items,
            'item_count' => $itemCount,
            'subtotal' => round($subtotalCents / 100, 2),
        ];
    }

    /**
     * Add a product or combo to the customer's cart, automatically merging identical configurations.
     *
     * @param  array{type: string, product_size_id?: int|null, combo_id?: int|null, addon_ids?: array<int, int>, quantity?: int}  $payload
     * @return array<string, mixed>
     */
    public function addItem(int $accountId, array $payload): array
    {
        DB::transaction(function () use ($accountId, $payload): void {
            $cart = $this->getOrCreateCart($accountId);
            $this->insertOrMergeCartItem((int) $cart->cart_id, $payload);
        });

        return $this->getHydratedCart($accountId);
    }

    /**
     * Bulk merge guest items into a customer's server cart in one transaction.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    public function syncItems(int $accountId, array $items): array
    {
        DB::transaction(function () use ($accountId, $items): void {
            $cart = $this->getOrCreateCart($accountId);
            foreach ($items as $item) {
                try {
                    $this->insertOrMergeCartItem((int) $cart->cart_id, $item);
                } catch (ValidationException) {
                    // Skip unavailable or stale guest items while merging valid ones.
                    continue;
                }
            }
        });

        return $this->getHydratedCart($accountId);
    }

    /**
     * Update quantity and/or addons of a cart detail item, merging if another line matches.
     *
     * @param  array{quantity: int, addon_ids?: array<int, int>|null}  $payload
     * @return array<string, mixed>
     */
    public function updateItem(int $accountId, int $cartDetailId, array $payload): array
    {
        DB::transaction(function () use ($accountId, $cartDetailId, $payload): void {
            $cart = $this->getOrCreateCart($accountId);

            $detail = DB::table('cart_details')
                ->where('cart_detail_id', $cartDetailId)
                ->where('cart_id', $cart->cart_id)
                ->first();

            if ($detail === null) {
                abort(404, 'Cart item not found.');
            }

            $quantity = (int) $payload['quantity'];

            if ($detail->combo_id !== null) {
                DB::table('cart_details')
                    ->where('cart_detail_id', $cartDetailId)
                    ->update(['quantity' => $quantity]);

                return;
            }

            $productSize = DB::table('product_sizes')
                ->select('product_size_id', 'product_id')
                ->where('product_size_id', $detail->product_size_id)
                ->first();

            if ($productSize === null) {
                abort(404, 'Product size no longer exists.');
            }

            $addonIds = array_key_exists('addon_ids', $payload) && $payload['addon_ids'] !== null
                ? $this->validateProductAddons((int) $productSize->product_id, $payload['addon_ids'])
                : DB::table('addon_cart_details')
                    ->where('cart_detail_id', $cartDetailId)
                    ->orderBy('addon_id')
                    ->pluck('addon_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();

            $targetKey = implode(',', $addonIds);

            $siblingIds = DB::table('cart_details')
                ->where('cart_id', $cart->cart_id)
                ->where('product_size_id', $detail->product_size_id)
                ->where('cart_detail_id', '!=', $cartDetailId)
                ->pluck('cart_detail_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $matchingSiblingId = null;
            if ($siblingIds !== []) {
                $siblingAddons = DB::table('addon_cart_details')
                    ->select('cart_detail_id', 'addon_id')
                    ->whereIn('cart_detail_id', $siblingIds)
                    ->orderBy('addon_id')
                    ->get()
                    ->groupBy('cart_detail_id');

                foreach ($siblingIds as $sid) {
                    $ids = isset($siblingAddons[$sid])
                        ? $siblingAddons[$sid]->pluck('addon_id')->map(static fn ($id): int => (int) $id)->all()
                        : [];
                    if (implode(',', $ids) === $targetKey) {
                        $matchingSiblingId = $sid;
                        break;
                    }
                }
            }

            if ($matchingSiblingId !== null) {
                $siblingQty = (int) DB::table('cart_details')
                    ->where('cart_detail_id', $matchingSiblingId)
                    ->value('quantity');

                DB::table('cart_details')
                    ->where('cart_detail_id', $cartDetailId)
                    ->update(['quantity' => $quantity + $siblingQty]);

                DB::table('cart_details')
                    ->where('cart_detail_id', $matchingSiblingId)
                    ->delete();
            } else {
                DB::table('cart_details')
                    ->where('cart_detail_id', $cartDetailId)
                    ->update(['quantity' => $quantity]);
            }

            if (array_key_exists('addon_ids', $payload) && $payload['addon_ids'] !== null) {
                DB::table('addon_cart_details')
                    ->where('cart_detail_id', $cartDetailId)
                    ->delete();

                if ($addonIds !== []) {
                    $rows = array_map(static fn (int $addonId): array => [
                        'cart_id' => (int) $cart->cart_id,
                        'cart_detail_id' => $cartDetailId,
                        'addon_id' => $addonId,
                    ], $addonIds);

                    DB::table('addon_cart_details')->insert($rows);
                }
            }
        });

        return $this->getHydratedCart($accountId);
    }

    /**
     * Remove a single item from the customer's cart.
     *
     * @return array<string, mixed>
     */
    public function removeItem(int $accountId, int $cartDetailId): array
    {
        $cart = $this->getOrCreateCart($accountId);

        $deleted = DB::table('cart_details')
            ->where('cart_detail_id', $cartDetailId)
            ->where('cart_id', $cart->cart_id)
            ->delete();

        if ($deleted === 0) {
            abort(404, 'Cart item not found.');
        }

        return $this->getHydratedCart($accountId);
    }

    /**
     * Clear all items from the customer's cart.
     *
     * @return array<string, mixed>
     */
    public function clearCart(int $accountId): array
    {
        $cart = $this->getOrCreateCart($accountId);

        DB::table('cart_details')
            ->where('cart_id', $cart->cart_id)
            ->delete();

        return $this->getHydratedCart($accountId);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function insertOrMergeCartItem(int $cartId, array $payload): void
    {
        $type = (string) ($payload['type'] ?? 'product');
        $quantity = max(1, (int) ($payload['quantity'] ?? 1));

        if ($type === 'combo') {
            $comboId = (int) ($payload['combo_id'] ?? 0);
            $combo = $this->catalogService->getComboById($comboId);

            if ($combo === null || ! $combo['is_orderable']) {
                throw ValidationException::withMessages([
                    'combo_id' => ['Selected combo is currently unavailable.'],
                ]);
            }

            $existing = DB::table('cart_details')
                ->where('cart_id', $cartId)
                ->where('combo_id', $comboId)
                ->first();

            if ($existing !== null) {
                DB::table('cart_details')
                    ->where('cart_detail_id', $existing->cart_detail_id)
                    ->increment('quantity', $quantity);

                return;
            }

            DB::table('cart_details')->insert([
                'cart_id' => $cartId,
                'product_size_id' => null,
                'combo_id' => $comboId,
                'quantity' => $quantity,
            ]);

            return;
        }

        $productSizeId = (int) ($payload['product_size_id'] ?? 0);
        $productSize = DB::table('product_sizes')
            ->join('products', 'products.product_id', '=', 'product_sizes.product_id')
            ->select('product_sizes.product_size_id', 'product_sizes.product_id', 'products.status')
            ->where('product_sizes.product_size_id', $productSizeId)
            ->first();

        if ($productSize === null || $productSize->status !== 'AVAILABLE') {
            throw ValidationException::withMessages([
                'product_size_id' => ['Selected product size is currently unavailable.'],
            ]);
        }

        $addonIds = $this->validateProductAddons(
            (int) $productSize->product_id,
            is_array($payload['addon_ids'] ?? null) ? $payload['addon_ids'] : []
        );
        $addonKey = implode(',', $addonIds);

        $existingDetailIds = DB::table('cart_details')
            ->where('cart_id', $cartId)
            ->where('product_size_id', $productSizeId)
            ->pluck('cart_detail_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($existingDetailIds !== []) {
            $existingAddons = DB::table('addon_cart_details')
                ->select('cart_detail_id', 'addon_id')
                ->whereIn('cart_detail_id', $existingDetailIds)
                ->orderBy('addon_id')
                ->get()
                ->groupBy('cart_detail_id');

            foreach ($existingDetailIds as $detailId) {
                $ids = isset($existingAddons[$detailId])
                    ? $existingAddons[$detailId]->pluck('addon_id')->map(static fn ($id): int => (int) $id)->all()
                    : [];

                if (implode(',', $ids) === $addonKey) {
                    DB::table('cart_details')
                        ->where('cart_detail_id', $detailId)
                        ->increment('quantity', $quantity);

                    return;
                }
            }
        }

        $newDetailId = DB::table('cart_details')->insertGetId([
            'cart_id' => $cartId,
            'product_size_id' => $productSizeId,
            'combo_id' => null,
            'quantity' => $quantity,
        ], 'cart_detail_id');

        if ($addonIds !== []) {
            $rows = array_map(static fn (int $addonId): array => [
                'cart_id' => $cartId,
                'cart_detail_id' => $newDetailId,
                'addon_id' => $addonId,
            ], $addonIds);

            DB::table('addon_cart_details')->insert($rows);
        }
    }

    /**
     * Deduplicate, sort, and validate add-on IDs against the product's allowed add-ons.
     *
     * @param  array<int, mixed>  $rawAddonIds
     * @return array<int, int>
     */
    private function validateProductAddons(int $productId, array $rawAddonIds): array
    {
        $addonIds = array_values(array_unique(array_map('intval', $rawAddonIds)));
        sort($addonIds);

        if ($addonIds === []) {
            return [];
        }

        $allowedForProduct = DB::table('product_addons')
            ->where('product_id', $productId)
            ->pluck('addon_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($allowedForProduct !== []) {
            $invalid = array_diff($addonIds, $allowedForProduct);
            if ($invalid !== []) {
                throw ValidationException::withMessages([
                    'addon_ids' => ['One or more selected add-ons are not available for this product.'],
                ]);
            }

            return $addonIds;
        }

        $existingCount = DB::table('add_ons')
            ->whereIn('addon_id', $addonIds)
            ->count();

        if ($existingCount !== count($addonIds)) {
            throw ValidationException::withMessages([
                'addon_ids' => ['One or more selected add-ons do not exist.'],
            ]);
        }

        return $addonIds;
    }
}
