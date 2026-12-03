<?php

namespace App\Http\Requests\TitipTabung;

use App\Enums\StatusTitipTabung;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class TitipTabungIndexRequest extends FormRequest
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
            'status' => ['nullable', 'string', Rule::enum(StatusTitipTabung::class)],
            'tanggal_dari' => ['nullable', 'date'],
            'tanggal_sampai' => ['nullable', 'date', 'after_or_equal:tanggal_dari'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.enum' => 'Filter status tidak valid.',
            'tanggal_dari.date' => 'Format tanggal dari tidak valid.',
            'tanggal_sampai.date' => 'Format tanggal sampai tidak valid.',
            'tanggal_sampai.after_or_equal' => 'Tanggal sampai tidak boleh sebelum tanggal dari.',
            'search.max' => 'Kata pencarian maksimal 100 karakter.',
            'per_page.integer' => 'Jumlah data per halaman harus berupa angka bulat.',
            'per_page.min' => 'Jumlah data per halaman minimal 1.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Parameter filter tidak valid.',
            'errors' => $validator->getMessageBag(),
        ], 422));
    }
}
