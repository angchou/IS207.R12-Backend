<?php

namespace App\Services\Delivery;

use App\Models\Account;
use App\Services\Admin\OrderStatusMapper;
use App\Services\Customer\CatalogService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeliveryOrderService
{
    public function __construct(private readonly CatalogService $catalogService) {}

    /**
     * List unassigned PENDING orders available for any delivery partner to accept.
     *
     * @param  array{search?: string|null, payment_id?: int|null, page?: int|null, per_page?: int|null}  $filters
     * @return array<string, mixed>
     */
    public function listPendingOrders(int $shipperId, array $filters = []): array
    {
        $statusMap = $this->catalogService->getStatusMap();
        $pendingStatusId = OrderStatusMapper::resolveStatusId('PENDING', $statusMap);

        if ($pendingStatusId === null) {
            return [
                'data' => [],
                'meta' => [
                    'current_page' => 1,
                    'per_page' => 50,
                    'total' => 0,
                    'last_page' => 1,
                ],
                'summary' => $this->getShipperSummary($shipperId),
                'payment_methods' => $this->catalogService->getPaymentMethods(),
            ];
        }

        $query = $this->baseOrderQuery()
            ->whereNull('o.delivery_id')
            ->whereExists(static function ($sub) use ($pendingStatusId): void {
                $sub->select(DB::raw(1))
                    ->from('order_statuses as os_latest')
                    ->whereColumn('os_latest.order_id', 'o.order_id')
                    ->where('os_latest.status_id', $pendingStatusId)
                    ->whereRaw('os_latest.order_status_id = (SELECT MAX(os2.order_status_id) FROM order_statuses os2 WHERE os2.order_id = o.order_id)');
            });

        $paymentId = isset($filters['payment_id']) ? (int) $filters['payment_id'] : 0;
        if ($paymentId > 0) {
            $query->where('o.payment_id', $paymentId);
        }

        $this->applySearchFilter($query, $filters['search'] ?? null);

        $query->orderByDesc('o.order_id');

        $perPage = isset($filters['per_page']) ? max(1, min(100, (int) $filters['per_page'])) : 50;
        $page = max(1, (int) ($filters['page'] ?? 1));

        $total = (clone $query)->count();
        $rows = $query->forPage($page, $perPage)->get();

        return [
            'data' => $this->hydrateOrders($rows->all()),
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
            'summary' => $this->getShipperSummary($shipperId),
            'payment_methods' => $this->catalogService->getPaymentMethods(),
        ];
    }

    /**
     * List orders assigned to the authenticated delivery partner.
     *
     * @param  array{status?: string|null, search?: string|null, page?: int|null, per_page?: int|null}  $filters
     * @return array<string, mixed>
     */
    public function listMyOrders(int $shipperId, array $filters = []): array
    {
        $query = $this->baseOrderQuery()
            ->where('o.delivery_id', $shipperId);

        $statusInput = isset($filters['status']) ? trim((string) $filters['status']) : '';
        if ($statusInput !== '' && strtoupper($statusInput) !== 'ALL') {
            $statusMap = $this->catalogService->getStatusMap();
            $targetStatusId = OrderStatusMapper::resolveStatusId($statusInput, $statusMap);

            if ($targetStatusId === null) {
                return [
                    'data' => [],
                    'meta' => [
                        'current_page' => 1,
                        'per_page' => 50,
                        'total' => 0,
                        'last_page' => 1,
                    ],
                    'summary' => $this->getShipperSummary($shipperId),
                ];
            }

            $query->whereExists(static function ($sub) use ($targetStatusId): void {
                $sub->select(DB::raw(1))
                    ->from('order_statuses as os_latest')
                    ->whereColumn('os_latest.order_id', 'o.order_id')
                    ->where('os_latest.status_id', $targetStatusId)
                    ->whereRaw('os_latest.order_status_id = (SELECT MAX(os2.order_status_id) FROM order_statuses os2 WHERE os2.order_id = o.order_id)');
            });
        }

        $this->applySearchFilter($query, $filters['search'] ?? null);

        $query->orderByDesc('o.order_id');

        $perPage = isset($filters['per_page']) ? max(1, min(100, (int) $filters['per_page'])) : 50;
        $page = max(1, (int) ($filters['page'] ?? 1));

        $total = (clone $query)->count();
        $rows = $query->forPage($page, $perPage)->get();

        return [
            'data' => $this->hydrateOrders($rows->all()),
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
            'summary' => $this->getShipperSummary($shipperId),
        ];
    }

    /**
     * Get detailed view of a single order (only accessible if assigned to this shipper or still PENDING unassigned).
     *
     * @return array<string, mixed>
     */
    public function getOrder(int $shipperId, int $orderId): array
    {
        $row = $this->baseOrderQuery()
            ->where('o.order_id', $orderId)
            ->first();

        if ($row === null) {
            abort(404, 'Order not found.');
        }

        $hydrated = $this->hydrateOrders([$row])[0];

        $isOwnedByShipper = $hydrated['delivery_id'] === $shipperId;
        $isAvailablePending = $hydrated['delivery_id'] === null && $hydrated['current_status'] === 'PENDING';

        if (! $isOwnedByShipper && ! $isAvailablePending) {
            abort(403, 'You do not have permission to view this order.');
        }

        return $hydrated;
    }

    /**
     * Atomically accept a PENDING order using pessimistic row locking (lockForUpdate) to prevent race conditions.
     *
     * @return array<string, mixed>
     */
    public function acceptOrder(Account $shipper, int $orderId): array
    {
        $statusMap = $this->catalogService->getStatusMap();
        $acceptedStatusId = OrderStatusMapper::resolveStatusId('ACCEPTED', $statusMap);
        if ($acceptedStatusId === null) {
            abort(500, 'Accepted/Preparing status configuration is missing.');
        }

        DB::transaction(function () use ($shipper, $orderId, $acceptedStatusId): void {
            $order = DB::table('orders')
                ->where('order_id', $orderId)
                ->lockForUpdate()
                ->first();

            if ($order === null) {
                abort(404, 'Order not found.');
            }

            if ($order->delivery_id !== null && (int) $order->delivery_id !== (int) $shipper->account_id) {
                abort(409, 'This order has already been accepted by another delivery partner.');
            }

            $latestStatus = DB::table('order_statuses as os')
                ->join('statuses as s', 's.status_id', '=', 'os.status_id')
                ->where('os.order_id', $orderId)
                ->orderByDesc('os.order_status_id')
                ->select('os.status_id', 's.status_name')
                ->first();

            $currentRaw = strtoupper((string) ($latestStatus->status_name ?? 'PENDING'));
            if ($currentRaw !== 'PENDING') {
                abort(409, "Order cannot be accepted because its current status is {$currentRaw}.");
            }

            DB::table('orders')
                ->where('order_id', $orderId)
                ->update([
                    'delivery_id' => (int) $shipper->account_id,
                ]);

            DB::table('order_statuses')->insert([
                'status_id' => $acceptedStatusId,
                'order_id' => $orderId,
                'created_at' => now(),
            ]);
        });

        return $this->getOrder((int) $shipper->account_id, $orderId);
    }

    /**
     * Atomically advance or cancel an assigned delivery order, locking finalized orders and restoring loyalty points on cancel.
     *
     * @return array<string, mixed>
     */
    public function updateOrderStatus(Account $shipper, int $orderId, string $statusInput, ?string $cancelReason = null): array
    {
        $statusMap = $this->catalogService->getStatusMap();
        $targetStatusId = OrderStatusMapper::resolveStatusId($statusInput, $statusMap);
        if ($targetStatusId === null) {
            throw ValidationException::withMessages([
                'status_name' => ['Invalid order status specified.'],
            ]);
        }

        $targetRawStatus = strtoupper((string) array_search($targetStatusId, $statusMap, true));
        if ($targetRawStatus === 'PENDING') {
            throw ValidationException::withMessages([
                'status_name' => ['Orders cannot be reverted to PENDING.'],
            ]);
        }

        DB::transaction(function () use ($shipper, $orderId, $targetStatusId, $targetRawStatus, $cancelReason): void {
            $order = DB::table('orders')
                ->where('order_id', $orderId)
                ->lockForUpdate()
                ->first();

            if ($order === null) {
                abort(404, 'Order not found.');
            }

            if ((int) ($order->delivery_id ?? 0) !== (int) $shipper->account_id) {
                abort(403, 'You can only update orders assigned to your account.');
            }

            $currentStatus = DB::table('order_statuses as os')
                ->join('statuses as s', 's.status_id', '=', 'os.status_id')
                ->where('os.order_id', $orderId)
                ->orderByDesc('os.order_status_id')
                ->select('os.status_id', 's.status_name')
                ->first();

            $currentRaw = strtoupper((string) ($currentStatus->status_name ?? 'PENDING'));
            if (OrderStatusMapper::isFinalized($currentRaw)) {
                throw ValidationException::withMessages([
                    'status_name' => ["Cannot modify status of an order that is already {$currentRaw}."],
                ]);
            }

            $currentShipperStatus = OrderStatusMapper::toShipperStatus($currentRaw);
            $targetShipperStatus = OrderStatusMapper::toShipperStatus($targetRawStatus);

            $allowedTransitions = [
                'PENDING' => ['ACCEPTED', 'DELIVERING', 'COMPLETED'],
                'ACCEPTED' => ['DELIVERING', 'COMPLETED', 'CANCELLED'],
                'DELIVERING' => ['COMPLETED', 'CANCELLED'],
            ];

            if (! in_array($targetShipperStatus, $allowedTransitions[$currentShipperStatus] ?? [], true)) {
                throw ValidationException::withMessages([
                    'status_name' => [
                        "Cannot change status from {$currentShipperStatus} to {$targetShipperStatus}. Reverting to a previous step is not allowed.",
                    ],
                ]);
            }

            if (OrderStatusMapper::isCanceled($targetRawStatus)) {
                $cleanReason = $cancelReason !== null && trim($cancelReason) !== ''
                    ? trim($cancelReason)
                    : 'Cancelled by delivery partner';

                DB::table('orders')
                    ->where('order_id', $orderId)
                    ->update(['cancel_reason' => $cleanReason]);

                // Atomically restore customer loyalty points when delivery cancels an order
                $customer = DB::table('accounts')
                    ->where('account_id', (int) $order->account_id)
                    ->lockForUpdate()
                    ->first();

                if ($customer !== null) {
                    $restoredPoints = max(0, ((int) $customer->point) + ((int) $order->used_point) - ((int) $order->earned_point));
                    DB::table('accounts')
                        ->where('account_id', (int) $order->account_id)
                        ->update(['point' => $restoredPoints]);
                }
            }

            if ((int) ($currentStatus->status_id ?? 0) !== $targetStatusId) {
                DB::table('order_statuses')->insert([
                    'status_id' => $targetStatusId,
                    'order_id' => $orderId,
                    'created_at' => now(),
                ]);
            }
        });

        return $this->getOrder((int) $shipper->account_id, $orderId);
    }

    /**
     * Compute shift counts for the ShipperProfileBar and filter tabs in 2 lightweight indexed queries.
     *
     * @return array<string, int>
     */
    public function getShipperSummary(int $shipperId): array
    {
        $statusMap = $this->catalogService->getStatusMap();
        $pendingStatusId = OrderStatusMapper::resolveStatusId('PENDING', $statusMap);

        $pendingPoolCount = 0;
        if ($pendingStatusId !== null) {
            $pendingPoolCount = (int) DB::table('orders as o')
                ->whereNull('o.delivery_id')
                ->whereExists(static function ($sub) use ($pendingStatusId): void {
                    $sub->select(DB::raw(1))
                        ->from('order_statuses as os_latest')
                        ->whereColumn('os_latest.order_id', 'o.order_id')
                        ->where('os_latest.status_id', $pendingStatusId)
                        ->whereRaw('os_latest.order_status_id = (SELECT MAX(os2.order_status_id) FROM order_statuses os2 WHERE os2.order_id = o.order_id)');
                })
                ->count();
        }

        $myOrderLatestStatuses = DB::table('orders as o')
            ->join('order_statuses as os', function ($join): void {
                $join->on('os.order_id', '=', 'o.order_id')
                    ->whereRaw('os.order_status_id = (SELECT MAX(os2.order_status_id) FROM order_statuses os2 WHERE os2.order_id = o.order_id)');
            })
            ->join('statuses as s', 's.status_id', '=', 'os.status_id')
            ->where('o.delivery_id', $shipperId)
            ->select('s.status_name', DB::raw('COUNT(*) as cnt'))
            ->groupBy('s.status_name')
            ->get();

        $counts = [
            'pending_pool' => $pendingPoolCount,
            'total_my_orders' => 0,
            'accepted' => 0,
            'delivering' => 0,
            'active' => 0,
            'completed' => 0,
            'cancelled' => 0,
        ];

        foreach ($myOrderLatestStatuses as $row) {
            $shipperStatus = OrderStatusMapper::toShipperStatus((string) $row->status_name);
            $cnt = (int) $row->cnt;
            $counts['total_my_orders'] += $cnt;

            if ($shipperStatus === 'ACCEPTED') {
                $counts['accepted'] += $cnt;
                $counts['active'] += $cnt;
            } elseif ($shipperStatus === 'DELIVERING') {
                $counts['delivering'] += $cnt;
                $counts['active'] += $cnt;
            } elseif ($shipperStatus === 'COMPLETED') {
                $counts['completed'] += $cnt;
            } elseif ($shipperStatus === 'CANCELLED') {
                $counts['cancelled'] += $cnt;
            }
        }

        return $counts;
    }

    private function baseOrderQuery()
    {
        return DB::table('orders as o')
            ->join('payment_methods as pm', 'pm.payment_id', '=', 'o.payment_id')
            ->join('accounts as cust', 'cust.account_id', '=', 'o.account_id')
            ->leftJoin('accounts as shipper', 'shipper.account_id', '=', 'o.delivery_id')
            ->select(
                'o.order_id',
                'o.account_id',
                'o.delivery_id',
                'o.payment_id',
                'pm.payment_name',
                'cust.username as customer_username',
                'cust.email as customer_email',
                'shipper.username as shipper_username',
                'o.total',
                'o.earned_point',
                'o.used_point',
                'o.customer_note',
                'o.receiver_name',
                'o.phone_number',
                'o.full_address',
                'o.cancel_reason',
                'o.rating',
                'o.created_at'
            );
    }

    private function applySearchFilter($query, ?string $search): void
    {
        $trimmed = $search !== null ? trim($search) : '';
        if ($trimmed === '') {
            return;
        }

        $cleanNumeric = preg_replace('/[^0-9]/', '', $trimmed) ?? '';
        $like = '%'.$trimmed.'%';

        $query->where(static function ($q) use ($like, $cleanNumeric): void {
            $q->where('o.receiver_name', 'like', $like)
                ->orWhere('o.phone_number', 'like', $like)
                ->orWhere('o.full_address', 'like', $like)
                ->orWhere('cust.username', 'like', $like);

            if ($cleanNumeric !== '') {
                $q->orWhere('o.order_id', (int) $cleanNumeric);
            }
        });
    }

    /**
     * Hydrate order rows with status timeline, line items, and addons in O(1) constant SQL queries.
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

        // 1. Batch fetch status history
        $statusRows = DB::table('order_statuses as os')
            ->join('statuses as s', 's.status_id', '=', 'os.status_id')
            ->select('os.order_status_id', 'os.order_id', 'os.status_id', 's.status_name', 'os.created_at')
            ->whereIn('os.order_id', $orderIds)
            ->orderBy('os.order_status_id')
            ->get();

        $statusesByOrder = [];
        foreach ($statusRows as $sRow) {
            $oid = (int) $sRow->order_id;
            $rawName = (string) $sRow->status_name;
            $createdAt = CarbonImmutable::parse((string) $sRow->created_at);
            $statusesByOrder[$oid][] = [
                'order_status_id' => (int) $sRow->order_status_id,
                'order_id' => $oid,
                'status_id' => (int) $sRow->status_id,
                'raw_status' => $rawName,
                'status_name' => OrderStatusMapper::toShipperStatus($rawName),
                'created_at' => $createdAt->format('d/m/Y H:i'),
                'created_at_iso' => $createdAt->toISOString(),
            ];
        }

        // 2. Batch fetch order details
        $detailRows = DB::table('order_details as od')
            ->leftJoin('product_sizes as ps', 'ps.product_size_id', '=', 'od.product_size_id')
            ->leftJoin('products as p', 'p.product_id', '=', 'ps.product_id')
            ->leftJoin('sizes as sz', 'sz.size_id', '=', 'ps.size_id')
            ->leftJoin('combos as c', 'c.combo_id', '=', 'od.combo_id')
            ->select(
                'od.order_detail_id',
                'od.order_id',
                'od.product_size_id',
                'od.combo_id',
                'od.quantity',
                'od.unit_price',
                'od.total',
                'p.product_id',
                'p.product_name',
                'p.image as product_image',
                'sz.size_name',
                'c.combo_name',
                'c.image as combo_image'
            )
            ->whereIn('od.order_id', $orderIds)
            ->orderBy('od.order_detail_id')
            ->get();

        $detailIds = $detailRows->pluck('order_detail_id')->map(static fn ($id): int => (int) $id)->all();
        $addonsByDetail = [];

        // 3. Batch fetch addon order details
        if ($detailIds !== []) {
            $addonRows = DB::table('addon_order_details as aod')
                ->join('add_ons as a', 'a.addon_id', '=', 'aod.addon_id')
                ->select('aod.addon_order_detail_id', 'aod.order_detail_id', 'aod.addon_id', 'a.addon_name', 'aod.price')
                ->whereIn('aod.order_detail_id', $detailIds)
                ->orderBy('aod.addon_order_detail_id')
                ->get();

            foreach ($addonRows as $aRow) {
                $addonsByDetail[(int) $aRow->order_detail_id][] = [
                    'addon_order_detail_id' => (int) $aRow->addon_order_detail_id,
                    'addon_id' => (int) $aRow->addon_id,
                    'addon_name' => (string) $aRow->addon_name,
                    'price' => round((float) $aRow->price, 2),
                ];
            }
        }

        $itemsByOrder = [];
        foreach ($detailRows as $dRow) {
            $oid = (int) $dRow->order_id;
            $isCombo = $dRow->combo_id !== null;
            $itemsByOrder[$oid][] = [
                'order_detail_id' => (int) $dRow->order_detail_id,
                'order_id' => $oid,
                'product_size_id' => $dRow->product_size_id !== null ? (int) $dRow->product_size_id : null,
                'product_id' => $dRow->product_id !== null ? (int) $dRow->product_id : null,
                'combo_id' => $dRow->combo_id !== null ? (int) $dRow->combo_id : null,
                'product_name' => $isCombo ? null : (string) $dRow->product_name,
                'combo_name' => $isCombo ? (string) $dRow->combo_name : null,
                'size_name' => $isCombo ? 'Combo' : ($dRow->size_name !== null ? (string) $dRow->size_name : null),
                'image' => $isCombo
                    ? ($dRow->combo_image !== null ? (string) $dRow->combo_image : null)
                    : ($dRow->product_image !== null ? (string) $dRow->product_image : null),
                'quantity' => (int) $dRow->quantity,
                'unit_price' => round((float) $dRow->unit_price, 2),
                'total' => round((float) $dRow->total, 2),
                'addons' => $addonsByDetail[(int) $dRow->order_detail_id] ?? [],
            ];
        }

        $result = [];
        foreach ($orderRows as $row) {
            $oid = (int) $row->order_id;
            $history = $statusesByOrder[$oid] ?? [];
            $latest = $history !== [] ? $history[count($history) - 1] : null;
            $rawStatus = $latest['raw_status'] ?? 'PENDING';
            $createdAt = CarbonImmutable::parse((string) $row->created_at);

            $result[] = [
                'order_id' => $oid,
                'order_code' => '#ORD-'.$oid,
                'account_id' => (int) $row->account_id,
                'delivery_id' => $row->delivery_id !== null ? (int) $row->delivery_id : null,
                'payment_id' => (int) $row->payment_id,
                'payment_name' => (string) $row->payment_name,
                'customer_username' => (string) $row->customer_username,
                'customer_email' => (string) $row->customer_email,
                'shipper_username' => $row->shipper_username !== null ? (string) $row->shipper_username : null,
                'receiver_name' => (string) $row->receiver_name,
                'phone_number' => (string) $row->phone_number,
                'full_address' => (string) $row->full_address,
                'total' => round((float) $row->total, 2),
                'earned_point' => (int) $row->earned_point,
                'used_point' => (int) $row->used_point,
                'customer_note' => $row->customer_note !== null ? (string) $row->customer_note : null,
                'cancel_reason' => $row->cancel_reason !== null ? (string) $row->cancel_reason : null,
                'rating' => (int) $row->rating,
                'status_id' => $latest['status_id'] ?? null,
                'raw_status' => $rawStatus,
                'current_status' => OrderStatusMapper::toShipperStatus($rawStatus),
                'created_at' => $createdAt->format('d/m/Y H:i'),
                'created_at_iso' => $createdAt->toISOString(),
                'status_history' => $history,
                'items' => $itemsByOrder[$oid] ?? [],
            ];
        }

        return $result;
    }
}
