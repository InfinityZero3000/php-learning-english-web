<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\LeaderboardService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LeaderboardController extends Controller
{
    public function index(Request $request, LeaderboardService $leaderboard): JsonResponse
    {
        $limit = min(max($request->integer('limit', 10), 1), 100);

        return ApiResponse::success([
            'week' => now()->format('o-\WW'),
            'top' => $leaderboard->top($limit),
            'daily_active_users' => $leaderboard->dailyActiveUsers(),
        ]);
    }
}
