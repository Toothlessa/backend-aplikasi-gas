<?php

namespace App\Http\Controllers;

use App\Http\Requests\PaymentMethod\PaymentMethodIndexRequest;
use App\Http\Requests\PaymentMethod\PaymentMethodStoreRequest;
use App\Http\Requests\PaymentMethod\PaymentMethodUpdateRequest;
use App\Http\Resources\PaymentMethod\PaymentMethodCollection;
use App\Http\Resources\PaymentMethod\PaymentMethodResource;
use App\Services\PaymentMethodService;
use Illuminate\Http\JsonResponse;

class PaymentMethodController extends Controller
{
    public function __construct(
        protected PaymentMethodService $service
    ) {}

    public function index(PaymentMethodIndexRequest $request): JsonResponse
    {
        $paymentMethods = $this->service->list($request->boolean('active_only'));

        return (new PaymentMethodCollection($paymentMethods))
            ->response()
            ->setStatusCode(200);
    }

    public function store(PaymentMethodStoreRequest $request): JsonResponse
    {
        $paymentMethod = $this->service->create($request->validated());

        return (new PaymentMethodResource($paymentMethod))
            ->response()
            ->setStatusCode(201);
    }

    public function update(int $id, PaymentMethodUpdateRequest $request): JsonResponse
    {
        $paymentMethod = $this->service->update($id, $request->validated());

        return (new PaymentMethodResource($paymentMethod))
            ->response()
            ->setStatusCode(200);
    }

    public function deactivate(int $id): JsonResponse
    {
        $paymentMethod = $this->service->deactivate($id);

        return (new PaymentMethodResource($paymentMethod))
            ->response()
            ->setStatusCode(200);
    }
}
