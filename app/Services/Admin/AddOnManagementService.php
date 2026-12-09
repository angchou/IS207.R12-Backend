<?php

namespace App\Services\Admin;

use App\Models\AddOn;
use App\Models\AddonCategory;
use App\Services\Customer\CatalogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AddOnManagementService
{
    public function __construct(private readonly CatalogService $catalogService) {}

    /**
     * List all add-ons with category name and linked product counts in constant queries.
     *
     * @param  array{category_id?: int|null, search?: string|null, page?: int|null, per_page?: int|null}  $filters
     * @return array<string, mixed>
     */
    public function listAddOns(array $filters = []): array
    {
        $productCountSub = DB::table('product_addons')
            ->select('addon_id', DB::raw('COUNT(*) as products_count'))
            ->groupBy('addon_id');

        $query = DB::table('add_ons as a')
            ->leftJoin('addon_categories as ac', 'ac.category_id', '=', 'a.category_id')
            ->leftJoinSub($productCountSub, 'pc', 'pc.addon_id', '=', 'a.addon_id')
            ->select(
                'a.addon_id',
                'a.category_id',
                'ac.category_name',
                'a.addon_name',
                'a.price',
                'a.image',
                'a.description',
                DB::raw('COALESCE(pc.products_count, 0) as products_count')
            );

        if (isset($filters['category_id']) && (int) $filters['category_id'] > 0) {
            $query->where('a.category_id', (int) $filters['category_id']);
        }

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(static function ($q) use ($like): void {
                $q->where('a.addon_name', 'like', $like)
                    ->orWhere('a.description', 'like', $like);
            });
        }

        $query->orderByDesc('a.addon_id');

        $perPage = isset($filters['per_page']) ? max(1, min(100, (int) $filters['per_page'])) : null;
        if ($perPage !== null) {
            $page = max(1, (int) ($filters['page'] ?? 1));
            $total = (clone $query)->count();
            $rows = $query->forPage($page, $perPage)->get();

            return [
                'data' => $rows->map(fn (object $row): array => $this->formatAddOnRow($row))->all(),
                'meta' => [
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'last_page' => max(1, (int) ceil($total / $perPage)),
                ],
            ];
        }

        $rows = $query->get();
        $data = $rows->map(fn (object $row): array => $this->formatAddOnRow($row))->all();

        return [
            'data' => $data,
            'meta' => [
                'total' => count($data),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getAddOn(int $addonId): array
    {
        $productCountSub = DB::table('product_addons')
            ->select('addon_id', DB::raw('COUNT(*) as products_count'))
            ->groupBy('addon_id');

        $row = DB::table('add_ons as a')
            ->leftJoin('addon_categories as ac', 'ac.category_id', '=', 'a.category_id')
            ->leftJoinSub($productCountSub, 'pc', 'pc.addon_id', '=', 'a.addon_id')
            ->select(
                'a.addon_id',
                'a.category_id',
                'ac.category_name',
                'a.addon_name',
                'a.price',
                'a.image',
                'a.description',
                DB::raw('COALESCE(pc.products_count, 0) as products_count')
            )
            ->where('a.addon_id', $addonId)
            ->first();

        if ($row === null) {
            abort(404, 'Add-on not found.');
        }

        return $this->formatAddOnRow($row);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createAddOn(array $payload): array
    {
        $addon = AddOn::create([
            'category_id' => isset($payload['category_id']) ? (int) $payload['category_id'] : null,
            'addon_name' => trim((string) $payload['addon_name']),
            'price' => round((float) $payload['price'], 2),
            'image' => isset($payload['image']) && trim((string) $payload['image']) !== '' ? trim((string) $payload['image']) : null,
            'description' => isset($payload['description']) ? trim((string) $payload['description']) : null,
        ]);

        $this->catalogService->invalidate();

        return $this->getAddOn((int) $addon->addon_id);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateAddOn(int $addonId, array $payload): array
    {
        $addon = AddOn::find($addonId);
        if ($addon === null) {
            abort(404, 'Add-on not found.');
        }

        $addon->category_id = array_key_exists('category_id', $payload) && $payload['category_id'] !== null
            ? (int) $payload['category_id']
            : null;
        $addon->addon_name = trim((string) $payload['addon_name']);
        $addon->price = round((float) $payload['price'], 2);
        $addon->image = isset($payload['image']) && trim((string) $payload['image']) !== '' ? trim((string) $payload['image']) : null;
        $addon->description = isset($payload['description']) ? trim((string) $payload['description']) : null;
        $addon->save();

        $this->catalogService->invalidate();

        return $this->getAddOn($addonId);
    }

    public function deleteAddOn(int $addonId): void
    {
        DB::transaction(function () use ($addonId): void {
            $addon = AddOn::where('addon_id', $addonId)->lockForUpdate()->first();
            if ($addon === null) {
                abort(404, 'Add-on not found.');
            }

            $usedInOrders = DB::table('addon_order_details')
                ->where('addon_id', $addonId)
                ->exists();

            if ($usedInOrders) {
                throw ValidationException::withMessages([
                    'addon_id' => ['Cannot delete an add-on that exists in past orders.'],
                ]);
            }

            $addon->delete();
        });

        $this->catalogService->invalidate();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listCategories(): array
    {
        return AddonCategory::query()
            ->withCount('addOns')
            ->orderBy('category_id')
            ->get()
            ->map(static fn (AddonCategory $cat): array => [
                'category_id' => (int) $cat->category_id,
                'category_name' => (string) $cat->category_name,
                'addons_count' => (int) $cat->add_ons_count,
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function createCategory(string $categoryName): array
    {
        $category = AddonCategory::create([
            'category_name' => trim($categoryName),
        ]);

        $this->catalogService->invalidate();

        return [
            'category_id' => (int) $category->category_id,
            'category_name' => (string) $category->category_name,
            'addons_count' => 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function updateCategory(int $categoryId, string $categoryName): array
    {
        $category = AddonCategory::withCount('addOns')->find($categoryId);
        if ($category === null) {
            abort(404, 'Add-on category not found.');
        }

        $category->category_name = trim($categoryName);
        $category->save();

        $this->catalogService->invalidate();

        return [
            'category_id' => (int) $category->category_id,
            'category_name' => (string) $category->category_name,
            'addons_count' => (int) $category->add_ons_count,
        ];
    }

    public function deleteCategory(int $categoryId): void
    {
        $category = AddonCategory::find($categoryId);
        if ($category === null) {
            abort(404, 'Add-on category not found.');
        }

        $category->delete();
        $this->catalogService->invalidate();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatAddOnRow(object $row): array
    {
        return [
            'addon_id' => (int) $row->addon_id,
            'category_id' => $row->category_id !== null ? (int) $row->category_id : null,
            'category_name' => $row->category_name !== null ? (string) $row->category_name : null,
            'addon_name' => (string) $row->addon_name,
            'price' => round((float) $row->price, 2),
            'image' => $row->image !== null ? (string) $row->image : null,
            'description' => $row->description !== null ? (string) $row->description : null,
            'products_count' => (int) $row->products_count,
        ];
    }
}
