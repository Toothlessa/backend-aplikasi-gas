<?php

namespace App\Http\Resources\TitipTabung;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TitipTabungRingkasanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'item_id' => (int) $this->item_id,
            'item_name' => $this->item_name,
            'item_code' => $this->item_code,
            'total_jumlah' => (int) $this->total_jumlah,
            'total_sisa' => (int) $this->total_sisa,
            'total_transaksi' => (int) $this->total_transaksi,
        ];
    }
}
