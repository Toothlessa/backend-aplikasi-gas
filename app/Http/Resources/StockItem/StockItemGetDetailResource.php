<?php

namespace App\Http\Resources\StockItem;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockItemGetDetailResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'item_id' => $this->item_id,
            'item_name' => $this->item_name,
            'item_code' => $this->item_code,
            'category' => $this->category,
            'stock' => $this->stock,
            'stock_before' => $this->stock_before,
            'stock_after' => $this->stock_after,
            'movement_type' => $this->movement_type,
            'reason' => $this->reason,
            'transaction_id' => $this->transaction_id,
            'created_by' => $this->created_by,
            'created_by_name' => $this->created_by_name,
            'created_at' => $this->created_at ? date('c', strtotime($this->created_at)) : null,
        ];
    }
}
