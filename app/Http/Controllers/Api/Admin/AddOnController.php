<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAddOnRequest;
use App\Http\Requests\Admin\UpdateAddOnRequest;
use App\Services\Admin\AddOnManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AddOnController extends Controller
{
    public function __construct(private readonly AddOnManagementService $addOnService) {}

    public function index(Request $request): JsonResponse
    {
        $result = $this->addOnService->listAddOns([
            'category_id' => $request->query('category_id'),
            'search' => $request->query('search'),
            'page' => $request->query('page'),
            'per_page' => $request->query('per_page'),
        ]);

        return response()->json($result);
    }

    public function show(int $addonId): JsonResponse
    {
        return response()->json([
            'data' => $this->addOnService->getAddOn($addonId),
        ]);
    }

    public function store(StoreAddOnRequest $request): JsonResponse
    {
        $addon = $this->addOnService->createAddOn($request->validated());

        return response()->json([
            'message' => 'Add-on created successfully.',
            'data' => $addon,
        ], 201);
    }

    public function update(UpdateAddOnRequest $request, int $addonId): JsonResponse
    {
        $addon = $this->addOnService->updateAddOn($addonId, $request->validated());

        return response()->json([
            'message' => 'Add-on updated successfully.',
            'data' => $addon,
        ]);
    }

    public function destroy(int $addonId): JsonResponse
    {
        $this->addOnService->deleteAddOn($addonId);

        return response()->json([
            'message' => 'Add-on deleted successfully.',
        ]);
    }
}
