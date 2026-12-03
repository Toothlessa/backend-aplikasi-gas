<?php

namespace App\Http\Controllers;

use App\Http\Requests\TitipTabung\TitipTabungIndexRequest;
use App\Http\Requests\TitipTabung\TitipTabungPengambilanStoreRequest;
use App\Http\Requests\TitipTabung\TitipTabungStoreRequest;
use App\Http\Requests\TitipTabung\TitipTabungUpdateRequest;
use App\Http\Requests\TitipTabung\TitipTabungVoidRequest;
use App\Http\Resources\TitipTabung\TitipTabungCollection;
use App\Http\Resources\TitipTabung\TitipTabungResource;
use App\Http\Resources\TitipTabung\TitipTabungRingkasanResource;
use App\Services\TitipTabungService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class TitipTabungController extends Controller
{
    public function __construct(
        protected TitipTabungService $service
    ) {}

    public function index(TitipTabungIndexRequest $request): TitipTabungCollection
    {
        $validated = $request->validated();
        $filters = [
            'status' => $validated['status'] ?? null,
            'tanggal_dari' => $validated['tanggal_dari'] ?? null,
            'tanggal_sampai' => $validated['tanggal_sampai'] ?? null,
            'search' => $validated['search'] ?? null,
        ];
        $perPage = min(100, max(1, (int) ($validated['per_page'] ?? 15)));

        $items = $this->service->list($filters, $perPage);

        return new TitipTabungCollection($items);
    }

    public function store(TitipTabungStoreRequest $request): JsonResponse
    {
        $user = Auth::user();
        $titipTabung = $this->service->create($request->validated(), $user);

        return (new TitipTabungResource($titipTabung))
            ->response()
            ->setStatusCode(201);
    }

    public function show(int $id): JsonResponse
    {
        $titipTabung = $this->service->findById($id);

        return (new TitipTabungResource($titipTabung))
            ->response()
            ->setStatusCode(200);
    }

    public function update(int $id, TitipTabungUpdateRequest $request): JsonResponse
    {
        $titipTabung = $this->service->update($id, $request->validated());

        return (new TitipTabungResource($titipTabung))
            ->response()
            ->setStatusCode(200);
    }

    public function storePengambilan(int $id, TitipTabungPengambilanStoreRequest $request): JsonResponse
    {
        $user = Auth::user();
        $titipTabung = $this->service->catatPengambilan($id, $request->validated(), $user);

        return (new TitipTabungResource($titipTabung))
            ->response()
            ->setStatusCode(201);
    }

    public function voidPengambilan(int $id, int $pengambilanId, TitipTabungVoidRequest $request): JsonResponse
    {
        $user = Auth::user();
        $validated = $request->validated();
        $titipTabung = $this->service->voidPengambilan($id, $pengambilanId, $validated['alasan'], $user);

        return (new TitipTabungResource($titipTabung))
            ->response()
            ->setStatusCode(200);
    }

    public function batalkan(int $id): JsonResponse
    {
        $titipTabung = $this->service->batalkan($id);

        return (new TitipTabungResource($titipTabung))
            ->response()
            ->setStatusCode(200);
    }

    public function destroy(int $id): JsonResponse
    {
        $this->service->delete($id);

        return response()->json([
            'message' => 'Data titip tabung berhasil dihapus.',
            'data' => true,
        ], 200);
    }

    public function ringkasan(): JsonResponse
    {
        $ringkasan = $this->service->ringkasan();

        return TitipTabungRingkasanResource::collection($ringkasan)
            ->response()
            ->setStatusCode(200);
    }
}
