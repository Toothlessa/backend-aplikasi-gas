<?php

namespace App\Http\Controllers;

use App\Http\Requests\Asset\AssetCreateRequest;
use App\Http\Requests\Asset\AssetUpdateRequest;
use App\Http\Resources\Asset\AssetCreateResource;
use App\Http\Resources\Asset\AssetGetDetailCollection;
use App\Http\Resources\Asset\AssetGetSummaryCollection;
use App\Services\AssetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class AssetController extends Controller
{
    protected AssetService $service;

    public function __construct(AssetService $service)
    {
        $this->service = $service;
    }

    public function create(AssetCreateRequest $request): JsonResponse
    {
        $user = Auth::user();
        $data = $request->validated();

        $asset = $this->service->create($data, $user);

        return (new AssetCreateResource($asset))->response()->setStatusCode(201);
    }

    public function update($id, AssetUpdateRequest $request): JsonResponse
    {
        $user = Auth::user();
        $data = $request->validated();

        $asset = $this->service->update((int) $id, $data, $user);

        return (new AssetCreateResource($asset))->response()->setStatusCode(200);
    }

    public function getSumAssetByOwner(): JsonResponse
    {
        $asset = $this->service->getSummaryAssetByOwner();

        return (new AssetGetSummaryCollection($asset))->response()->setStatusCode(200);
    }

    public function getDetailAsset($ownerId, $itemId): JsonResponse
    {
        $detailAsset = $this->service->getDetailAsset((int) $ownerId, (int) $itemId);

        return (new AssetGetDetailCollection($detailAsset))->response()->setStatusCode(200);
    }
}
