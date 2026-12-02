<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Agents\Models\AgentStation;
use App\Domain\Stations\Services\StationDiscoveryService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StationDiscoveryController extends Controller
{
    public function __construct(
        private readonly StationDiscoveryService $discoveryService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'region' => ['nullable', 'string', 'max:80'],
            'city' => ['nullable', 'string', 'max:80'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'radius_km' => ['nullable', 'numeric', 'min:0.1', 'max:200'],
            'available_only' => ['nullable', 'boolean'],
            'ac_only' => ['nullable', 'boolean'],
            'dc_only' => ['nullable', 'boolean'],
            'standard_charging' => ['nullable', 'boolean'],
            'premium_charging' => ['nullable', 'boolean'],
            'battery_swap' => ['nullable', 'boolean'],
            'connector_type' => ['nullable', 'string', 'max:40'],
            'max_price_tzs' => ['nullable', 'numeric', 'min:0'],
            'operating_status' => ['nullable', 'string', 'max:30'],
        ]);

        $stations = $this->discoveryService->searchStations($filters);

        return response()->json([
            'data' => $stations,
            'meta' => [
                'total' => $stations->count(),
            ],
        ]);
    }

    public function show(AgentStation $station): JsonResponse
    {
        return response()->json([
            'data' => $this->discoveryService->getStationDetails($station),
        ]);
    }

    public function resolveQr(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'qr_code' => ['required', 'string', 'max:200'],
        ]);

        return response()->json([
            'data' => $this->discoveryService->resolveQrCode($validated['qr_code']),
        ]);
    }
}
