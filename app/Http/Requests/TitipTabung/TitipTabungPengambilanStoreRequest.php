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
