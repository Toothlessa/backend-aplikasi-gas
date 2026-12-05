<?php

namespace App\Http\Resources\Dashboard;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DashboardPendingTitipKirimResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tanggal_titip' => $this->tanggal_titip?->format('Y-m-d'),
            'status' => $this->status?->value,
            'jumlah' => (int) $this->jumlah,
            'jumlah_diambil' => (int) $this->jumlah_diambil,
            'sisa' => $this->sisa,
            'biaya' => $this->biaya,
            'catatan' => $this->catatan,
            'customer' => $this->customer ? [
                'id' => $this->customer->id,
                'customer_name' => $this->customer->customer_name,
                'nik' => $this->customer->nik,
                'phone' => $this->customer->phone,
            ] : null,
            'item' => $this->masterItem ? [
                'id' => $this->masterItem->id,
                'item_name' => $this->masterItem->item_name,
                'item_code' => $this->masterItem->item_code,
            ] : null,
        ];
    }
}
