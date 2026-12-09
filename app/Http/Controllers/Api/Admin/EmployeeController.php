<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreEmployeeRequest;
use App\Http\Requests\Admin\UpdateEmployeeRequest;
use App\Models\Account;
use App\Services\Admin\EmployeeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmployeeController extends Controller
{
    public function __construct(private readonly EmployeeService $employeeService) {}

    public function index(Request $request): JsonResponse
    {
        $result = $this->employeeService->listEmployees([
            'role_id' => $request->query('role_id'),
            'search' => $request->query('search'),
            'page' => $request->query('page'),
            'per_page' => $request->query('per_page'),
        ]);

        return response()->json($result);
    }

    public function show(int $accountId): JsonResponse
    {
        $employee = $this->employeeService->getEmployee($accountId);

        return response()->json([
            'data' => $employee,
        ]);
    }

    public function store(StoreEmployeeRequest $request): JsonResponse
    {
        $employee = $this->employeeService->createEmployee($request->validated());

        return response()->json([
            'message' => "Created new {$employee['role_name']} account \"{$employee['username']}\".",
            'data' => $employee,
        ], 201);
    }

    public function update(UpdateEmployeeRequest $request, int $accountId): JsonResponse
    {
        $employee = $this->employeeService->updateEmployee($accountId, $request->validated());

        return response()->json([
            'message' => "Updated account \"{$employee['username']}\" successfully.",
            'data' => $employee,
        ]);
    }

    public function destroy(Request $request, int $accountId): JsonResponse
    {
        /** @var Account $currentAdmin */
        $currentAdmin = $request->user();
        $this->employeeService->deleteEmployee($accountId, (int) $currentAdmin->account_id);

        return response()->json([
            'message' => 'Staff account deleted successfully.',
        ]);
    }
}
