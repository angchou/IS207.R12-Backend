<?php

namespace App\Services\Admin;

use App\Models\Combo;
use App\Services\Customer\CatalogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ComboManagementService
{
    public function __construct(private readonly CatalogService $catalogService) {}

    /**
     * List all combos (including UNAVAILABLE) with hydrated items in constant O(1) queries.
     *
     * @param  array{status?: string|null, tag?: string|null, search?: string|null, page?: int|null, per_page?: int|null}  $filters
     * @return array<string, mixed>
     */
    public function listCombos(array $filters = []): array
    {
        $query = DB::table('combos')
            ->select(
                'combo_id',
                'combo_name',
                'price',
                'original_price',
                'image',
                'description',
                'badge',
                'tag',
                'status',
                'review_count',
                'total_rating',
                'created_at'
            );

        $status = isset($filters['status']) ? strtoupper(trim((string) $filters['status'])) : '';
        if (in_array($status, ['AVAILABLE', 'UNAVAILABLE'], true)) {
            $query->where('status', $status);
        }

        $tag = isset($filters['tag']) ? strtolower(trim((string) $filters['tag'])) : '';
        if ($tag !== '') {
            $query->whereRaw('LOWER(tag) = ?', [$tag]);
        }

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(static function ($q) use ($like): void {
                $q->where('combo_name', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhere('badge', 'like', $like);
            });
        }

        $query->orderByDesc('combo_id');

        $perPage = isset($filters['per_page']) ? max(1, min(100, (int) $filters['per_page'])) : null;
        if ($perPage !== null) {
            $page = max(1, (int) ($filters['page'] ?? 1));
            $total = (clone $query)->count();
            $rows = $query->forPage($page, $perPage)->get();

            return [
                'data' => $this->hydrateCombos($rows->all()),
                'meta' => [
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'last_page' => max(1, (int) ceil($total / $perPage)),
                ],
            ];
        }

        $rows = $query->get();
        $hydrated = $this->hydrateCombos($rows->all());

        return [
            'data' => $hydrated,
            'meta' => [
                'total' => count($hydrated),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getCombo(int $comboId): array
    {
        $row = DB::table('combos')
            ->select(
                'combo_id',
                'combo_name',
                'price',
                'original_price',
                'image',
                'description',
                'badge',
                'tag',
                'status',
                'review_count',
                'total_rating',
                'created_at'
            )
            ->where('combo_id', $comboId)
            ->first();

        if ($row === null) {
            abort(404, 'Combo not found.');
        }

        return $this->hydrateCombos([$row])[0];
    }

    /**
     * Create a new combo along with its combo_details inside a transaction.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createCombo(array $payload): array
    {
        $comboId = DB::transaction(function () use ($payload): int {
            $combo = Combo::create([
                'combo_name' => trim((string) $payload['combo_name']),
                'price' => round((float) $payload['price'], 2),
                'original_price' => round((float) $payload['original_price'], 2),
                'image' => isset($payload['image']) && trim((string) $payload['image']) !== '' ? trim((string) $payload['image']) : null,
                'description' => isset($payload['description']) ? trim((string) $payload['description']) : null,
                'badge' => trim((string) $payload['badge']),
                'tag' => strtolower(trim((string) $payload['tag'])),
                'status' => strtoupper((string) ($payload['status'] ?? 'AVAILABLE')),
                'review_count' => 0,
                'total_rating' => 0,
                'created_at' => now(),
            ]);

            $detailRows = [];
            foreach ($payload['items'] as $item) {
                $qty = max(1, min(20, (int) ($item['quantity'] ?? 1)));
                for ($i = 0; $i < $qty; $i++) {
                    $detailRows[] = [
                        'combo_id' => (int) $combo->combo_id,
                        'product_size_id' => (int) $item['product_size_id'],
                        'status' => strtoupper((string) ($item['status'] ?? 'AVAILABLE')),
                    ];
                }
            }

            if ($detailRows !== []) {
                DB::table('combo_details')->insert($detailRows);
            }

            return (int) $combo->combo_id;
        });

        $this->catalogService->invalidate();

        return $this->getCombo($comboId);
    }

    /**
     * Update combo attributes and replace its combo_details atomically.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateCombo(int $comboId, array $payload): array
    {
        DB::transaction(function () use ($comboId, $payload): void {
            $combo = Combo::where('combo_id', $comboId)->lockForUpdate()->first();
            if ($combo === null) {
                abort(404, 'Combo not found.');
            }

            $combo->combo_name = trim((string) $payload['combo_name']);
            $combo->price = round((float) $payload['price'], 2);
            $combo->original_price = round((float) $payload['original_price'], 2);
            $combo->image = isset($payload['image']) && trim((string) $payload['image']) !== '' ? trim((string) $payload['image']) : null;
            $combo->description = isset($payload['description']) ? trim((string) $payload['description']) : null;
            $combo->badge = trim((string) $payload['badge']);
            $combo->tag = strtolower(trim((string) $payload['tag']));
            $combo->status = strtoupper((string) ($payload['status'] ?? $combo->status));
            $combo->save();

            if (array_key_exists('items', $payload)) {
                DB::table('combo_details')->where('combo_id', $comboId)->delete();

                $detailRows = [];
                foreach ($payload['items'] as $item) {
                    $qty = max(1, min(20, (int) ($item['quantity'] ?? 1)));
                    for ($i = 0; $i < $qty; $i++) {
                        $detailRows[] = [
                            'combo_id' => $comboId,
                            'product_size_id' => (int) $item['product_size_id'],
                            'status' => strtoupper((string) ($item['status'] ?? 'AVAILABLE')),
                        ];
                    }
                }

                if ($detailRows !== []) {
                    DB::table('combo_details')->insert($detailRows);
                }
            }
        });

        $this->catalogService->invalidate();

        return $this->getCombo($comboId);
    }

    /**
     * Quick toggle combo availability status.
     *
     * @return array<string, mixed>
     */
    public function updateStatus(int $comboId, string $status): array
    {
        $combo = Combo::find($comboId);
        if ($combo === null) {
            abort(404, 'Combo not found.');
        }

        $combo->status = strtoupper($status);
        $combo->save();

        $this->catalogService->invalidate();

        return $this->getCombo($comboId);
    }

    /**
     * Delete a combo only if it has not been referenced in past orders.
     */
    public function deleteCombo(int $comboId): void
    {
        DB::transaction(function () use ($comboId): void {
            $combo = Combo::where('combo_id', $comboId)->lockForUpdate()->first();
            if ($combo === null) {
                abort(404, 'Combo not found.');
            }

            $usedInOrders = DB::table('order_details')
                ->where('combo_id', $comboId)
                ->exists();

            if ($usedInOrders) {
                throw ValidationException::withMessages([
                    'combo_id' => ['Cannot delete a combo that exists in past orders. Mark it as UNAVAILABLE instead.'],
                ]);
            }

            $combo->delete();
        });

        $this->catalogService->invalidate();
    }

    /**
     * @param  array<int, object>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function hydrateCombos(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $comboIds = array_map(static fn (object $row): int => (int) $row->combo_id, $rows);

        $detailRows = DB::table('combo_details as cd')
            ->join('product_sizes as ps', 'ps.product_size_id', '=', 'cd.product_size_id')
            ->join('products as p', 'p.product_id', '=', 'ps.product_id')
            ->join('sizes as sz', 'sz.size_id', '=', 'ps.size_id')
            ->select(
                'cd.combo_detail_id',
                'cd.combo_id',
                'cd.product_size_id',
                'cd.status as detail_status',
                'p.product_id',
                'p.product_name',
                'p.status as product_status',
                'sz.size_id',
                'sz.size_name',
                'ps.price'
            )
            ->whereIn('cd.combo_id', $comboIds)
            ->orderBy('cd.combo_detail_id')
            ->get();

        $detailsByCombo = [];
        foreach ($detailRows as $dRow) {
            $detailsByCombo[(int) $dRow->combo_id][] = [
                'combo_detail_id' => (int) $dRow->combo_detail_id,
                'product_size_id' => (int) $dRow->product_size_id,
                'product_id' => (int) $dRow->product_id,
                'product_name' => (string) $dRow->product_name,
                'size_id' => (int) $dRow->size_id,
                'size_name' => (string) $dRow->size_name,
                'price' => round((float) $dRow->price, 2),
                'status' => (string) $dRow->detail_status,
                'product_status' => (string) $dRow->product_status,
            ];
        }

        $combos = [];
        foreach ($rows as $row) {
            $cid = (int) $row->combo_id;
            $items = $detailsByCombo[$cid] ?? [];
            $isOrderable = strtoupper((string) $row->status) === 'AVAILABLE' && $items !== [];
            if ($isOrderable) {
                foreach ($items as $item) {
                    if ($item['status'] !== 'AVAILABLE' || $item['product_status'] !== 'AVAILABLE') {
                        $isOrderable = false;
                        break;
                    }
                }
            }

            $reviewCount = (int) $row->review_count;
            $totalRating = (int) $row->total_rating;

            $combos[] = [
                'combo_id' => $cid,
                'combo_name' => (string) $row->combo_name,
                'price' => round((float) $row->price, 2),
                'original_price' => round((float) $row->original_price, 2),
                'image' => $row->image !== null ? (string) $row->image : null,
                'description' => $row->description !== null ? (string) $row->description : null,
                'badge' => (string) $row->badge,
                'tag' => (string) $row->tag,
                'status' => (string) $row->status,
                'review_count' => $reviewCount,
                'total_rating' => $totalRating,
                'rating' => $reviewCount > 0 ? round($totalRating / $reviewCount, 1) : 0.0,
                'created_at' => (string) $row->created_at,
                'is_orderable' => $isOrderable,
                'items' => $items,
            ];
        }

        return $combos;
    }
}
