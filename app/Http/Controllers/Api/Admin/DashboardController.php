<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private readonly DashboardService $dashboardService) {}

    public function overview(Request $request): JsonResponse
    {
        $timeframe = (string) $request->query('timeframe', 'today');
        $overview = $this->dashboardService->getOverview($timeframe);

        return response()->json([
            'data' => $overview,
        ]);
    }
}
