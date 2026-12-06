<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AddOnManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AddonCategoryController extends Controller
{
    public function __construct(private readonly AddOnManagementService $addOnService) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => $this->addOnService->listCategories(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_name' => ['required', 'string', 'max:255', 'unique:addon_categories,category_name'],
        ], [
            'category_name.unique' => 'An add-on category with this name already exists.',
        ]);

        $category = $this->addOnService->createCategory($validated['category_name']);

        return response()->json([
            'message' => 'Add-on category created successfully.',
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
                Rule::unique('addon_categories', 'category_name')->ignore($categoryId, 'category_id'),
            ],
        ], [
            'category_name.unique' => 'An add-on category with this name already exists.',
        ]);

        $category = $this->addOnService->updateCategory($categoryId, $validated['category_name']);

        return response()->json([
            'message' => 'Add-on category updated successfully.',
            'data' => $category,
        ]);
    }

    public function destroy(int $categoryId): JsonResponse
    {
        $this->addOnService->deleteCategory($categoryId);

        return response()->json([
            'message' => 'Add-on category deleted successfully.',
        ]);
    }
}
