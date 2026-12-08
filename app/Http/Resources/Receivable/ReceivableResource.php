<?php

namespace App\Http\Resources\Receivable;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReceivableResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'               => $this->id,
            'invoice_number'   => $this->invoice_number,
            'trx_number' => $this->source_type === (new \App\Models\Transaction)->getMorphClass()
                            ? $this->source?->trx_number: null,
            'invoice_date'     => $this->invoice_date,
            'due_date'         => $this->due_date,
            'status'           => $this->status,
            'description'      => $this->description,
            'total_amount'     => (int) $this->total_amount,
            'paid_amount'      => (int) $this->paid_amount,
            'remaining_amount' => (int) $this->remaining_amount,
            'source_type'      => $this->source_type,
            'source_id'        => $this->source_id,
            'customer_id'      => $this->customer_id,
            'customer'         => $this->customer ? [
                'id'            => $this->customer->id,
                'customer_name' => $this->customer->customer_name,
                'nik'           => $this->customer->nik,
                'phone'         => $this->customer->phone,
            ] : null,
            'items'            => $this->receivableItems?->map(function ($item) {
                return [
                    'id'        => $item->id,
                    'item_id'   => $item->item_id,
                    'item_name' => $item->masterItem?->item_name,
                    'qty'       => (int) $item->qty,
                    'price'     => (int) $item->price,
                    'subtotal'  => (int) $item->subtotal,
                ];
            }),
            'payments'         => $this->receivablePayment?->map(function ($payment) {
                return [
                    'id'                => $payment->id,
                    'payment_date'      => $payment->payment_date,
                    'amount'            => (int) $payment->amount,
                    'payment_method'    => $payment->payment_method,
                    'payment_method_id' => $payment->payment_method_id,
                    'description'       => $payment->description,
                ];
            }),
            'created_at'       => $this->created_at?->format('Y-m-d H:i:s'),
        ];
    }
}

