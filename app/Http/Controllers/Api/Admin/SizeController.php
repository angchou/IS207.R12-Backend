<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\ProductManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SizeController extends Controller
{
    public function __construct(private readonly ProductManagementService $productService) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => $this->productService->listSizes(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'size_name' => ['required', 'string', 'max:255', 'unique:sizes,size_name'],
        ], [
            'size_name.unique' => 'A size with this name already exists.',
        ]);

        $size = $this->productService->createSize($validated['size_name']);

        return response()->json([
            'message' => 'Size created successfully.',
            'data' => $size,
        ], 201);
    }
}
