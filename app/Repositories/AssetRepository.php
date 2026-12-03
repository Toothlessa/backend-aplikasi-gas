<?php

namespace App\Repositories;

use App\Models\Asset;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AssetRepository
{
    public function create(array $data): Asset
    {
        return Asset::create($data);
    }

    public function update(Asset $asset, array $data): Asset
    {
        $asset->fill($data);
        $asset->save();

        return $asset;
    }

    public function findById(int $id): ?Asset
    {
        return Asset::find($id);
    }

    public function sumQtyByAssetId(int $id): int
    {
        return (int) Asset::where('id', $id)->sum('quantity');
    }

    public function getSummaryAssetByOwner(): Collection
    {
        return DB::table('assets')
            ->join('asset_owners', 'asset_owners.id', '=', 'assets.owner_id')
            ->join('master_items', 'assets.item_id', '=', 'master_items.id')
            ->selectRaw('assets.owner_id, asset_owners.name, assets.item_id, master_items.item_name,
                        SUM(assets.quantity) AS quantity, SUM(assets.cogs) AS cogs, SUM(assets.selling_price) AS selling_price')
            ->groupBy('assets.owner_id', 'asset_owners.name', 'assets.item_id', 'master_items.item_name')
            ->get();
    }

    public function getDetailAsset(int $ownerId, int $itemId): EloquentCollection
    {
        return Asset::query()
            ->join('asset_owners AS ao', 'ao.id', '=', 'assets.owner_id')
            ->join('master_items AS mi', 'mi.id', '=', 'assets.item_id')
            ->select(
                'assets.*',
                'ao.name',
                'mi.item_name'
            )
            ->where('assets.owner_id', $ownerId)
            ->where('assets.item_id', $itemId)
            ->orderBy('assets.created_at')
            ->get();
    }

    public function getSummaryAssetByItemId(int $itemId): int
    {
        return (int) Asset::where('item_id', $itemId)->sum('quantity');
    }

    public function getEmptyGasStock(): int
    {
        return (int) DB::table('assets as ass')
            ->join('master_items as mi', 'mi.id', '=', 'ass.item_id')
            ->where('mi.item_name', 'GAS LPG 3KG KOSONG')
            ->sum('ass.quantity');
    }
}
