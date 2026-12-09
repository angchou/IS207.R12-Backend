<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreComboRequest;
use App\Http\Requests\Admin\UpdateCatalogStatusRequest;
use App\Http\Requests\Admin\UpdateComboRequest;
use App\Services\Admin\ComboManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ComboController extends Controller
{
    public function __construct(private readonly ComboManagementService $comboService) {}

    public function index(Request $request): JsonResponse
    {
        $result = $this->comboService->listCombos([
            'status' => $request->query('status'),
            'tag' => $request->query('tag'),
            'search' => $request->query('search'),
            'page' => $request->query('page'),
            'per_page' => $request->query('per_page'),
        ]);

        return response()->json($result);
    }

    public function show(int $comboId): JsonResponse
    {
        return response()->json([
            'data' => $this->comboService->getCombo($comboId),
        ]);
    }

    public function store(StoreComboRequest $request): JsonResponse
    {
        $combo = $this->comboService->createCombo($request->validated());

        return response()->json([
            'message' => 'Combo created successfully.',
            'data' => $combo,
        ], 201);
    }

    public function update(UpdateComboRequest $request, int $comboId): JsonResponse
    {
        $combo = $this->comboService->updateCombo($comboId, $request->validated());

        return response()->json([
            'message' => 'Combo updated successfully.',
            'data' => $combo,
        ]);
    }

    public function updateStatus(UpdateCatalogStatusRequest $request, int $comboId): JsonResponse
    {
        $combo = $this->comboService->updateStatus($comboId, $request->validated()['status']);

        return response()->json([
            'message' => 'Combo status updated successfully.',
            'data' => $combo,
        ]);
    }

    public function destroy(int $comboId): JsonResponse
    {
        $this->comboService->deleteCombo($comboId);

        return response()->json([
            'message' => 'Combo deleted successfully.',
        ]);
    }
}
