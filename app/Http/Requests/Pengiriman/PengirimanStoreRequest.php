<?php

namespace App\Http\Requests\Pengiriman;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PengirimanStoreRequest extends FormRequest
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
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'item_id' => ['required', 'integer', 'exists:master_items,id'],
            'jumlah' => ['required', 'integer', 'min:1'],
            'tanggal_kirim' => ['required', 'date'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Data pengiriman tidak valid.',
            'errors' => $validator->getMessageBag(),
        ], 422));
    }
}
