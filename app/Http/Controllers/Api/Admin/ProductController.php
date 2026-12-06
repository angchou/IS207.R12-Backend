<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreProductRequest;
use App\Http\Requests\Admin\UpdateCatalogStatusRequest;
use App\Http\Requests\Admin\UpdateProductRequest;
use App\Services\Admin\ProductManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function __construct(private readonly ProductManagementService $productService) {}

    public function index(Request $request): JsonResponse
    {
        $result = $this->productService->listProducts([
            'category_id' => $request->query('category_id'),
            'status' => $request->query('status'),
            'tag' => $request->query('tag'),
            'search' => $request->query('search'),
            'page' => $request->query('page'),
            'per_page' => $request->query('per_page'),
        ]);

        return response()->json($result);
    }

    public function show(int $productId): JsonResponse
    {
        return response()->json([
            'data' => $this->productService->getProduct($productId),
        ]);
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = $this->productService->createProduct($request->validated());

        return response()->json([
            'message' => 'Product created successfully.',
            'data' => $product,
        ], 201);
    }

    public function update(UpdateProductRequest $request, int $productId): JsonResponse
    {
        $product = $this->productService->updateProduct($productId, $request->validated());

        return response()->json([
            'message' => 'Product updated successfully.',
            'data' => $product,
        ]);
    }

    public function updateStatus(UpdateCatalogStatusRequest $request, int $productId): JsonResponse
    {
        $product = $this->productService->updateStatus($productId, $request->validated()['status']);

        return response()->json([
            'message' => 'Product status updated successfully.',
            'data' => $product,
        ]);
    }

    public function destroy(int $productId): JsonResponse
    {
        $this->productService->deleteProduct($productId);

        return response()->json([
            'message' => 'Product deleted successfully.',
        ]);
    }
}
