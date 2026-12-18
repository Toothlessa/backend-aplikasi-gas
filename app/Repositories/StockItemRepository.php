<?php

namespace App\Repositories;


use App\Models\StockItem;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class StockItemRepository
{
    public function create($data)
    {
        return StockItem::create($data);
    }

    public function update(StockItem $stock, array $data): StockItem
    {
        $stock->fill($data);
        $stock->save();
        return $stock;
    }

    public function findByIdOrFail(int $id): StockItem
    {
        return StockItem::query()->findOrFail($id);
    }

    public function findByItemName()
    {

    }

    public function findLatestStock(int $itemId): ?StockItem
    {
        // return StockItem::where("item_id", $itemId)->orderByDesc("id")->first();
           return StockItem::query()
                            ->where('item_id', $itemId)
                            ->latest('id')
                            ->first(); // ← otomatis null jika tidak ada
    }

    public function lockStockForItemAndGetCurrentStock(int $itemId): int
    {
        DB::table('master_items')->where('id', $itemId)->lockForUpdate()->first();

        return (int) StockItem::query()
            ->where('item_id', $itemId)
            ->lockForUpdate()
            ->get()
            ->sum('stock');
    }

    public function getCurrentStock() {

        return DB::table('stock_items as si')
            ->join('master_items as mi', 'si.item_id', '=', 'mi.id')
            ->join('category_items as ci', 'mi.category_id', '=', 'ci.id')
            ->select([
                'si.item_id',
                'mi.item_name',
                'mi.item_code',
                'ci.name as category',
                DB::raw('SUM(si.stock) as total_stock'),
                'mi.cost_of_goods_sold',
                'mi.selling_price',
            ])
            ->groupBy([
                'si.item_id',
                'mi.item_name',
                'mi.item_code',
                'ci.name',
                'mi.cost_of_goods_sold',
                'mi.selling_price',
            ])
            ->get();
    }

    public function getDetailStockByItem(int $itemId)
    {
        return DB::table('stock_items')
            ->join('master_items', 'stock_items.item_id', '=', 'master_items.id')
            ->join('category_items', 'master_items.category_id', '=', 'category_items.id')
            ->leftJoin('users', 'stock_items.created_by', '=', 'users.id')
            ->select([
                'stock_items.id',
                'stock_items.item_id',
                'master_items.item_name',
                'master_items.item_code',
                'category_items.name as category',
                'stock_items.stock',
                'stock_items.movement_type',
                'stock_items.reason',
                'stock_items.transaction_id',
                'stock_items.created_by',
                'users.username as created_by_name',
                'stock_items.created_at',
            ])
            ->where('stock_items.item_id', $itemId)
            ->orderByDesc('stock_items.id')
            ->get();
    }

    public function getStockByItemId($itemId)
    {
        return StockItem::where('item_id', $itemId)->sum('stock');
    }

    public function getFilledGasStock() {
        return DB::table('stock_items as si')
            ->join('master_items as mi', 'mi.id', '=', 'si.item_id')
            ->where('mi.gas_role', 'FILLED')
            ->sum('si.stock');
    }

    public function getFilledLpg3KgStockUntilYesterday() {
        return DB::table('stock_items as si')
            ->join('master_items as mi', 'mi.id', '=' ,'si.item_id')
            ->where('mi.gas_role', 'FILLED')
            ->whereDate('si.created_at', '<', Carbon::today())
            ->sum('si.stock');
    }

    public function getStockNotToday($itemId)
    {
        return StockItem::where('item_id', $itemId)
                        ->whereDate('created_at', '!=', Carbon::today())
                        ->sum('stock');
    }
}
