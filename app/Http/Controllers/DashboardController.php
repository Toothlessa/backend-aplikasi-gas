<?php

namespace App\Http\Controllers;

use App\Http\Requests\Dashboard\DashboardOutstandingPaymentRequest;
use App\Http\Requests\Dashboard\DashboardPendingTitipKirimRequest;
use App\Http\Resources\Dashboard\DashboardOutstandingPaymentResource;
use App\Http\Resources\Dashboard\DashboardPendingTitipKirimResource;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __construct(
        protected DashboardService $service
    ) {}

    public function outstandingPayments(DashboardOutstandingPaymentRequest $request): JsonResponse
    {
        $result = $this->service->getOutstandingPayments(
            $request->validated('status'),
            $request->validated('customer_id')
        );

        return response()->json([
            'summary' => $result['summary'],
            'data' => DashboardOutstandingPaymentResource::collection($result['items'])->resolve($request),
        ], 200);
    }

    public function pendingTitipKirim(DashboardPendingTitipKirimRequest $request): JsonResponse
    {
        $result = $this->service->getPendingTitipKirim($request->validated('customer_id'));

        return response()->json([
            'summary' => $result['summary'],
            'data' => DashboardPendingTitipKirimResource::collection($result['items'])->resolve($request),
        ], 200);
    }
}
