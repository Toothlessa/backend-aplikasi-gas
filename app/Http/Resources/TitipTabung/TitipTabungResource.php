<?php

namespace App\Http\Resources\TitipTabung;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TitipTabungResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'customer_id' => $this->customer_id,
            'customer' => $this->whenLoaded('customer', fn () => [
                'id' => $this->customer->id,
                'customer_name' => $this->customer->customer_name,
                'phone' => $this->customer->phone,
                'nik' => $this->customer->nik,
            ]),
            'item_id' => $this->item_id,
            'item' => $this->whenLoaded('masterItem', fn () => [
                'id' => $this->masterItem->id,
                'item_name' => $this->masterItem->item_name,
                'item_code' => $this->masterItem->item_code,
            ]),
            'jumlah' => (int) $this->jumlah,
            'jumlah_diambil' => (int) $this->jumlah_diambil,
            'sisa' => (int) $this->sisa,
            'tanggal_titip' => $this->tanggal_titip?->format('Y-m-d'),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'biaya' => (float) $this->biaya,
            'catatan' => $this->catatan,
            'user_id' => $this->user_id,
            'pengambilan' => $this->whenLoaded('pengambilan', fn () => TitipTabungPengambilanResource::collection($this->pengambilan)),
            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at?->format('Y-m-d H:i:s'),
        ];
    }
}
