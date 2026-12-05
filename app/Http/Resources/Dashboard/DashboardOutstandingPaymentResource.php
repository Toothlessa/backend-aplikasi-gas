<?php

namespace App\Http\Resources\Dashboard;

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
            'customer' => $this->customer ? [
                'id' => $this->customer->id,
                'customer_name' => $this->customer->customer_name,
                'nik' => $this->customer->nik,
                'phone' => $this->customer->phone,
            ] : null,
            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
        ];
    }
}
