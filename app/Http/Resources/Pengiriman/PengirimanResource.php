<?php

namespace App\Http\Resources\Pengiriman;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PengirimanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'transaction_id' => $this->transaction_id,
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
            'jumlah_terkirim' => (int) $this->jumlah_terkirim,
            'sisa' => (int) $this->sisa,
            'tanggal_kirim' => $this->tanggal_kirim?->format('Y-m-d'),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'catatan' => $this->catatan,
            'user_id' => $this->user_id,
            'pemenuhan' => $this->whenLoaded('pemenuhan', fn () => PengirimanPemenuhanResource::collection($this->pemenuhan)),
            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at?->format('Y-m-d H:i:s'),
        ];
    }
}
