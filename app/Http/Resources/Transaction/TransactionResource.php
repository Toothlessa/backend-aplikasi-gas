<?php

namespace App\Http\Resources\Transaction;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransactionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $fulfillmentType = $this->fulfillment_type instanceof \App\Enums\FulfillmentType
            ? $this->fulfillment_type->value
            : ($this->fulfillment_type ?? 'STANDARD');

        $fulfillment = null;
        if ($fulfillmentType === 'KIRIM' && $this->pengiriman) {
            $pengiriman = $this->pengiriman;
            $fulfillment = [
                'id' => $pengiriman->id,
                'type' => 'KIRIM',
                'status' => $pengiriman->status instanceof \BackedEnum ? $pengiriman->status->value : $pengiriman->status,
                'jumlah' => (int) $pengiriman->jumlah,
                'jumlah_terkirim' => (int) $pengiriman->jumlah_terkirim,
                'sisa' => (int) $pengiriman->sisa,
            ];
        } elseif ($fulfillmentType === 'TITIP' && $this->titipTabung) {
            $titip = $this->titipTabung;
            $fulfillment = [
                'id' => $titip->id,
                'type' => 'TITIP',
                'status' => $titip->status instanceof \BackedEnum ? $titip->status->value : $titip->status,
                'jumlah' => (int) $titip->jumlah,
                'jumlah_diambil' => (int) $titip->jumlah_diambil,
                'sisa' => (int) $titip->sisa,
            ];
        }

    return [
            'id' => $this->id,
            'trx_number' => $this->trx_number,
            'description' => $this->description,
            'fulfillment_type' => $fulfillmentType,
            'fulfillment' => $fulfillment,
            'status' => $this->status ?: 'ACTIVE',
            'voided_at' => $this->voided_at?->format('Y-m-d H:i:s'),
            'void_reason' => $this->void_reason,
            'quantity'   => $this->quantity,
            'amount'     => $this->amount,
            'total'      => $this->total,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at->format('H:i:s'),

            'customer_id' => $this->customer_id,
            'customer' => [
                'nik'   => $this->customer->nik,
                'name' => $this->customer->customer_name,
            ],

            'item_id' => $this->item_id,
            'item' => [
                'item_name'   => $this->masterItem->item_name,
            ],

            'receivable' => [
                'id'               => $this->receivables?->id,
                'invoice_number'   => $this->receivables?->invoice_number,
                'total_amount'     => $this->receivables?->total_amount,
                'paid_amount'      => $this->receivables?->paid_amount,
                'remaining_amount' => $this->receivables?->remaining_amount,
                'status'           => $this->receivables?->status,
                'receivable_items' => $this->receivables?->receivableItems?->map(function ($item) {
                    return [
                        'id'       => $item->id,
                        'item_id'  => $item->item_id,
                        'qty'      => $item->qty,
                        'price'    => $item->price,
                        'subtotal' => $item->subtotal,
                    ];
                }),
                'receivable_payments' => $this->receivables?->receivablePayment?->map(function ($payment) {
                    return [
                        'id'                => $payment->id,
                        'amount'            => $payment->amount,
                        'payment_method'    => $payment->payment_method,
                        'payment_method_id' => $payment->payment_method_id,
                        'payment_date'      => $payment->payment_date,
                    ];
                }),
            ]
        ];
    }
}
