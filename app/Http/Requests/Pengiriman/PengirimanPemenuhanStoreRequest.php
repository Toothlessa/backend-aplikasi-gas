<?php

namespace App\Http\Requests\Pengiriman;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PengirimanPemenuhanStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'jumlah' => ['required', 'integer', 'min:1'],
            'tanggal_pemenuhan' => ['nullable', 'date'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'payment' => ['nullable', 'array'],
            'payment.amount' => ['required_with:payment', 'numeric', 'min:1'],
            'payment.payment_method_id' => ['nullable', 'integer', 'exists:payment_methods,id'],
            'payment.payment_method' => ['nullable', 'string', 'max:50'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Data pemenuhan pengiriman tidak valid.',
            'errors' => $validator->getMessageBag(),
        ], 422));
    }
}
