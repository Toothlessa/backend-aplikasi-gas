<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Models\StockItem;
use App\Repositories\StockItemRepository;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

class StockItemService
{
    protected $repository;
    protected $masterItemService;
    protected $assetService;

    public function __construct(StockItemRepository $repository,
                                MasterItemService $masterItemService,
                                AssetService $assetService)
    {
        $this->repository           = $repository;
        $this->masterItemService    = $masterItemService;
        $this->assetService         = $assetService;
    }

    public function createNewStock($itemId, $newStockValue)
    {
        $masterItem = $this->masterItemService->findById($itemId);

        $stockData = [
            'item_id'       => $masterItem->id,
            'stock'         => $newStockValue,
            'cogs'          => $masterItem->cost_of_goods_sold,
            'selling_price' => $masterItem->selling_price,
            'prev_stock_id' => 0, # 0 when initial stock
            'movement_type' => StockMovementType::PURCHASE->value,
            'reason'        => null,
            'transaction_id'=> null,
        ];

        return $this->repository->create($stockData);
    }

    public function autoStockFromTransaction(int $itemId,
                                             int $qtyStock,
                                             ?int $sellingPrice,
                                             ?int $cogs,
                                             StockMovementType $movementType,
                                             ?int $transactionId = null,
                                             ?string $reason = null) {

        $lastStock = $this->findLatestStock($itemId);
        $prevStockId = $lastStock ? (int) $lastStock->id : null;

        $stockData = [
            'item_id'       => $itemId,
            'stock'         => $qtyStock,
            'cogs'          => $cogs,
            'selling_price' => $sellingPrice,
            'prev_stock_id' => $prevStockId,
            'movement_type' => $movementType->value,
            'reason'        => $reason,
            'transaction_id'=> $transactionId,
        ];

        return $this->repository->create($stockData);
    }

    public function createSaleReversal(StockItem $original): StockItem
    {
        return $this->autoStockFromTransaction(
            (int) $original->item_id,
            -((int) $original->stock),
            $original->selling_price === null ? null : (int) $original->selling_price,
            $original->cogs === null ? null : (int) $original->cogs,
            StockMovementType::SALE_REVERSAL,
            $original->transaction_id === null ? null : (int) $original->transaction_id,
        );
    }

    public function attachTransaction(StockItem $stock, int $transactionId): StockItem
    {
        return $this->repository->update($stock, [
            'transaction_id' => $transactionId,
        ]);
    }

    public function createAdjustment(int $itemId, int $quantity, string $reason): StockItem
    {
        return DB::transaction(function () use ($itemId, $quantity, $reason) {
            $masterItem = $this->masterItemService->findById($itemId);

            $currentStock = $this->repository->lockStockForItemAndGetCurrentStock((int) $masterItem->id);
            $stockAfter = $currentStock + $quantity;

            if ($stockAfter < 0) {
                $message = sprintf(
                    'Stok tidak mencukupi untuk pengurangan sejumlah %d. Sisa stok saat ini: %d',
                    abs($quantity),
                    $currentStock,
                );

                throw new HttpResponseException(response()->json([
                    'message' => $message,
                    'errors'  => [
                        'quantity' => [$message],
                    ],
                ], 422));
            }

            return $this->autoStockFromTransaction(
                (int) $masterItem->id,
                $quantity,
                (int) $masterItem->selling_price,
                (int) $masterItem->cost_of_goods_sold,
                StockMovementType::ADJUSTMENT,
                null,
                $reason,
            );
        });
    }

    public function updateStock($id, $data)
    {
        # validate data existence
        $this->masterItemService->findById($data['item_id']);

        $stockData = $this->findById($id);

        $immutableMovements = [
            StockMovementType::SALE,
            StockMovementType::SALE_REVERSAL,
            StockMovementType::ADJUSTMENT,
        ];

        if (in_array($stockData->movement_type, $immutableMovements, true)) {
            throw new HttpResponseException(response()->json([
                'message' => 'Stock movement cannot be updated',
                'errors'  => [
                    'stock' => ['SALE, SALE_REVERSAL, and ADJUSTMENT stock rows cannot be updated.'],
                ],
            ], 422));
        }

        return $this->repository->update($stockData, $data);
    }

    public function findById($id)
    {
        $stockItem = $this->repository->findByIdOrFail($id);

        if (! $stockItem) {
            throw new HttpResponseException(response()->json([
                'errors' => 'STOCK_NOT_FOUND',
            ])->setStatusCode(404));
        }

        return $stockItem;
    }

    public function findLatestStock(int $itemId)
    {
        $stockItem = $this->repository->findLatestStock($itemId);

        if(!$stockItem) {
            return 0;
        }

        return $stockItem;
    }

    public function getStockByItemId(int $itemId)
    {
        $stockItem = $this->repository->getStockByItemId($itemId);

        if(!$stockItem) {
            return 0;
        }

        return $stockItem;
    }

    public function getFilledGasStock() {
       $stockItem = $this->repository->getFilledGasStock();

       if(!$stockItem) {
           return 0;
       }

       return $stockItem;
    }

    public function getFilledLpg3KgStockUntilYesterday() {
        $stockItem = $this->repository->getFilledLpg3KgStockUntilYesterday();

        if(!$stockItem) {
            return 0;
        }

        return $stockItem;
    }

    public function getStockNotToday(int $itemId)
    {
        $stockItem = $this->repository->getStockNotToday($itemId);

        if(!$stockItem) {
            return 0;
        }

        return $stockItem;
    }

    public function getCurrentStock()
    {
        $stockItem = $this->repository->getCurrentStock();

        if (! $stockItem) {
            throw new HttpResponseException(response()->json([
                'error' => 'CURRENT_STOCK_NOT_FOUND',
            ])->setStatusCode(404));
        }

        return $stockItem;
    }

    public function getDetailStockByItem($itemId)
    {
        $stockItem = $this->repository->getDetailStockByItem($itemId);

        if ($stockItem->isEmpty()) {
            throw new HttpResponseException(response()->json([
                'error' => 'DETAIL_STOCK_NOT_FOUND',
            ])->setStatusCode(404));
        }

        $runningStock = 0;

        $withBalance = $stockItem->reverse()->values()->map(function ($row) use (&$runningStock) {
            $row->stock_before = $runningStock;
            $runningStock += (int) $row->stock;
            $row->stock_after = $runningStock;

            return $row;
        });

        return $withBalance->reverse()->values();
    }

    public function getDisplayStock(): array {
        $runningStock   = (int) $this->getFilledGasStock();
        $ownedGas       = (int) $this->assetService->getEmptyGasStock();
        $yesterdayStock = (int) $this->getFilledLpg3KgStockUntilYesterday();
        $emptyGas       = max($ownedGas - $runningStock, 0);

        return [
            'running_stock'   => $runningStock,
            'yesterday_stock' => $yesterdayStock,
            'empty_gas'       => $emptyGas,
            'gas_owned'       => $ownedGas,
        ];
    }

}
