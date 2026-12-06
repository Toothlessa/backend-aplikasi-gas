<?php

namespace App\Http\Resources\Dashboard;

use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DashboardOutstandingPaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'receivable_id' => $this->id,
            'invoice_number' => $this->invoice_number,
            'invoice_date' => $this->invoice_date,
            'due_date' => $this->due_date,
            'status' => $this->status,
            'total_amount' => (int) $this->total_amount,
            'paid_amount' => (int) $this->paid_amount,
            'remaining_amount' => (int) $this->remaining_amount,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'source' => $this->source ? [
                'id' => $this->source->id,
                'trx_number' => $this->source->trx_number,
                'description' => $this->source->description,
            ] : null,
            'fulfillment' => $this->resolveFulfillment(),
            'customer' => $this->customer ? [
                'id' => $this->customer->id,
                'customer_name' => $this->customer->customer_name,
                'nik' => $this->customer->nik,
                'phone' => $this->customer->phone,
            ] : null,
            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveFulfillment(): ?array
    {
        if ($this->source_type !== (new Transaction)->getMorphClass()) {
            return null;
        }

        $source = $this->source;

        if (! $source instanceof Transaction) {
            return null;
        }

        if ($source->pengiriman) {
            return [
                'type' => 'KIRIM',
                'id' => $source->pengiriman->id,
                'status' => $source->pengiriman->status?->value,
                'jumlah' => (int) $source->pengiriman->jumlah,
                'sisa' => (int) $source->pengiriman->sisa,
            ];
        }

        if ($source->titipTabung) {
            return [
                'type' => 'TITIP',
                'id' => $source->titipTabung->id,
                'status' => $source->titipTabung->status?->value,
                'jumlah' => (int) $source->titipTabung->jumlah,
                'sisa' => (int) $source->titipTabung->sisa,
            ];
        }

        return null;
    }
}
