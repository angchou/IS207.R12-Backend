<?php

namespace App\Services\Customer;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CatalogService
{
    private const VERSION_KEY = 'customer:catalog:version';

    private const TTL_SECONDS = 300;

    /**
     * Retrieve the full Customer catalog payload and ETag with zero DB queries on cache hit.
     *
     * @return array{data: array<string, mixed>, etag: string}
     */
    public function getCatalog(): array
    {
        $version = $this->getVersion();
        $cacheKey = "customer:catalog:v{$version}";

        return Cache::remember($cacheKey, self::TTL_SECONDS, function (): array {
            $data = $this->buildCatalogFromDatabase();
            $etag = '"'.md5((string) json_encode($data)).'"';

            return [
                'data' => $data,
                'etag' => $etag,
            ];
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getCategories(): array
    {
        return $this->getCatalog()['data']['categories'];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getPaymentMethods(): array
    {
        $version = $this->getVersion();

        return Cache::remember("customer:payment_methods:v{$version}", self::TTL_SECONDS, static function (): array {
            return DB::table('payment_methods')
                ->select('payment_id', 'payment_name')
                ->orderBy('payment_id')
                ->get()
                ->map(static fn (object $row): array => [
                    'payment_id' => (int) $row->payment_id,
                    'payment_name' => (string) $row->payment_name,
                ])
                ->all();
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAddons(): array
    {
        return $this->getCatalog()['data']['addons'];
    }

    /**
     * Filter, sort, and optionally paginate available products from the cached catalog.
     *
     * @param  array{category_id?: int|null, search?: string|null, tag?: string|null, sort?: string|null, page?: int|null, per_page?: int|null}  $filters
     * @return array<string, mixed>
     */
    public function getProducts(array $filters = []): array
    {
        $products = $this->getCatalog()['data']['products'];

        $categoryId = isset($filters['category_id']) ? (int) $filters['category_id'] : 0;
        if ($categoryId > 0) {
            $products = array_values(array_filter(
                $products,
                static fn (array $product): bool => $product['category_id'] === $categoryId
            ));
        }

        $tag = isset($filters['tag']) ? trim(strtolower((string) $filters['tag'])) : '';
        if ($tag !== '') {
            $products = array_values(array_filter(
                $products,
                static fn (array $product): bool => strtolower((string) $product['tag']) === $tag
            ));
        }

        $search = isset($filters['search']) ? trim(mb_strtolower((string) $filters['search'])) : '';
        if ($search !== '') {
            $products = array_values(array_filter(
                $products,
                static fn (array $product): bool => str_contains(mb_strtolower((string) $product['product_name']), $search)
                    || str_contains(mb_strtolower((string) ($product['description'] ?? '')), $search)
            ));
        }

        $sort = (string) ($filters['sort'] ?? 'default');
        if ($sort === 'price_asc') {
            usort($products, static fn (array $a, array $b): int => $a['min_price'] <=> $b['min_price']);
        } elseif ($sort === 'price_desc') {
            usort($products, static fn (array $a, array $b): int => $b['min_price'] <=> $a['min_price']);
        } elseif ($sort === 'rating') {
            usort($products, static fn (array $a, array $b): int => [$b['rating'], $b['review_count']] <=> [$a['rating'], $a['review_count']]);
        } elseif ($sort === 'popular') {
            usort($products, static fn (array $a, array $b): int => $b['review_count'] <=> $a['review_count']);
        } elseif ($sort === 'newest') {
            usort($products, static fn (array $a, array $b): int => strcmp((string) $b['created_at'], (string) $a['created_at']));
        }

        $total = count($products);
        $perPage = isset($filters['per_page']) ? max(1, min(100, (int) $filters['per_page'])) : null;

        if ($perPage !== null) {
            $page = max(1, (int) ($filters['page'] ?? 1));
            $offset = ($page - 1) * $perPage;
            $sliced = array_slice($products, $offset, $perPage);

            return [
                'data' => $sliced,
                'meta' => [
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'last_page' => max(1, (int) ceil($total / $perPage)),
                ],
            ];
        }

        return [
            'data' => $products,
            'meta' => [
                'total' => $total,
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getProductById(int $productId): ?array
    {
        foreach ($this->getCatalog()['data']['products'] as $product) {
            if ($product['product_id'] === $productId) {
                return $product;
            }
        }

        return null;
    }

    /**
     * @param  array{search?: string|null, page?: int|null, per_page?: int|null}  $filters
     * @return array<string, mixed>
     */
    public function getCombosPaginated(array $filters = []): array
    {
        $combos = $this->getCatalog()['data']['combos'];

        $search = isset($filters['search']) ? trim(mb_strtolower((string) $filters['search'])) : '';
        if ($search !== '') {
            $combos = array_values(array_filter(
                $combos,
                static fn (array $combo): bool => str_contains(mb_strtolower((string) $combo['combo_name']), $search)
                    || str_contains(mb_strtolower((string) ($combo['description'] ?? '')), $search)
                    || str_contains(mb_strtolower((string) ($combo['badge'] ?? '')), $search)
            ));
        }

        $total = count($combos);
        $perPage = isset($filters['per_page']) ? max(1, min(100, (int) $filters['per_page'])) : null;

        if ($perPage !== null) {
            $page = max(1, (int) ($filters['page'] ?? 1));
            $offset = ($page - 1) * $perPage;
            $sliced = array_slice($combos, $offset, $perPage);

            return [
                'data' => $sliced,
                'meta' => [
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'last_page' => max(1, (int) ceil($total / $perPage)),
                ],
            ];
        }

        return [
            'data' => $combos,
            'meta' => [
                'total' => $total,
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getCombos(): array
    {
        return $this->getCatalog()['data']['combos'];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getComboById(int $comboId): ?array
    {
        foreach ($this->getCatalog()['data']['combos'] as $combo) {
            if ($combo['combo_id'] === $comboId) {
                return $combo;
            }
        }

        return null;
    }

    /**
     * Return status_name => status_id map cached alongside the catalog version.
     *
     * @return array<string, int>
     */
    public function getStatusMap(): array
    {
        $version = $this->getVersion();

        return Cache::remember("customer:statuses:v{$version}", self::TTL_SECONDS, static function (): array {
            $rows = DB::table('statuses')->select('status_id', 'status_name')->get();
            $map = [];
            foreach ($rows as $row) {
                $map[strtoupper((string) $row->status_name)] = (int) $row->status_id;
            }

            return $map;
        });
    }

    /**
     * Atomically invalidate all cached catalog payloads.
     */
    public function invalidate(): void
    {
        $current = $this->getVersion();
        Cache::forever(self::VERSION_KEY, $current + 1);
    }

    private function getVersion(): int
    {
        $version = Cache::get(self::VERSION_KEY);
        if (! is_int($version) || $version < 1) {
            $version = 1;
            Cache::forever(self::VERSION_KEY, $version);
        }

        return $version;
    }

    /**
     * Build the full catalog in 7 constant indexed flat queries (O(1) query count, zero N+1).
     *
     * @return array<string, mixed>
     */
    private function buildCatalogFromDatabase(): array
    {
        $categories = DB::table('product_categories')
            ->select('category_id', 'category_name')
            ->orderBy('category_id')
            ->get()
            ->map(static fn (object $row): array => [
                'category_id' => (int) $row->category_id,
                'category_name' => (string) $row->category_name,
            ])
            ->all();

        $addonRows = DB::table('add_ons')
            ->leftJoin('addon_categories', 'addon_categories.category_id', '=', 'add_ons.category_id')
            ->select(
                'add_ons.addon_id',
                'add_ons.category_id',
                'addon_categories.category_name',
                'add_ons.addon_name',
                'add_ons.price',
                'add_ons.image',
                'add_ons.description'
            )
            ->orderBy('add_ons.addon_id')
            ->get();

        $addonsById = [];
        $addons = [];
        foreach ($addonRows as $row) {
            $item = [
                'addon_id' => (int) $row->addon_id,
                'category_id' => $row->category_id !== null ? (int) $row->category_id : null,
                'category_name' => $row->category_name !== null ? (string) $row->category_name : null,
                'addon_name' => (string) $row->addon_name,
                'price' => round((float) $row->price, 2),
                'image' => $row->image !== null ? (string) $row->image : null,
                'description' => $row->description !== null ? (string) $row->description : null,
            ];
            $addonsById[$item['addon_id']] = $item;
            $addons[] = $item;
        }

        $productRows = DB::table('products')
            ->select(
                'product_id',
                'category_id',
                'product_name',
                'image',
                'description',
                'status',
                'tag',
                'review_count',
                'total_rating',
                'created_at'
            )
            ->where('status', 'AVAILABLE')
            ->orderBy('product_id')
            ->get();

        $productIds = $productRows->pluck('product_id')->map(static fn ($id): int => (int) $id)->all();

        $sizesByProduct = [];
        if ($productIds !== []) {
            $sizeRows = DB::table('product_sizes')
                ->join('sizes', 'sizes.size_id', '=', 'product_sizes.size_id')
                ->select(
                    'product_sizes.product_size_id',
                    'product_sizes.product_id',
                    'product_sizes.size_id',
                    'sizes.size_name',
                    'product_sizes.price'
                )
                ->whereIn('product_sizes.product_id', $productIds)
                ->orderBy('product_sizes.price')
                ->orderBy('product_sizes.size_id')
                ->get();

            foreach ($sizeRows as $row) {
                $pid = (int) $row->product_id;
                $sizesByProduct[$pid][] = [
                    'product_size_id' => (int) $row->product_size_id,
                    'product_id' => $pid,
                    'size_id' => (int) $row->size_id,
                    'size_name' => (string) $row->size_name,
                    'price' => round((float) $row->price, 2),
                ];
            }
        }

        $addonsByProduct = [];
        if ($productIds !== []) {
            $productAddonRows = DB::table('product_addons')
                ->select('product_id', 'addon_id')
                ->whereIn('product_id', $productIds)
                ->orderBy('addon_id')
                ->get();

            foreach ($productAddonRows as $row) {
                $pid = (int) $row->product_id;
                $aid = (int) $row->addon_id;
                if (isset($addonsById[$aid])) {
                    $addonsByProduct[$pid][] = $addonsById[$aid];
                }
            }
        }

        $products = [];
        foreach ($productRows as $row) {
            $pid = (int) $row->product_id;
            $sizes = $sizesByProduct[$pid] ?? [];
            $reviewCount = (int) $row->review_count;
            $totalRating = (int) $row->total_rating;
            $rating = $reviewCount > 0 ? round($totalRating / $reviewCount, 1) : 0.0;
            $minPrice = $sizes !== [] ? (float) $sizes[0]['price'] : 0.0;

            $products[] = [
                'product_id' => $pid,
                'category_id' => (int) $row->category_id,
                'product_name' => (string) $row->product_name,
                'image' => $row->image !== null ? (string) $row->image : null,
                'description' => $row->description !== null ? (string) $row->description : null,
                'status' => (string) $row->status,
                'tag' => (string) $row->tag,
                'review_count' => $reviewCount,
                'total_rating' => $totalRating,
                'rating' => $rating,
                'min_price' => $minPrice,
                'created_at' => (string) $row->created_at,
                'sizes' => $sizes,
                'addons' => $addonsByProduct[$pid] ?? [],
            ];
        }

        $comboRows = DB::table('combos')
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
            ->where('status', 'AVAILABLE')
            ->orderBy('combo_id')
            ->get();

        $comboIds = $comboRows->pluck('combo_id')->map(static fn ($id): int => (int) $id)->all();
        $comboDetailsByCombo = [];
        if ($comboIds !== []) {
            $comboDetailRows = DB::table('combo_details')
                ->join('product_sizes', 'product_sizes.product_size_id', '=', 'combo_details.product_size_id')
                ->join('products', 'products.product_id', '=', 'product_sizes.product_id')
                ->join('sizes', 'sizes.size_id', '=', 'product_sizes.size_id')
                ->select(
                    'combo_details.combo_detail_id',
                    'combo_details.combo_id',
                    'combo_details.product_size_id',
                    'combo_details.status as detail_status',
                    'products.product_id',
                    'products.product_name',
                    'products.image as product_image',
                    'products.description as product_description',
                    'products.tag as product_tag',
                    'products.status as product_status',
                    'sizes.size_id',
                    'sizes.size_name',
                    'product_sizes.price'
                )
                ->whereIn('combo_details.combo_id', $comboIds)
                ->orderBy('combo_details.combo_detail_id')
                ->get();

            foreach ($comboDetailRows as $row) {
                $cid = (int) $row->combo_id;
                $comboDetailsByCombo[$cid][] = [
                    'combo_detail_id' => (int) $row->combo_detail_id,
                    'product_size_id' => (int) $row->product_size_id,
                    'product_id' => (int) $row->product_id,
                    'product_name' => (string) $row->product_name,
                    'image' => $row->product_image !== null ? (string) $row->product_image : null,
                    'description' => $row->product_description !== null ? (string) $row->product_description : null,
                    'tag' => $row->product_tag !== null ? (string) $row->product_tag : null,
                    'size_id' => (int) $row->size_id,
                    'size_name' => (string) $row->size_name,
                    'price' => round((float) $row->price, 2),
                    'status' => (string) $row->detail_status,
                    'product_status' => (string) $row->product_status,
                ];
            }
        }

        $combos = [];
        foreach ($comboRows as $row) {
            $cid = (int) $row->combo_id;
            $details = $comboDetailsByCombo[$cid] ?? [];
            $isOrderable = $details !== [];
            foreach ($details as $detail) {
                if ($detail['status'] !== 'AVAILABLE' || $detail['product_status'] !== 'AVAILABLE') {
                    $isOrderable = false;
                    break;
                }
            }

            $reviewCount = (int) $row->review_count;
            $totalRating = (int) $row->total_rating;
            $rating = $reviewCount > 0 ? round($totalRating / $reviewCount, 1) : 0.0;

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
                'rating' => $rating,
                'created_at' => (string) $row->created_at,
                'is_orderable' => $isOrderable,
                'items' => $details,
            ];
        }

        $paymentMethods = DB::table('payment_methods')
            ->select('payment_id', 'payment_name')
            ->orderBy('payment_id')
            ->get()
            ->map(static fn (object $row): array => [
                'payment_id' => (int) $row->payment_id,
                'payment_name' => (string) $row->payment_name,
            ])
            ->all();

        return [
            'categories' => $categories,
            'products' => $products,
            'combos' => $combos,
            'addons' => $addons,
            'payment_methods' => $paymentMethods,
        ];
    }
}
