<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\ProductManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductCategoryController extends Controller
{
    public function __construct(private readonly ProductManagementService $productService) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => $this->productService->listCategories(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_name' => ['required', 'string', 'max:255', 'unique:product_categories,category_name'],
        ], [
            'category_name.unique' => 'A product category with this name already exists.',
        ]);

        $category = $this->productService->createCategory($validated['category_name']);

        return response()->json([
            'message' => 'Product category created successfully.',
            'data' => $category,
        ], 201);
    }

    public function update(Request $request, int $categoryId): JsonResponse
    {
        $validated = $request->validate([
            'category_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('product_categories', 'category_name')->ignore($categoryId, 'category_id'),
            ],
        ], [
            'category_name.unique' => 'A product category with this name already exists.',
        ]);

        $category = $this->productService->updateCategory($categoryId, $validated['category_name']);

        return response()->json([
            'message' => 'Product category updated successfully.',
            'data' => $category,
        ]);
    }

    public function destroy(int $categoryId): JsonResponse
    {
        $this->productService->deleteCategory($categoryId);

        return response()->json([
            'message' => 'Product category deleted successfully.',
        ]);
    }
}
