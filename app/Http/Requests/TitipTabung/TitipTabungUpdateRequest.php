<?php

namespace App\Http\Requests\TitipTabung;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class TitipTabungUpdateRequest extends FormRequest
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
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'item_id' => ['required', 'integer', 'exists:master_items,id'],
            'jumlah' => ['required', 'integer', 'min:1'],
            'tanggal_titip' => ['required', 'date'],
            'biaya' => ['nullable', 'numeric', 'min:0'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'customer_id.required' => 'Pelanggan wajib dipilih.',
            'customer_id.integer' => 'Pelanggan tidak valid.',
            'customer_id.exists' => 'Pelanggan tidak ditemukan.',
            'item_id.required' => 'Jenis tabung wajib dipilih.',
            'item_id.integer' => 'Jenis tabung tidak valid.',
            'item_id.exists' => 'Jenis tabung tidak valid atau tidak ditemukan.',
            'jumlah.required' => 'Jumlah tabung wajib diisi.',
            'jumlah.integer' => 'Jumlah tabung harus berupa angka bulat.',
            'jumlah.min' => 'Jumlah tabung minimal 1.',
            'tanggal_titip.required' => 'Tanggal titip wajib diisi.',
            'tanggal_titip.date' => 'Format tanggal titip tidak valid.',
            'biaya.numeric' => 'Biaya harus berupa angka.',
            'biaya.min' => 'Biaya tidak boleh kurang dari 0.',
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
