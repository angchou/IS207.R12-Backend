<?php

namespace App\Services\Admin;

use App\Services\Customer\CatalogService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderManagementService
{
    public function __construct(private readonly CatalogService $catalogService) {}

    /**
     * List all store orders for the Admin dashboard table with filtering, search, and pagination.
     *
     * @param  array{status?: string|null, search?: string|null, payment_id?: int|null, timeframe?: string|null, page?: int|null, per_page?: int|null}  $filters
     * @return array<string, mixed>
     */
    public function listOrders(array $filters = []): array
    {
        $query = DB::table('orders as o')
            ->join('payment_methods as pm', 'pm.payment_id', '=', 'o.payment_id')
            ->join('accounts as cust', 'cust.account_id', '=', 'o.account_id')
            ->leftJoin('accounts as shipper', 'shipper.account_id', '=', 'o.delivery_id')
            ->select(
                'o.order_id',
                'o.account_id',
                'cust.username as customer_username',
                'o.delivery_id',
                'shipper.username as shipper_name',
                'o.payment_id',
                'pm.payment_name',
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

        if (isset($filters['payment_id']) && (int) $filters['payment_id'] > 0) {
            $query->where('o.payment_id', (int) $filters['payment_id']);
        }

        $timeframe = isset($filters['timeframe']) ? strtolower(trim((string) $filters['timeframe'])) : '';
        if (in_array($timeframe, ['today', 'week', 'month'], true)) {
            $now = CarbonImmutable::now();
            $start = match ($timeframe) {
                'week' => $now->subDays(6)->startOfDay(),
                'month' => $now->subDays(29)->startOfDay(),
                default => $now->startOfDay(),
            };
            $query->whereBetween('o.created_at', [$start->toDateTimeString(), $now->endOfDay()->toDateTimeString()]);
        }

        $statusInput = isset($filters['status']) ? trim((string) $filters['status']) : '';
        if ($statusInput !== '' && strtoupper($statusInput) !== 'ALL') {
            $statusMap = $this->catalogService->getStatusMap();
            $targetStatusId = OrderStatusMapper::resolveStatusId($statusInput, $statusMap);
            if ($targetStatusId === null) {
                return [
                    'data' => [],
                    'meta' => [
                        'current_page' => 1,
                        'per_page' => 20,
                        'total' => 0,
                        'last_page' => 1,
                    ],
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

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if ($search !== '') {
            $cleanNumeric = preg_replace('/[^0-9]/', '', $search) ?? '';
            $like = '%'.$search.'%';
            $query->where(static function ($q) use ($like, $cleanNumeric): void {
                $q->where('o.receiver_name', 'like', $like)
                    ->orWhere('o.phone_number', 'like', $like)
                    ->orWhere('cust.username', 'like', $like);

                if ($cleanNumeric !== '') {
                    $q->orWhere('o.order_id', (int) $cleanNumeric);
                }
            });
        }

        $query->orderByDesc('o.order_id');

        $perPage = isset($filters['per_page']) ? max(1, min(100, (int) $filters['per_page'])) : 20;
        $page = max(1, (int) ($filters['page'] ?? 1));

        $total = (clone $query)->count();
        $rows = $query->forPage($page, $perPage)->get();

        return [
            'data' => $this->hydrateOrderSummaries($rows->all()),
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ];
    }

    /**
     * Get full details for a single store order including items, addons, and status timeline.
     *
     * @return array<string, mixed>
     */
    public function getOrder(int $orderId): array
    {
        $row = DB::table('orders as o')
            ->join('payment_methods as pm', 'pm.payment_id', '=', 'o.payment_id')
            ->join('accounts as cust', 'cust.account_id', '=', 'o.account_id')
            ->leftJoin('accounts as shipper', 'shipper.account_id', '=', 'o.delivery_id')
            ->select(
                'o.order_id',
                'o.account_id',
                'cust.username as customer_username',
                'cust.email as customer_email',
                'o.delivery_id',
                'shipper.username as shipper_name',
                'o.payment_id',
                'pm.payment_name',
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
            )
            ->where('o.order_id', $orderId)
            ->first();

        if ($row === null) {
            abort(404, 'Order not found.');
        }

        $hydrated = $this->hydrateOrderSummaries([$row], true);

        return $hydrated[0];
    }

    /**
     * Update an order's workflow status (and optionally assign shipper or cancel reason).
     *
     * @param  array{status_id?: int|null, status_name?: string|null, delivery_id?: int|null, cancel_reason?: string|null}  $payload
     * @return array<string, mixed>
     */
    public function updateStatus(int $orderId, array $payload): array
    {
        $statusMap = $this->catalogService->getStatusMap();
        $targetStatusId = null;
        $targetStatusName = null;

        if (isset($payload['status_id'])) {
            $statusRow = DB::table('statuses')
                ->where('status_id', (int) $payload['status_id'])
                ->first();

            if ($statusRow !== null) {
                $targetStatusId = (int) $statusRow->status_id;
                $targetStatusName = strtoupper((string) $statusRow->status_name);
            }
        } elseif (isset($payload['status_name'])) {
            $resolvedId = OrderStatusMapper::resolveStatusId((string) $payload['status_name'], $statusMap);
            if ($resolvedId !== null) {
                $targetStatusId = $resolvedId;
                $targetStatusName = strtoupper((string) array_search($resolvedId, $statusMap, true));
            }
        }

        if ($targetStatusId === null || $targetStatusName === null) {
            throw ValidationException::withMessages([
                'status' => ['Invalid order status specified.'],
            ]);
        }

        DB::transaction(function () use ($orderId, $targetStatusId, $targetStatusName, $payload): void {
            $order = DB::table('orders')
                ->where('order_id', $orderId)
                ->lockForUpdate()
                ->first();

            if ($order === null) {
                abort(404, 'Order not found.');
            }

            $currentStatus = DB::table('order_statuses as os')
                ->join('statuses as s', 's.status_id', '=', 'os.status_id')
                ->where('os.order_id', $orderId)
                ->orderByDesc('os.order_status_id')
                ->select('os.status_id', 's.status_name')
                ->first();

            $currentRaw = strtoupper((string) ($currentStatus->status_name ?? 'PENDING'));
            if ($currentRaw === 'COMPLETED' || OrderStatusMapper::isCanceled($currentRaw)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot change status of an order that is already {$currentRaw}."],
                ]);
            }

            $updates = [];

            if (array_key_exists('delivery_id', $payload)) {
                $deliveryId = $payload['delivery_id'] !== null ? (int) $payload['delivery_id'] : null;
                if ($deliveryId !== null) {
                    $this->assertValidShipper($deliveryId);
                }
                $updates['delivery_id'] = $deliveryId;
            }

            if (OrderStatusMapper::isCanceled($targetStatusName)) {
                $updates['cancel_reason'] = isset($payload['cancel_reason']) && trim((string) $payload['cancel_reason']) !== ''
                    ? trim((string) $payload['cancel_reason'])
                    : 'Canceled by administrator';

                // Restore customer loyalty points cleanly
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

            if ($updates !== []) {
                DB::table('orders')
                    ->where('order_id', $orderId)
                    ->update($updates);
            }

            if ((int) ($currentStatus->status_id ?? 0) !== $targetStatusId) {
                DB::table('order_statuses')->insert([
                    'status_id' => $targetStatusId,
                    'order_id' => $orderId,
                    'created_at' => now(),
                ]);
            }
        });

        return $this->getOrder($orderId);
    }

    /**
     * Assign or unassign a Delivery Staff (Shipper) account to an order.
     *
     * @return array<string, mixed>
     */
    public function assignShipper(int $orderId, ?int $deliveryId): array
    {
        DB::transaction(function () use ($orderId, $deliveryId): void {
            $order = DB::table('orders')
                ->where('order_id', $orderId)
                ->lockForUpdate()
                ->first();

            if ($order === null) {
                abort(404, 'Order not found.');
            }

            $currentStatus = DB::table('order_statuses as os')
                ->join('statuses as s', 's.status_id', '=', 'os.status_id')
                ->where('os.order_id', $orderId)
                ->orderByDesc('os.order_status_id')
                ->value('s.status_name');

            $currentRaw = strtoupper((string) ($currentStatus ?? 'PENDING'));
            if ($currentRaw === 'COMPLETED' || OrderStatusMapper::isCanceled($currentRaw)) {
                throw ValidationException::withMessages([
                    'delivery_id' => ["Cannot assign delivery staff to a {$currentRaw} order."],
                ]);
            }

            if ($deliveryId !== null) {
                $this->assertValidShipper($deliveryId);
            }

            DB::table('orders')
                ->where('order_id', $orderId)
                ->update(['delivery_id' => $deliveryId]);
        });

        return $this->getOrder($orderId);
    }

    private function assertValidShipper(int $deliveryId): void
    {
        $shipper = DB::table('accounts as a')
            ->join('roles as r', 'r.role_id', '=', 'a.role_id')
            ->where('a.account_id', $deliveryId)
            ->select('a.account_id', 'a.role_id', 'r.role_name')
            ->first();

        if ($shipper === null || ((int) $shipper->role_id !== 3 && strtolower((string) $shipper->role_name) !== 'shipper')) {
            throw ValidationException::withMessages([
                'delivery_id' => ['Selected delivery staff must be a valid Shipper account.'],
            ]);
        }
    }

    /**
     * Hydrate order summaries (and optionally line items) in constant O(1) queries.
     *
     * @param  array<int, object>  $orderRows
     * @return array<int, array<string, mixed>>
     */
    private function hydrateOrderSummaries(array $orderRows, bool $includeDetails = false): array
    {
        if ($orderRows === []) {
            return [];
        }

        $orderIds = array_map(static fn (object $row): int => (int) $row->order_id, $orderRows);

        $statusRows = DB::table('order_statuses as os')
            ->join('statuses as s', 's.status_id', '=', 'os.status_id')
            ->select('os.order_status_id', 'os.order_id', 'os.status_id', 's.status_name', 'os.created_at')
            ->whereIn('os.order_id', $orderIds)
            ->orderBy('os.order_status_id')
            ->get();

        $statusesByOrder = [];
        foreach ($statusRows as $row) {
            $oid = (int) $row->order_id;
            $rawName = (string) $row->status_name;
            $statusesByOrder[$oid][] = [
                'order_status_id' => (int) $row->order_status_id,
                'status_id' => (int) $row->status_id,
                'raw_status' => $rawName,
                'status_name' => OrderStatusMapper::toDisplayStatus($rawName),
                'created_at' => (string) $row->created_at,
            ];
        }

        $detailsByOrder = [];
        if ($includeDetails) {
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

            if ($detailIds !== []) {
                $addonRows = DB::table('addon_order_details as aod')
                    ->join('add_ons as a', 'a.addon_id', '=', 'aod.addon_id')
                    ->select('aod.order_detail_id', 'aod.addon_id', 'a.addon_name', 'aod.price')
                    ->whereIn('aod.order_detail_id', $detailIds)
                    ->orderBy('aod.addon_order_detail_id')
                    ->get();

                foreach ($addonRows as $aRow) {
                    $addonsByDetail[(int) $aRow->order_detail_id][] = [
                        'addon_id' => (int) $aRow->addon_id,
                        'addon_name' => (string) $aRow->addon_name,
                        'price' => round((float) $aRow->price, 2),
                    ];
                }
            }

            foreach ($detailRows as $dRow) {
                $oid = (int) $dRow->order_id;
                $isCombo = $dRow->combo_id !== null;
                $detailsByOrder[$oid][] = [
                    'order_detail_id' => (int) $dRow->order_detail_id,
                    'type' => $isCombo ? 'combo' : 'product',
                    'product_size_id' => $dRow->product_size_id !== null ? (int) $dRow->product_size_id : null,
                    'product_id' => $dRow->product_id !== null ? (int) $dRow->product_id : null,
                    'combo_id' => $dRow->combo_id !== null ? (int) $dRow->combo_id : null,
                    'name' => $isCombo ? (string) $dRow->combo_name : (string) $dRow->product_name,
                    'size_name' => $isCombo ? 'Combo' : (string) $dRow->size_name,
                    'image' => $isCombo
                        ? ($dRow->combo_image !== null ? (string) $dRow->combo_image : null)
                        : ($dRow->product_image !== null ? (string) $dRow->product_image : null),
                    'quantity' => (int) $dRow->quantity,
                    'unit_price' => round((float) $dRow->unit_price, 2),
                    'total' => round((float) $dRow->total, 2),
                    'addons' => $addonsByDetail[(int) $dRow->order_detail_id] ?? [],
                ];
            }
        }

        $result = [];
        foreach ($orderRows as $row) {
            $oid = (int) $row->order_id;
            $history = $statusesByOrder[$oid] ?? [];
            $latest = $history !== [] ? $history[count($history) - 1] : null;
            $rawStatus = $latest['raw_status'] ?? 'PENDING';
            $createdAtCarbon = CarbonImmutable::parse((string) $row->created_at);

            $item = [
                'order_id' => $oid,
                'order_code' => '#ORD-'.$oid,
                'account_id' => (int) $row->account_id,
                'customer_username' => (string) $row->customer_username,
                'delivery_id' => $row->delivery_id !== null ? (int) $row->delivery_id : null,
                'shipper_name' => $row->shipper_name !== null ? (string) $row->shipper_name : '',
                'payment_id' => (int) $row->payment_id,
                'payment_name' => (string) $row->payment_name,
                'receiver_name' => (string) $row->receiver_name,
                'phone_number' => (string) $row->phone_number,
                'full_address' => (string) $row->full_address,
                'total' => round((float) $row->total, 2),
                'earned_point' => (int) $row->earned_point,
                'used_point' => (int) $row->used_point,
                'customer_note' => $row->customer_note !== null ? (string) $row->customer_note : '',
                'cancel_reason' => $row->cancel_reason !== null ? (string) $row->cancel_reason : '',
                'rating' => (int) $row->rating,
                'status_id' => $latest['status_id'] ?? null,
                'raw_status' => $rawStatus,
                'status_name' => OrderStatusMapper::toDisplayStatus($rawStatus),
                'created_at' => $createdAtCarbon->format('M d, Y H:i'),
                'created_at_iso' => $createdAtCarbon->toISOString(),
            ];

            if (property_exists($row, 'customer_email')) {
                $item['customer_email'] = (string) $row->customer_email;
            }

            if ($includeDetails) {
                $item['details'] = $detailsByOrder[$oid] ?? [];
                $item['status_history'] = $history;
            }

            $result[] = $item;
        }

        return $result;
    }
}
