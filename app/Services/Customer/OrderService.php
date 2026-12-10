<?php

namespace App\Services\Customer;

use App\Models\Account;
use App\Services\Admin\BannerService;
use App\Services\Mail\CustomerMailService;
use App\Services\Payment\PaymentGatewayService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    private const POINTS_PER_DOLLAR_REDEEM = 100;

    private const POINTS_EARNED_PER_DOLLAR = 10;

    public function __construct(
        private readonly CatalogService $catalogService,
        private readonly CartService $cartService,
        private readonly CustomerMailService $mailService,
        private readonly PaymentGatewayService $paymentGatewayService,
    ) {}

    /**
     * List customer orders with constant O(1) SQL queries regardless of order count.
     *
     * @param  array{status?: string|null, rated?: string|null, per_page?: int|null, page?: int|null}  $filters
     * @return array<string, mixed>
     */
    public function listOrders(int $accountId, array $filters = []): array
    {
        $query = DB::table('orders')
            ->join('payment_methods', 'payment_methods.payment_id', '=', 'orders.payment_id')
            ->select(
                'orders.order_id',
                'orders.account_id',
                'orders.payment_id',
                'orders.payment_status',
                'orders.payment_reference',
                'orders.paid_at',
                'payment_methods.payment_name',
                'orders.total',
                'orders.earned_point',
                'orders.used_point',
                'orders.customer_note',
                'orders.receiver_name',
                'orders.phone_number',
                'orders.full_address',
                'orders.cancel_reason',
                'orders.rating',
                'orders.created_at'
            )
            ->where('orders.account_id', $accountId);

        $ratedFilter = isset($filters['rated']) ? strtolower(trim((string) $filters['rated'])) : '';
        if ($ratedFilter === 'unrated') {
            $query->where('orders.rating', 0);
        } elseif ($ratedFilter === 'rated') {
            $query->where('orders.rating', '>', 0);
        }

        $statusFilter = isset($filters['status']) ? strtoupper(trim((string) $filters['status'])) : '';
        if ($statusFilter !== '') {
            $statusMap = $this->catalogService->getStatusMap();
            $targetStatusId = $statusMap[$statusFilter] ?? null;
            if ($targetStatusId === null) {
                return [
                    'data' => [],
                    'meta' => ['total' => 0],
                ];
            }

            $query->whereExists(static function ($sub) use ($targetStatusId): void {
                $sub->select(DB::raw(1))
                    ->from('order_statuses as os_latest')
                    ->whereColumn('os_latest.order_id', 'orders.order_id')
                    ->where('os_latest.status_id', $targetStatusId)
                    ->whereRaw('os_latest.order_status_id = (SELECT MAX(os2.order_status_id) FROM order_statuses os2 WHERE os2.order_id = orders.order_id)');
            });
        }

        $query->orderByDesc('orders.order_id');

        $perPage = isset($filters['per_page']) ? max(1, min(100, (int) $filters['per_page'])) : null;
        if ($perPage !== null) {
            $page = max(1, (int) ($filters['page'] ?? 1));
            $total = (clone $query)->count();
            $orderRows = $query->forPage($page, $perPage)->get();

            return [
                'data' => $this->hydrateOrders($orderRows->all()),
                'meta' => [
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'last_page' => max(1, (int) ceil($total / $perPage)),
                ],
            ];
        }

        $orderRows = $query->get();
        $hydrated = $this->hydrateOrders($orderRows->all());

        return [
            'data' => $hydrated,
            'meta' => [
                'total' => count($hydrated),
            ],
        ];
    }

    /**
     * Get a single hydrated order owned by the authenticated customer.
     *
     * @return array<string, mixed>
     */
    public function getOrder(int $accountId, int $orderId): array
    {
        $row = DB::table('orders')
            ->join('payment_methods', 'payment_methods.payment_id', '=', 'orders.payment_id')
            ->select(
                'orders.order_id',
                'orders.account_id',
                'orders.payment_id',
                'orders.payment_status',
                'orders.payment_reference',
                'orders.paid_at',
                'payment_methods.payment_name',
                'orders.total',
                'orders.earned_point',
                'orders.used_point',
                'orders.customer_note',
                'orders.receiver_name',
                'orders.phone_number',
                'orders.full_address',
                'orders.cancel_reason',
                'orders.rating',
                'orders.created_at'
            )
            ->where('orders.order_id', $orderId)
            ->where('orders.account_id', $accountId)
            ->first();

        if ($row === null) {
            abort(404, 'Order not found.');
        }

        return $this->hydrateOrders([$row])[0];
    }

    /**
     * Place an order from the customer's server-side cart inside an atomic DB transaction.
     *
     * @param  array<string, mixed>  $payload
     * @return array{order: array<string, mixed>, user_point: int}
     */
    public function placeOrder(Account $account, array $payload): array
    {
        $statusMap = $this->catalogService->getStatusMap();
        $pendingStatusId = $statusMap['PENDING'] ?? null;
        if ($pendingStatusId === null) {
            abort(500, 'Order status configuration is missing.');
        }

        $result = DB::transaction(function () use ($account, $payload, $pendingStatusId): array {
            $lockedAccount = DB::table('accounts')
                ->where('account_id', $account->account_id)
                ->lockForUpdate()
                ->first();

            $cartData = $this->cartService->getHydratedCart((int) $account->account_id);
            if ($cartData['items'] === []) {
                throw ValidationException::withMessages([
                    'cart' => ['Your cart is empty. Add items before checking out.'],
                ]);
            }

            foreach ($cartData['items'] as $item) {
                if (! $item['is_available']) {
                    throw ValidationException::withMessages([
                        'cart' => ["\"{$item['name']}\" is currently unavailable. Please remove it from your cart before checkout."],
                    ]);
                }
            }

            $shipping = $this->resolveShippingDetails((int) $account->account_id, $payload);

            if (! empty($payload['save_shipping_info']) && empty($payload['shipping_info_id'])) {
                DB::table('shipping_infos')->insert([
                    'account_id' => $account->account_id,
                    'receiver_name' => $shipping['receiver_name'],
                    'phone_number' => $shipping['phone_number'],
                    'city' => $shipping['city'],
                    'district' => $shipping['district'],
                    'address' => $shipping['address'],
                ]);
            }

            $subtotalCents = (int) round($cartData['subtotal'] * 100);
            $requestedPoints = max(0, (int) ($payload['used_point'] ?? 0));
            $availablePoints = (int) $lockedAccount->point;

            if ($requestedPoints > $availablePoints) {
                throw ValidationException::withMessages([
                    'used_point' => ['Requested points exceed your available point balance.'],
                ]);
            }

            // Cap redeemable points so discount never exceeds order subtotal (100 pts = $1.00).
            $maxRedeemablePoints = (int) floor(($subtotalCents / 100) * self::POINTS_PER_DOLLAR_REDEEM);
            $usedPoint = min($requestedPoints, $maxRedeemablePoints);
            $discountCents = (int) round(($usedPoint / self::POINTS_PER_DOLLAR_REDEEM) * 100);
            $finalTotalCents = max(0, $subtotalCents - $discountCents);
            $finalTotal = round($finalTotalCents / 100, 2);
            $earnedPoint = (int) floor($finalTotal * self::POINTS_EARNED_PER_DOLLAR);

            $now = now();
            $customerNote = isset($payload['customer_note']) ? trim((string) $payload['customer_note']) : null;
            if ($customerNote === '') {
                $customerNote = null;
            }

            $paymentMethod = DB::table('payment_methods')
                ->where('payment_id', (int) $payload['payment_id'])
                ->first();
            $paymentName = (string) ($paymentMethod->payment_name ?? 'COD');
            $isOnlinePayment = $this->paymentGatewayService->isOnlineProvider($paymentName);

            $orderId = DB::table('orders')->insertGetId([
                'payment_id' => (int) $payload['payment_id'],
                'payment_status' => $isOnlinePayment ? 'PENDING' : 'UNPAID',
                'payment_reference' => null,
                'paid_at' => null,
                'account_id' => (int) $account->account_id,
                'total' => $finalTotal,
                'earned_point' => $earnedPoint,
                'used_point' => $usedPoint,
                'customer_note' => $customerNote,
                'receiver_name' => $shipping['receiver_name'],
                'phone_number' => $shipping['phone_number'],
                'full_address' => $shipping['full_address'],
                'cancel_reason' => null,
                'rating' => 0,
                'created_at' => $now,
            ], 'order_id');

            if ($isOnlinePayment) {
                DB::table('orders')
                    ->where('order_id', $orderId)
                    ->update([
                        'payment_reference' => $this->paymentGatewayService->buildPaymentReference($orderId),
                    ]);
            }

            $addonOrderRows = [];
            foreach ($cartData['items'] as $item) {
                $orderDetailId = DB::table('order_details')->insertGetId([
                    'order_id' => $orderId,
                    'product_size_id' => $item['product_size_id'],
                    'combo_id' => $item['combo_id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'total' => $item['item_total'],
                ], 'order_detail_id');

                foreach ($item['addons'] as $addon) {
                    $addonOrderRows[] = [
                        'order_detail_id' => $orderDetailId,
                        'addon_id' => $addon['addon_id'],
                        'price' => $addon['price'],
                    ];
                }
            }

            if ($addonOrderRows !== []) {
                DB::table('addon_order_details')->insert($addonOrderRows);
            }

            DB::table('order_statuses')->insert([
                'status_id' => $pendingStatusId,
                'order_id' => $orderId,
                'created_at' => $now,
            ]);

            $newPointBalance = max(0, $availablePoints - $usedPoint + $earnedPoint);
            DB::table('accounts')
                ->where('account_id', $account->account_id)
                ->update(['point' => $newPointBalance]);

            DB::table('cart_details')
                ->where('cart_id', $cartData['cart_id'])
                ->delete();

            return [
                'order_id' => $orderId,
                'user_point' => $newPointBalance,
                'payment_name' => $paymentName,
                'is_online_payment' => $isOnlinePayment,
            ];
        });

        $order = $this->getOrder((int) $account->account_id, (int) $result['order_id']);
        $paymentSession = null;

        if ($result['is_online_payment']) {
            $paymentSession = $this->paymentGatewayService->initiatePayment($order, $result['payment_name']);
        } else {
            $this->mailService->sendOrderConfirmed(
                $account->email,
                $account->username,
                $order,
                false
            );
        }

        return [
            'order' => $order,
            'user_point' => (int) $result['user_point'],
            'payment_session' => $paymentSession,
        ];
    }

    /**
     * Cancel a customer's PENDING order atomically and reverse loyalty point changes.
     *
     * @return array{order: array<string, mixed>, user_point: int}
     */
    public function cancelOrder(Account $account, int $orderId, ?string $reason): array
    {
        $statusMap = $this->catalogService->getStatusMap();
        $canceledStatusId = $statusMap['CANCELED'] ?? $statusMap['CANCELLED'] ?? null;
        if ($canceledStatusId === null) {
            abort(500, 'Canceled status configuration is missing.');
        }

        $cancelOutcome = DB::transaction(function () use ($account, $orderId, $reason, $canceledStatusId): array {
            $order = DB::table('orders')
                ->where('order_id', $orderId)
                ->where('account_id', $account->account_id)
                ->lockForUpdate()
                ->first();

            if ($order === null) {
                abort(404, 'Order not found.');
            }

            $latestStatus = DB::table('order_statuses')
                ->join('statuses', 'statuses.status_id', '=', 'order_statuses.status_id')
                ->where('order_statuses.order_id', $orderId)
                ->orderByDesc('order_statuses.order_status_id')
                ->value('statuses.status_name');

            if (strtoupper((string) $latestStatus) !== 'PENDING') {
                throw ValidationException::withMessages([
                    'order' => ['Only pending orders can be cancelled.'],
                ]);
            }

            $cleanReason = $reason !== null ? trim($reason) : null;
            if ($cleanReason === '') {
                $cleanReason = null;
            }

            $wasPaidOnline = strtoupper((string) ($order->payment_status ?? '')) === 'PAID';
            $orderUpdates = ['cancel_reason' => $cleanReason];
            if ($wasPaidOnline) {
                $orderUpdates['payment_status'] = 'REFUNDED';
            }

            DB::table('orders')
                ->where('order_id', $orderId)
                ->update($orderUpdates);

            DB::table('order_statuses')->insert([
                'status_id' => $canceledStatusId,
                'order_id' => $orderId,
                'created_at' => now(),
            ]);

            $lockedAccount = DB::table('accounts')
                ->where('account_id', $account->account_id)
                ->lockForUpdate()
                ->first();

            $restoredPoints = max(0, (int) $lockedAccount->point + (int) $order->used_point - (int) $order->earned_point);
            DB::table('accounts')
                ->where('account_id', $account->account_id)
                ->update(['point' => $restoredPoints]);

            return [
                'user_point' => $restoredPoints,
                'was_paid_online' => $wasPaidOnline,
            ];
        });

        $cancelledOrder = $this->getOrder((int) $account->account_id, $orderId);

        $this->mailService->sendOrderCancelled(
            $account->email,
            $account->username,
            $cancelledOrder,
            $cancelOutcome['was_paid_online']
        );

        return [
            'order' => $cancelledOrder,
            'user_point' => $cancelOutcome['user_point'],
        ];
    }

    /**
     * Rate a customer's COMPLETED order once (1-5 stars) and atomically update product/combo aggregates.
     *
     * @return array<string, mixed>
     */
    public function rateOrder(Account $account, int $orderId, int $rating): array
    {
        DB::transaction(function () use ($account, $orderId, $rating): void {
            $order = DB::table('orders')
                ->where('order_id', $orderId)
                ->where('account_id', $account->account_id)
                ->lockForUpdate()
                ->first();

            if ($order === null) {
                abort(404, 'Order not found.');
            }

            $latestStatus = DB::table('order_statuses')
                ->join('statuses', 'statuses.status_id', '=', 'order_statuses.status_id')
                ->where('order_statuses.order_id', $orderId)
                ->orderByDesc('order_statuses.order_status_id')
                ->value('statuses.status_name');

            if (strtoupper((string) $latestStatus) !== 'COMPLETED') {
                throw ValidationException::withMessages([
                    'order' => ['Only completed orders can be rated.'],
                ]);
            }

            if ((int) $order->rating > 0) {
                throw ValidationException::withMessages([
                    'rating' => ['This order has already been rated.'],
                ]);
            }

            DB::table('orders')
                ->where('order_id', $orderId)
                ->update(['rating' => $rating]);

            $detailRows = DB::table('order_details')
                ->leftJoin('product_sizes', 'product_sizes.product_size_id', '=', 'order_details.product_size_id')
                ->select('product_sizes.product_id', 'order_details.combo_id')
                ->where('order_details.order_id', $orderId)
                ->get();

            $productIds = $detailRows->pluck('product_id')->filter()->unique()->map(static fn ($id): int => (int) $id)->values()->all();
            $comboIds = $detailRows->pluck('combo_id')->filter()->unique()->map(static fn ($id): int => (int) $id)->values()->all();

            if ($productIds === [] && $comboIds === []) {
                throw ValidationException::withMessages([
                    'order' => ['Order does not contain any rateable products or combos.'],
                ]);
            }

            $statusMap = $this->catalogService->getStatusMap();
            $completedStatusId = $statusMap['COMPLETED'] ?? null;

            // Recalculate aggregates strictly from real COMPLETED & rated orders in `orders`
            if ($productIds !== []) {
                $productAggs = DB::table('order_details as od')
                    ->join('product_sizes as ps', 'ps.product_size_id', '=', 'od.product_size_id')
                    ->join('orders as o', 'o.order_id', '=', 'od.order_id')
                    ->whereIn('ps.product_id', $productIds)
                    ->whereBetween('o.rating', [1, 5])
                    ->when($completedStatusId !== null, static function ($query) use ($completedStatusId): void {
                        $query->whereExists(static function ($sub) use ($completedStatusId): void {
                            $sub->select(DB::raw(1))
                                ->from('order_statuses as os_latest')
                                ->whereColumn('os_latest.order_id', 'o.order_id')
                                ->where('os_latest.status_id', $completedStatusId)
                                ->whereRaw('os_latest.order_status_id = (SELECT MAX(os2.order_status_id) FROM order_statuses os2 WHERE os2.order_id = o.order_id)');
                        });
                    })
                    ->select('ps.product_id', 'o.order_id', 'o.rating')
                    ->distinct()
                    ->get()
                    ->groupBy('product_id');

                foreach ($productIds as $pid) {
                    $rows = $productAggs->get($pid, collect());
                    $reviewCount = $rows->count();
                    $totalRating = (int) $rows->sum('rating');

                    DB::table('products')
                        ->where('product_id', $pid)
                        ->update([
                            'review_count' => $reviewCount,
                            'total_rating' => $totalRating,
                        ]);

                    DB::table('banners')
                        ->where('source_type', 'PRODUCT')
                        ->where('product_id', $pid)
                        ->update([
                            'review_count' => $reviewCount,
                            'total_rating' => $totalRating,
                        ]);
                }
            }

            if ($comboIds !== []) {
                $comboAggs = DB::table('order_details as od')
                    ->join('orders as o', 'o.order_id', '=', 'od.order_id')
                    ->whereIn('od.combo_id', $comboIds)
                    ->whereBetween('o.rating', [1, 5])
                    ->when($completedStatusId !== null, static function ($query) use ($completedStatusId): void {
                        $query->whereExists(static function ($sub) use ($completedStatusId): void {
                            $sub->select(DB::raw(1))
                                ->from('order_statuses as os_latest')
                                ->whereColumn('os_latest.order_id', 'o.order_id')
                                ->where('os_latest.status_id', $completedStatusId)
                                ->whereRaw('os_latest.order_status_id = (SELECT MAX(os2.order_status_id) FROM order_statuses os2 WHERE os2.order_id = o.order_id)');
                        });
                    })
                    ->select('od.combo_id', 'o.order_id', 'o.rating')
                    ->distinct()
                    ->get()
                    ->groupBy('combo_id');

                foreach ($comboIds as $cid) {
                    $rows = $comboAggs->get($cid, collect());
                    $reviewCount = $rows->count();
                    $totalRating = (int) $rows->sum('rating');

                    DB::table('combos')
                        ->where('combo_id', $cid)
                        ->update([
                            'review_count' => $reviewCount,
                            'total_rating' => $totalRating,
                        ]);

                    DB::table('banners')
                        ->where('source_type', 'COMBO')
                        ->where('combo_id', $cid)
                        ->update([
                            'review_count' => $reviewCount,
                            'total_rating' => $totalRating,
                        ]);
                }
            }
        });

        $this->catalogService->invalidate();
        app(BannerService::class)->invalidateCache();

        return $this->getOrder((int) $account->account_id, $orderId);
    }

    /**
     * Hydrate an arbitrary number of order rows using 3 batched queries (O(1) total).
     *
     * @param  array<int, object>  $orderRows
     * @return array<int, array<string, mixed>>
     */
    private function hydrateOrders(array $orderRows): array
    {
        if ($orderRows === []) {
            return [];
        }

        $orderIds = array_map(static fn (object $row): int => (int) $row->order_id, $orderRows);

        $statusRows = DB::table('order_statuses')
            ->join('statuses', 'statuses.status_id', '=', 'order_statuses.status_id')
            ->select(
                'order_statuses.order_status_id',
                'order_statuses.order_id',
                'order_statuses.status_id',
                'statuses.status_name',
                'order_statuses.created_at'
            )
            ->whereIn('order_statuses.order_id', $orderIds)
            ->orderBy('order_statuses.order_status_id')
            ->get();

        $statusesByOrder = [];
        foreach ($statusRows as $row) {
            $oid = (int) $row->order_id;
            $statusesByOrder[$oid][] = [
                'order_status_id' => (int) $row->order_status_id,
                'order_id' => $oid,
                'status_id' => (int) $row->status_id,
                'status_name' => (string) $row->status_name,
                'created_at' => (string) $row->created_at,
            ];
        }

        $detailRows = DB::table('order_details')
            ->leftJoin('product_sizes', 'product_sizes.product_size_id', '=', 'order_details.product_size_id')
            ->leftJoin('products', 'products.product_id', '=', 'product_sizes.product_id')
            ->leftJoin('sizes', 'sizes.size_id', '=', 'product_sizes.size_id')
            ->leftJoin('combos', 'combos.combo_id', '=', 'order_details.combo_id')
            ->select(
                'order_details.order_detail_id',
                'order_details.order_id',
                'order_details.product_size_id',
                'order_details.combo_id',
                'order_details.quantity',
                'order_details.unit_price',
                'order_details.total',
                'product_sizes.product_id',
                'products.product_name',
                'products.image as product_image',
                'sizes.size_name',
                'combos.combo_name',
                'combos.image as combo_image'
            )
            ->whereIn('order_details.order_id', $orderIds)
            ->orderBy('order_details.order_detail_id')
            ->get();

        $detailIds = $detailRows->pluck('order_detail_id')->map(static fn ($id): int => (int) $id)->all();

        $addonsByDetail = [];
        if ($detailIds !== []) {
            $addonRows = DB::table('addon_order_details')
                ->join('add_ons', 'add_ons.addon_id', '=', 'addon_order_details.addon_id')
                ->select(
                    'addon_order_details.order_detail_id',
                    'addon_order_details.addon_id',
                    'add_ons.addon_name',
                    'addon_order_details.price'
                )
                ->whereIn('addon_order_details.order_detail_id', $detailIds)
                ->orderBy('addon_order_details.addon_order_detail_id')
                ->get();

            foreach ($addonRows as $row) {
                $odId = (int) $row->order_detail_id;
                $addonsByDetail[$odId][] = [
                    'addon_id' => (int) $row->addon_id,
                    'addon_name' => (string) $row->addon_name,
                    'price' => round((float) $row->price, 2),
                ];
            }
        }

        $detailsByOrder = [];
        foreach ($detailRows as $row) {
            $oid = (int) $row->order_id;
            $odId = (int) $row->order_detail_id;
            $isCombo = $row->combo_id !== null;

            $detailsByOrder[$oid][] = [
                'order_detail_id' => $odId,
                'order_id' => $oid,
                'type' => $isCombo ? 'combo' : 'product',
                'product_size_id' => $row->product_size_id !== null ? (int) $row->product_size_id : null,
                'combo_id' => $row->combo_id !== null ? (int) $row->combo_id : null,
                'product_id' => $row->product_id !== null ? (int) $row->product_id : null,
                'name' => $isCombo ? (string) $row->combo_name : (string) $row->product_name,
                'image' => $isCombo ? ($row->combo_image !== null ? (string) $row->combo_image : '') : ($row->product_image !== null ? (string) $row->product_image : ''),
                'size_name' => $isCombo ? 'Standard Combo Box' : (string) $row->size_name,
                'quantity' => (int) $row->quantity,
                'unit_price' => round((float) $row->unit_price, 2),
                'total' => round((float) $row->total, 2),
                'addons' => $addonsByDetail[$odId] ?? [],
            ];
        }

        $result = [];
        foreach ($orderRows as $row) {
            $oid = (int) $row->order_id;
            $history = $statusesByOrder[$oid] ?? [];
            $latest = $history !== [] ? $history[count($history) - 1] : null;
            $currentStatus = $latest !== null ? (string) $latest['status_name'] : 'PENDING';
            $rating = (int) $row->rating;

            $paymentStatus = strtoupper((string) ($row->payment_status ?? 'UNPAID'));
            $isOnlineProvider = $this->paymentGatewayService->isOnlineProvider((string) $row->payment_name);

            $result[] = [
                'order_id' => $oid,
                'account_id' => (int) $row->account_id,
                'payment_id' => (int) $row->payment_id,
                'payment_name' => (string) $row->payment_name,
                'payment_status' => $paymentStatus,
                'payment_reference' => $row->payment_reference !== null ? (string) $row->payment_reference : null,
                'paid_at' => $row->paid_at !== null ? (string) $row->paid_at : null,
                'total' => round((float) $row->total, 2),
                'earned_point' => (int) $row->earned_point,
                'used_point' => (int) $row->used_point,
                'customer_note' => $row->customer_note !== null ? (string) $row->customer_note : null,
                'receiver_name' => (string) $row->receiver_name,
                'phone_number' => (string) $row->phone_number,
                'full_address' => (string) $row->full_address,
                'cancel_reason' => $row->cancel_reason !== null ? (string) $row->cancel_reason : null,
                'rating' => $rating,
                'created_at' => (string) $row->created_at,
                'updated_at' => $latest !== null ? (string) $latest['created_at'] : (string) $row->created_at,
                'current_status' => $currentStatus,
                'can_cancel' => strtoupper($currentStatus) === 'PENDING',
                'can_pay_online' => $isOnlineProvider
                    && strtoupper($currentStatus) === 'PENDING'
                    && in_array($paymentStatus, ['PENDING', 'FAILED'], true),
                'can_rate' => strtoupper($currentStatus) === 'COMPLETED' && $rating === 0,
                'status_history' => $history,
                'details' => $detailsByOrder[$oid] ?? [],
            ];
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{receiver_name: string, phone_number: string, city: string, district: string, address: string, full_address: string}
     */
    private function resolveShippingDetails(int $accountId, array $payload): array
    {
        if (! empty($payload['shipping_info_id'])) {
            $info = DB::table('shipping_infos')
                ->where('info_id', (int) $payload['shipping_info_id'])
                ->where('account_id', $accountId)
                ->first();

            if ($info === null) {
                throw ValidationException::withMessages([
                    'shipping_info_id' => ['Selected shipping address was not found.'],
                ]);
            }

            return [
                'receiver_name' => (string) $info->receiver_name,
                'phone_number' => (string) $info->phone_number,
                'city' => (string) $info->city,
                'district' => (string) $info->district,
                'address' => (string) $info->address,
                'full_address' => implode(', ', [(string) $info->address, (string) $info->district, (string) $info->city]),
            ];
        }

        $receiverName = trim((string) $payload['receiver_name']);
        $phoneNumber = trim((string) $payload['phone_number']);
        $address = trim((string) $payload['address']);
        $district = trim((string) $payload['district']);
        $city = trim((string) $payload['city']);

        return [
            'receiver_name' => $receiverName,
            'phone_number' => $phoneNumber,
            'city' => $city,
            'district' => $district,
            'address' => $address,
            'full_address' => implode(', ', [$address, $district, $city]),
        ];
    }
}
