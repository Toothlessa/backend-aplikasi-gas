<?php

namespace App\Http\Controllers;

use App\Http\Requests\Receivable\ReceivablePaymentRequest;
use App\Http\Requests\Receivable\ReceivableVoidRequest;
use App\Http\Requests\Receivable\StoreManualReceivableRequest;
use App\Http\Resources\Receivable\ReceivableCollection;
use App\Http\Resources\Receivable\ReceivableResource;
use App\Services\ReceivableService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ReceivableController extends Controller
{
    protected ReceivableService $receivableService;

    public function __construct(ReceivableService $receivableService)
    {
        $this->receivableService = $receivableService;
    }

    public function getAll(Request $request): JsonResponse
    {
        $status = $request->query('status');
        $customerId = $request->query('customer_id') ? (int) $request->query('customer_id') : null;

        $receivables = $this->receivableService->getAll($status, $customerId);

        return (new ReceivableCollection($receivables))->response()->setStatusCode(200);
    }

    public function getById(int $id): JsonResponse
    {
        $receivable = $this->receivableService->getReceivableById($id);

        return (new ReceivableResource($receivable))->response()->setStatusCode(200);
    }

    public function getByCustomerId(int $customerId): JsonResponse
    {
        $receivables = $this->receivableService->getByCustomerId($customerId);

        return (new ReceivableCollection($receivables))->response()->setStatusCode(200);
    }

    public function getOutstanding(Request $request): JsonResponse
    {
        $customerId = $request->query('customer_id') ? (int) $request->query('customer_id') : null;
        $receivables = $this->receivableService->getOutstanding($customerId);

        return (new ReceivableCollection($receivables))->response()->setStatusCode(200);
    }

    public function getSummary(): JsonResponse
    {
        $summary = $this->receivableService->getSummary();

        return response()->json([
            'data' => $summary
        ], 200);
    }

    public function storeManual(StoreManualReceivableRequest $request): JsonResponse
    {
        $receivable = $this->receivableService->createManualReceivable(
            $request->validated(),
            Auth::user()
        );

        return (new ReceivableResource($receivable))->response()->setStatusCode(201);
    }

    public function addPayment(int $id, ReceivablePaymentRequest $request): JsonResponse
    {
        $user = Auth::user();
        $receivable = $this->receivableService->addPayment($id, $request->validated(), $user);

        return (new ReceivableResource($receivable))->response()->setStatusCode(200);
    }

    public function voidReceivable(int $id, ReceivableVoidRequest $request): JsonResponse
    {
        $receivable = $this->receivableService->voidReceivable(
            $id,
            $request->validated(),
            $request->user()
        );

        return (new ReceivableResource($receivable))->response()->setStatusCode(200);
    }
}

