<?php

namespace App\Http\Resources\Receivable;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReceivablePaymentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'                => $this->id,
            'receivable_id'     => $this->receivable_id,
            'payment_date'      => $this->payment_date,
            'amount'            => (int) $this->amount,
            'payment_method'    => $this->payment_method,
            'payment_method_id' => $this->payment_method_id,
            'description'       => $this->description,
            'created_at'        => $this->created_at?->format('Y-m-d H:i:s'),
        ];
    }
}

