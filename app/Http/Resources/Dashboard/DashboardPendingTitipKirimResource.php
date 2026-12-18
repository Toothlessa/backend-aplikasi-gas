<?php

namespace App\Http\Resources\Dashboard;

use App\Models\Pengiriman;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DashboardPendingTitipKirimResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isPengiriman = $this->resource instanceof Pengiriman;
        $type = $isPengiriman ? 'KIRIM' : 'TITIP';
        $tanggal = $isPengiriman ? $this->tanggal_kirim : $this->tanggal_titip;
        $jumlahDiambil = $isPengiriman ? (int) $this->jumlah_terkirim : (int) $this->jumlah_diambil;

        return [
            'uid' => "{$type}-{$this->id}",
            'type' => $type,
            'id' => $this->id,
            'transaction_id' => $this->transaction_id,
            'receivable' => $this->whenLoaded('transaction', function () {
                $receivable = $this->transaction?->receivables;

                return $receivable ? [
                    'id' => $receivable->id,
                    'invoice_number' => $receivable->invoice_number,
                    'status' => $receivable->status,
                    'total_amount' => (int) $receivable->total_amount,
                    'paid_amount' => (int) $receivable->paid_amount,
                    'remaining_amount' => (int) $receivable->remaining_amount,
                ] : null;
            }, null),
            'tanggal_titip' => $tanggal?->format('Y-m-d'),
            'status' => $this->status?->value,
            'jumlah' => (int) $this->jumlah,
            'jumlah_diambil' => $jumlahDiambil,
            'sisa' => $this->sisa,
            'biaya' => $isPengiriman ? 0 : $this->biaya,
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