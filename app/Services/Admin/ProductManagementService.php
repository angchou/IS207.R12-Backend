<?php

namespace App\Services\Admin;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Size;
use App\Services\Customer\CatalogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductManagementService
{
    public function __construct(private readonly CatalogService $catalogService) {}

    /**
     * List all products (including UNAVAILABLE) with sizes and add-ons in constant O(1) queries.
     *
     * @param  array{category_id?: int|null, status?: string|null, tag?: string|null, search?: string|null, page?: int|null, per_page?: int|null}  $filters
     * @return array<string, mixed>
     */
    public function listProducts(array $filters = []): array
    {
        $query = DB::table('products as p')
            ->join('product_categories as pc', 'pc.category_id', '=', 'p.category_id')
            ->select(
                'p.product_id',
                'p.category_id',
                'pc.category_name',
                'p.product_name',
                'p.image',
                'p.description',
                'p.status',
                'p.tag',
                'p.review_count',
                'p.total_rating',
                'p.created_at'
            );

        if (isset($filters['category_id']) && (int) $filters['category_id'] > 0) {
            $query->where('p.category_id', (int) $filters['category_id']);
        }

        $status = isset($filters['status']) ? strtoupper(trim((string) $filters['status'])) : '';
        if (in_array($status, ['AVAILABLE', 'UNAVAILABLE'], true)) {
            $query->where('p.status', $status);
        }

        $tag = isset($filters['tag']) ? strtolower(trim((string) $filters['tag'])) : '';
        if ($tag !== '') {
            $query->whereRaw('LOWER(p.tag) = ?', [$tag]);
        }

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(static function ($q) use ($like): void {
                $q->where('p.product_name', 'like', $like)
                    ->orWhere('p.description', 'like', $like);
            });
        }

        $query->orderByDesc('p.product_id');

        $perPage = isset($filters['per_page']) ? max(1, min(100, (int) $filters['per_page'])) : null;
        if ($perPage !== null) {
            $page = max(1, (int) ($filters['page'] ?? 1));
            $total = (clone $query)->count();
            $rows = $query->forPage($page, $perPage)->get();

            return [
                'data' => $this->hydrateProducts($rows->all()),
                'meta' => [
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'last_page' => max(1, (int) ceil($total / $perPage)),
                ],
            ];
        }

        $rows = $query->get();
        $hydrated = $this->hydrateProducts($rows->all());

        return [
            'data' => $hydrated,
            'meta' => [
                'total' => count($hydrated),
            ],
        ];
    }

    /**
     * Get a single hydrated product with sizes and linked add-ons.
     *
     * @return array<string, mixed>
     */
    public function getProduct(int $productId): array
    {
        $row = DB::table('products as p')
            ->join('product_categories as pc', 'pc.category_id', '=', 'p.category_id')
            ->select(
                'p.product_id',
                'p.category_id',
                'pc.category_name',
                'p.product_name',
                'p.image',
                'p.description',
                'p.status',
                'p.tag',
                'p.review_count',
                'p.total_rating',
                'p.created_at'
            )
            ->where('p.product_id', $productId)
            ->first();

        if ($row === null) {
            abort(404, 'Product not found.');
        }

        return $this->hydrateProducts([$row])[0];
    }

    /**
     * Create a product along with its sizes and optional linked add-ons inside a transaction.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createProduct(array $payload): array
    {
        $productId = DB::transaction(function () use ($payload): int {
            $product = Product::create([
                'category_id' => (int) $payload['category_id'],
                'product_name' => trim((string) $payload['product_name']),
                'image' => isset($payload['image']) && trim((string) $payload['image']) !== '' ? trim((string) $payload['image']) : null,
                'description' => isset($payload['description']) ? trim((string) $payload['description']) : null,
                'status' => strtoupper((string) ($payload['status'] ?? 'AVAILABLE')),
                'tag' => strtolower(trim((string) $payload['tag'])),
                'review_count' => 0,
                'total_rating' => 0,
                'created_at' => now(),
            ]);

            $sizeRows = [];
            foreach ($payload['sizes'] as $sizeItem) {
                $sizeRows[] = [
                    'product_id' => (int) $product->product_id,
                    'size_id' => (int) $sizeItem['size_id'],
                    'price' => round((float) $sizeItem['price'], 2),
                ];
            }
            if ($sizeRows !== []) {
                DB::table('product_sizes')->insert($sizeRows);
            }

            $addonIds = array_values(array_unique(array_map('intval', $payload['addon_ids'] ?? [])));
            if ($addonIds !== []) {
                $addonRows = array_map(
                    static fn (int $addonId): array => [
                        'product_id' => (int) $product->product_id,
                        'addon_id' => $addonId,
                    ],
                    $addonIds
                );
                DB::table('product_addons')->insert($addonRows);
            }

            return (int) $product->product_id;
        });

        $this->catalogService->invalidate();

        return $this->getProduct($productId);
    }

    /**
     * Update a product, safely synchronizing product_sizes without breaking historical orders/combos.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateProduct(int $productId, array $payload): array
    {
        DB::transaction(function () use ($productId, $payload): void {
            $product = Product::where('product_id', $productId)->lockForUpdate()->first();
            if ($product === null) {
                abort(404, 'Product not found.');
            }

            $product->category_id = (int) $payload['category_id'];
            $product->product_name = trim((string) $payload['product_name']);
            $product->image = isset($payload['image']) && trim((string) $payload['image']) !== '' ? trim((string) $payload['image']) : null;
            $product->description = isset($payload['description']) ? trim((string) $payload['description']) : null;
            $product->status = strtoupper((string) ($payload['status'] ?? $product->status));
            $product->tag = strtolower(trim((string) $payload['tag']));
            $product->save();

            if (array_key_exists('sizes', $payload)) {
                $this->syncProductSizes($productId, $payload['sizes']);
            }

            if (array_key_exists('addon_ids', $payload)) {
                $desiredIds = array_values(array_unique(array_map('intval', $payload['addon_ids'] ?? [])));
                $existingIds = DB::table('product_addons')
                    ->where('product_id', $productId)
                    ->pluck('addon_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();

                $toDelete = array_values(array_diff($existingIds, $desiredIds));
                if ($toDelete !== []) {
                    DB::table('product_addons')
                        ->where('product_id', $productId)
                        ->whereIn('addon_id', $toDelete)
                        ->delete();
                }

                $toInsert = array_values(array_diff($desiredIds, $existingIds));
                if ($toInsert !== []) {
                    DB::table('product_addons')->insert(
                        array_map(
                            static fn (int $addonId): array => [
                                'product_id' => $productId,
                                'addon_id' => $addonId,
                            ],
                            $toInsert
                        )
                    );
                }
            }
        });

        $this->catalogService->invalidate();

        return $this->getProduct($productId);
    }

    /**
     * Quick toggle of product availability status.
     *
     * @return array<string, mixed>
     */
    public function updateStatus(int $productId, string $status): array
    {
        $product = Product::find($productId);
        if ($product === null) {
            abort(404, 'Product not found.');
        }

        $product->status = strtoupper($status);
        $product->save();

        $this->catalogService->invalidate();

        return $this->getProduct($productId);
    }

    /**
     * Delete a product if none of its sizes are referenced in historical orders or combos.
     */
    public function deleteProduct(int $productId): void
    {
        DB::transaction(function () use ($productId): void {
            $product = Product::where('product_id', $productId)->lockForUpdate()->first();
            if ($product === null) {
                abort(404, 'Product not found.');
            }

            $productSizeIds = DB::table('product_sizes')
                ->where('product_id', $productId)
                ->pluck('product_size_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            if ($productSizeIds !== []) {
                $usedInOrders = DB::table('order_details')
                    ->whereIn('product_size_id', $productSizeIds)
                    ->exists();

                if ($usedInOrders) {
                    throw ValidationException::withMessages([
                        'product_id' => ['Cannot delete a product that exists in past orders. Mark it as UNAVAILABLE instead.'],
                    ]);
                }

                $usedInCombos = DB::table('combo_details')
                    ->whereIn('product_size_id', $productSizeIds)
                    ->exists();

                if ($usedInCombos) {
                    throw ValidationException::withMessages([
                        'product_id' => ['Cannot delete a product that is included in one or more combos. Remove it from combos first.'],
                    ]);
                }
            }

            $product->delete();
        });

        $this->catalogService->invalidate();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listCategories(): array
    {
        return ProductCategory::query()
            ->withCount('products')
            ->orderBy('category_id')
            ->get()
            ->map(static fn (ProductCategory $cat): array => [
                'category_id' => (int) $cat->category_id,
                'category_name' => (string) $cat->category_name,
                'products_count' => (int) $cat->products_count,
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function createCategory(string $categoryName): array
    {
        $category = ProductCategory::create([
            'category_name' => trim($categoryName),
        ]);

        $this->catalogService->invalidate();

        return [
            'category_id' => (int) $category->category_id,
            'category_name' => (string) $category->category_name,
            'products_count' => 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function updateCategory(int $categoryId, string $categoryName): array
    {
        $category = ProductCategory::withCount('products')->find($categoryId);
        if ($category === null) {
            abort(404, 'Product category not found.');
        }

        $category->category_name = trim($categoryName);
        $category->save();

        $this->catalogService->invalidate();

        return [
            'category_id' => (int) $category->category_id,
            'category_name' => (string) $category->category_name,
            'products_count' => (int) $category->products_count,
        ];
    }

    public function deleteCategory(int $categoryId): void
    {
        $category = ProductCategory::withCount('products')->find($categoryId);
        if ($category === null) {
            abort(404, 'Product category not found.');
        }

        if ($category->products_count > 0) {
            throw ValidationException::withMessages([
                'category_id' => ['Cannot delete a category that still contains products.'],
            ]);
        }

        $category->delete();
        $this->catalogService->invalidate();
    }

    /**
     * @return array<int, array{size_id: int, size_name: string}>
     */
    public function listSizes(): array
    {
        return Size::query()
            ->orderBy('size_id')
            ->get()
            ->map(static fn (Size $size): array => [
                'size_id' => (int) $size->size_id,
                'size_name' => (string) $size->size_name,
            ])
            ->all();
    }

    /**
     * @return array{size_id: int, size_name: string}
     */
    public function createSize(string $sizeName): array
    {
        $size = Size::create([
            'size_name' => trim($sizeName),
        ]);

        $this->catalogService->invalidate();

        return [
            'size_id' => (int) $size->size_id,
            'size_name' => (string) $size->size_name,
        ];
    }

    /**
     * Update existing product sizes in place, insert new ones, and safely remove unused ones.
     *
     * @param  array<int, array{size_id: int, price: float|int|string}>  $incomingSizes
     */
    private function syncProductSizes(int $productId, array $incomingSizes): void
    {
        $existingRows = DB::table('product_sizes')
            ->where('product_id', $productId)
            ->get()
            ->keyBy('size_id');

        $incomingBySizeId = [];
        foreach ($incomingSizes as $item) {
            $incomingBySizeId[(int) $item['size_id']] = round((float) $item['price'], 2);
        }

        $removedProductSizeIds = [];
        foreach ($existingRows as $sizeId => $row) {
            if (! array_key_exists((int) $sizeId, $incomingBySizeId)) {
                $removedProductSizeIds[] = (int) $row->product_size_id;
            }
        }

        if ($removedProductSizeIds !== []) {
            $inOrders = DB::table('order_details')->whereIn('product_size_id', $removedProductSizeIds)->exists();
            $inCombos = DB::table('combo_details')->whereIn('product_size_id', $removedProductSizeIds)->exists();

            if ($inOrders || $inCombos) {
                throw ValidationException::withMessages([
                    'sizes' => ['Cannot remove a serving size that is referenced by existing combos or orders.'],
                ]);
            }

            DB::table('product_sizes')->whereIn('product_size_id', $removedProductSizeIds)->delete();
        }

        $toInsert = [];
        foreach ($incomingBySizeId as $sizeId => $price) {
            if (isset($existingRows[$sizeId])) {
                DB::table('product_sizes')
                    ->where('product_size_id', (int) $existingRows[$sizeId]->product_size_id)
                    ->update(['price' => $price]);
            } else {
                $toInsert[] = [
                    'product_id' => $productId,
                    'size_id' => $sizeId,
                    'price' => $price,
                ];
            }
        }

        if ($toInsert !== []) {
            DB::table('product_sizes')->insert($toInsert);
        }
    }

    /**
     * @param  array<int, object>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function hydrateProducts(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $productIds = array_map(static fn (object $row): int => (int) $row->product_id, $rows);

        $sizeRows = DB::table('product_sizes as ps')
            ->join('sizes as s', 's.size_id', '=', 'ps.size_id')
            ->select('ps.product_size_id', 'ps.product_id', 'ps.size_id', 's.size_name', 'ps.price')
            ->whereIn('ps.product_id', $productIds)
            ->orderBy('ps.price')
            ->orderBy('ps.size_id')
            ->get();

        $sizesByProduct = [];
        foreach ($sizeRows as $sRow) {
            $sizesByProduct[(int) $sRow->product_id][] = [
                'product_size_id' => (int) $sRow->product_size_id,
                'size_id' => (int) $sRow->size_id,
                'size_name' => (string) $sRow->size_name,
                'price' => round((float) $sRow->price, 2),
            ];
        }

        $addonRows = DB::table('product_addons as pa')
            ->join('add_ons as a', 'a.addon_id', '=', 'pa.addon_id')
            ->select('pa.product_id', 'a.addon_id', 'a.addon_name', 'a.price', 'a.category_id')
            ->whereIn('pa.product_id', $productIds)
            ->orderBy('a.addon_id')
            ->get();

        $addonsByProduct = [];
        foreach ($addonRows as $aRow) {
            $addonsByProduct[(int) $aRow->product_id][] = [
                'addon_id' => (int) $aRow->addon_id,
                'addon_name' => (string) $aRow->addon_name,
                'price' => round((float) $aRow->price, 2),
                'category_id' => $aRow->category_id !== null ? (int) $aRow->category_id : null,
            ];
        }

        $products = [];
        foreach ($rows as $row) {
            $pid = (int) $row->product_id;
            $sizes = $sizesByProduct[$pid] ?? [];
            $reviewCount = (int) $row->review_count;
            $totalRating = (int) $row->total_rating;

            $products[] = [
                'product_id' => $pid,
                'category_id' => (int) $row->category_id,
                'category_name' => (string) $row->category_name,
                'product_name' => (string) $row->product_name,
                'image' => $row->image !== null ? (string) $row->image : null,
                'description' => $row->description !== null ? (string) $row->description : null,
                'status' => (string) $row->status,
                'tag' => (string) $row->tag,
                'review_count' => $reviewCount,
                'total_rating' => $totalRating,
                'rating' => $reviewCount > 0 ? round($totalRating / $reviewCount, 1) : 0.0,
                'min_price' => $sizes !== [] ? (float) $sizes[0]['price'] : 0.0,
                'created_at' => (string) $row->created_at,
                'sizes' => $sizes,
                'addons' => $addonsByProduct[$pid] ?? [],
            ];
        }

        return $products;
    }
}
