<?php

namespace App\Services;

use App\Models\Asset;
use App\Repositories\AssetRepository;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AssetService
{
    protected AssetRepository $repository;
    protected AssetOwnerService $assetOwnerService;
    protected MasterItemService $masterItemService;

    public function __construct(
        AssetRepository $repository,
        AssetOwnerService $assetOwnerService,
        MasterItemService $masterItemService
    ) {
        $this->repository = $repository;
        $this->assetOwnerService = $assetOwnerService;
        $this->masterItemService = $masterItemService;
    }

    public function create(array $data, $user): Asset
    {
        return DB::transaction(function () use ($data, $user) {
            $assetOwner = $this->assetOwnerService->findById((int) $data['owner_id']);
            $masterItem = $this->masterItemService->findById((int) $data['item_id']);

            $flag = $data['flag'] ?? $data['type'] ?? null;
            $quantity = $this->resolveQuantity((int) $data['quantity'], $flag);
            $normalizedFlag = $quantity < 0 ? 'KELUAR' : 'MASUK';

            $asset = [
                'owner_id'      => $assetOwner->id,
                'item_id'       => $masterItem->id,
                'quantity'      => $quantity,
                'cogs'          => isset($data['cogs']) && $data['cogs'] !== null && $data['cogs'] !== '' ? (int) $data['cogs'] : 0,
                'selling_price' => isset($data['selling_price']) && $data['selling_price'] !== null && $data['selling_price'] !== '' ? (int) $data['selling_price'] : 0,
                'description'   => $data['description'] ?? null,
                'created_by'    => $user->id,
            ];

            if (Schema::hasColumn('assets', 'flag')) {
                $asset['flag'] = $normalizedFlag;
            }

            return $this->repository->create($asset);
        });
    }

    public function update(int $id, array $data, $user): Asset
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $asset      = $this->findById($id);
            $assetOwner = $this->assetOwnerService->findById((int) $data['owner_id']);
            $masterItem = $this->masterItemService->findById((int) $data['item_id']);

            $flag = $data['flag'] ?? $data['type'] ?? null;
            $quantity = $this->resolveQuantity((int) $data['quantity'], $flag);
            $normalizedFlag = $quantity < 0 ? 'KELUAR' : 'MASUK';

            $newAsset = [
                'owner_id'      => $assetOwner->id,
                'item_id'       => $masterItem->id,
                'quantity'      => $quantity,
                'cogs'          => isset($data['cogs']) && $data['cogs'] !== null && $data['cogs'] !== '' ? (int) $data['cogs'] : 0,
                'selling_price' => isset($data['selling_price']) && $data['selling_price'] !== null && $data['selling_price'] !== '' ? (int) $data['selling_price'] : 0,
                'description'   => $data['description'] ?? null,
                'updated_by'    => $user->id,
            ];

            if (Schema::hasColumn('assets', 'flag')) {
                $newAsset['flag'] = $normalizedFlag;
            }

            return $this->repository->update($asset, $newAsset);
        });
    }

    public function resolveQuantity(int $quantity, ?string $flag = null): int
    {
        $normalized = strtoupper(trim((string) $flag));

        if (in_array($normalized, ['KELUAR', 'OUT', '-'], true)) {
            return -abs($quantity);
        }

        if (in_array($normalized, ['MASUK', 'IN', '+'], true)) {
            return abs($quantity);
        }

        return $quantity;
    }

    public function findById(int $id): Asset
    {
        $asset = $this->repository->findById($id);

        if (!$asset) {
            throw new HttpResponseException(response()->json([
                'error' => 'ASSET_NOT_FOUND'
            ], 404));
        }

        return $asset;
    }

    public function getSummaryAssetByOwner(): Collection
    {
        return $this->repository->getSummaryAssetByOwner();
    }

    public function getDetailAsset(int $ownerId, int $itemId): EloquentCollection
    {
        return $this->repository->getDetailAsset($ownerId, $itemId);
    }

    public function getSummaryAssetByItemId(int $itemId): int
    {
        return $this->repository->getSummaryAssetByItemId($itemId);
    }

    public function getEmptyGasStock(): int
    {
        return $this->repository->getEmptyGasStock();
    }
}
