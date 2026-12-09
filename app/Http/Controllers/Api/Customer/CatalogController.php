<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Services\Admin\BannerService;
use App\Services\Customer\CatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function __construct(
        private readonly CatalogService $catalogService,
        private readonly BannerService $bannerService
    ) {}

    public function catalog(Request $request): JsonResponse
    {
        $payload = $this->catalogService->getCatalog();

        return $this->respondWithEtag($request, $payload['data'], $payload['etag']);
    }

    public function categories(Request $request): JsonResponse
    {
        $payload = $this->catalogService->getCatalog();

        return $this->respondWithEtag(
            $request,
            ['data' => $payload['data']['categories']],
            '"'.md5('categories:'.$payload['etag']).'"'
        );
    }

    public function products(Request $request): JsonResponse
    {
        $filters = [
            'category_id' => $request->query('category_id'),
            'search' => $request->query('search'),
            'tag' => $request->query('tag'),
            'sort' => $request->query('sort'),
            'page' => $request->query('page'),
            'per_page' => $request->query('per_page'),
        ];

        $result = $this->catalogService->getProducts($filters);
        $etag = '"'.md5('products:'.$this->catalogService->getCatalog()['etag'].':'.json_encode($filters)).'"';

        return $this->respondWithEtag($request, $result, $etag);
    }

    public function showProduct(Request $request, int $productId): JsonResponse
    {
        $product = $this->catalogService->getProductById($productId);
        if ($product === null) {
            return response()->json(['message' => 'Product not found.'], 404);
        }

        $etag = '"'.md5('product:'.$productId.':'.$this->catalogService->getCatalog()['etag']).'"';

        return $this->respondWithEtag($request, ['data' => $product], $etag);
    }

    public function combos(Request $request): JsonResponse
    {
        $filters = [
            'search' => $request->query('search'),
            'page' => $request->query('page'),
            'per_page' => $request->query('per_page'),
        ];

        $result = $this->catalogService->getCombosPaginated($filters);
        $etag = '"'.md5('combos:'.$this->catalogService->getCatalog()['etag'].':'.json_encode($filters)).'"';

        return $this->respondWithEtag($request, $result, $etag);
    }

    public function showCombo(Request $request, int $comboId): JsonResponse
    {
        $combo = $this->catalogService->getComboById($comboId);
        if ($combo === null) {
            return response()->json(['message' => 'Combo not found.'], 404);
        }

        $etag = '"'.md5('combo:'.$comboId.':'.$this->catalogService->getCatalog()['etag']).'"';

        return $this->respondWithEtag($request, ['data' => $combo], $etag);
    }

    public function addons(Request $request): JsonResponse
    {
        $payload = $this->catalogService->getCatalog();

        return $this->respondWithEtag(
            $request,
            ['data' => $payload['data']['addons']],
            '"'.md5('addons:'.$payload['etag']).'"'
        );
    }

    public function paymentMethods(Request $request): JsonResponse
    {
        $payload = $this->catalogService->getCatalog();

        return $this->respondWithEtag(
            $request,
            ['data' => $payload['data']['payment_methods']],
            '"'.md5('payment_methods:'.$payload['etag']).'"'
        );
    }

    public function activeBanner(Request $request): JsonResponse
    {
        $payload = $this->bannerService->getActiveBannerCached();

        return $this->respondWithEtag(
            $request,
            ['data' => $payload['data']],
            $payload['etag']
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function respondWithEtag(Request $request, array $data, string $etag): JsonResponse
    {
        if ($request->headers->get('If-None-Match') === $etag) {
            return response()->json(null, 304)
                ->header('ETag', $etag)
                ->header('Cache-Control', 'public, max-age=60');
        }

        return response()->json($data, 200)
            ->header('ETag', $etag)
            ->header('Cache-Control', 'public, max-age=60');
    }
}
