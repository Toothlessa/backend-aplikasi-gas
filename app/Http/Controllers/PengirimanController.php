<?php

namespace App\Http\Controllers;

use App\Http\Requests\Pengiriman\PengirimanIndexRequest;
use App\Http\Requests\Pengiriman\PengirimanPemenuhanStoreRequest;
use App\Http\Requests\Pengiriman\PengirimanStoreRequest;
use App\Http\Requests\Pengiriman\PengirimanVoidRequest;
use App\Http\Resources\Pengiriman\PengirimanCollection;
use App\Http\Resources\Pengiriman\PengirimanResource;
use App\Services\PengirimanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class PengirimanController extends Controller
{
    public function __construct(
        protected PengirimanService $service
    ) {}

    public function index(PengirimanIndexRequest $request): PengirimanCollection
    {
        $validated = $request->validated();
        $filters = [
            'status' => $validated['status'] ?? null,
            'customer_id' => $validated['customer_id'] ?? null,
            'search' => $validated['search'] ?? null,
        ];
        $perPage = min(100, max(1, (int) ($validated['per_page'] ?? 15)));

        $items = $this->service->list($filters, $perPage);

        return new PengirimanCollection($items);
    }

    public function store(PengirimanStoreRequest $request): JsonResponse
    {
        $user = Auth::user();
        $pengiriman = $this->service->create($request->validated(), $user);

        return (new PengirimanResource($pengiriman))
            ->response()
            ->setStatusCode(201);
    }

    public function show(int $id): JsonResponse
    {
        $pengiriman = $this->service->findById($id);

        return (new PengirimanResource($pengiriman))
            ->response()
            ->setStatusCode(200);
    }

    public function storePemenuhan(int $id, PengirimanPemenuhanStoreRequest $request): JsonResponse
    {
        $user = Auth::user();
        $pengiriman = $this->service->catatPemenuhan($id, $request->validated(), $user);

        return (new PengirimanResource($pengiriman))
            ->response()
            ->setStatusCode(201);
    }

    public function voidPemenuhan(int $id, int $pemenuhanId, PengirimanVoidRequest $request): JsonResponse
    {
        $user = Auth::user();
        $validated = $request->validated();
        $pengiriman = $this->service->voidPemenuhan($id, $pemenuhanId, $validated['alasan'], $user);

        return (new PengirimanResource($pengiriman))
            ->response()
            ->setStatusCode(200);
    }

    public function batalkan(int $id): JsonResponse
    {
        $pengiriman = $this->service->batalkan($id);

        return (new PengirimanResource($pengiriman))
            ->response()
            ->setStatusCode(200);
    }
}
