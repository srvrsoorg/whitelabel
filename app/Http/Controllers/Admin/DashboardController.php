<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DashboardNumbers;
use Illuminate\Http\JsonResponse;

/** The administrator's dashboard. */
class DashboardController extends Controller
{
    public function getSumary(string $model, DashboardNumbers $numbers): JsonResponse
    {
        $model = ucfirst($model);

        return in_array($model, DashboardNumbers::MODELS, true) ? response()->json($numbers->summary($model)) : $this->unknown();
    }

    public function getChartData(string $model, string $filter, DashboardNumbers $numbers): JsonResponse
    {
        $model = ucfirst($model);
        if (! in_array($model, DashboardNumbers::MODELS, true) || ! in_array($filter, DashboardNumbers::RANGES, true)) {
            return $this->unknown();
        }

        return response()->json(["{$model}_chart_data" => $numbers->chart($model, $filter)]);
    }

    public function usersByCountry(DashboardNumbers $numbers): JsonResponse
    {
        $countries = $numbers->customersByCountry();

        return response()->json(['totalUsers' => $countries->sum('total'), 'usersByCountry' => $countries]);
    }

    public function serverConnectionCounts(DashboardNumbers $numbers): JsonResponse
    {
        return response()->json(['serverStatusCounts' => $numbers->connections()]);
    }

    private function unknown(): JsonResponse
    {
        return response()->json(['message' => 'There are no such numbers.'], 500);
    }
}
