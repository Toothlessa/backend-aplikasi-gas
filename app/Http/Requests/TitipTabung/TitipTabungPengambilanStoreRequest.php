<?php

namespace App\Http\Requests\TitipTabung;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class TitipTabungPengambilanStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'jumlah' => ['required', 'integer', 'min:1'],
            'tanggal_ambil' => ['nullable', 'date'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'payment' => ['nullable', 'array'],
            'payment.amount' => ['required_with:payment', 'numeric', 'min:1'],
            'payment.payment_method_id' => ['nullable', 'integer', 'exists:payment_methods,id'],
            'payment.payment_method' => ['nullable', 'string', 'max:50'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'jumlah.required' => 'Jumlah pengambilan wajib diisi.',
            'jumlah.integer' => 'Jumlah pengambilan harus berupa angka bulat.',
            'jumlah.min' => 'Jumlah pengambilan minimal 1.',
            'tanggal_ambil.date' => 'Format tanggal ambil tidak valid.',
            'catatan.max' => 'Catatan maksimal 1000 karakter.',
            'payment.array' => 'Data pembayaran tidak valid.',
            'payment.amount.required_with' => 'Nominal pembayaran wajib diisi.',
            'payment.amount.numeric' => 'Nominal pembayaran harus berupa angka.',
            'payment.amount.min' => 'Nominal pembayaran minimal 1.',
            'payment.payment_method_id.exists' => 'Metode pembayaran tidak ditemukan.',
            'payment.payment_method.max' => 'Metode pembayaran maksimal 50 karakter.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Data yang dikirim tidak valid.',
            'errors' => $validator->getMessageBag(),
        ], 422));
    }
}
