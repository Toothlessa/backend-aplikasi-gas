<?php

namespace App\Http\Requests\Receivable;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreManualReceivableRequest extends FormRequest
{
    /**
     * Hanya admin yang boleh membuat piutang manual.
     */
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'customer_id'          => ['required', 'integer', 'exists:customers,id'],
            'invoice_date'         => ['required', 'date'],
            'due_date'             => ['nullable', 'date', 'after_or_equal:invoice_date'],
            'total_amount'         => ['required', 'numeric', 'min:1'],
            'paid_amount'          => ['nullable', 'numeric', 'min:0', 'lte:total_amount'],
            'notes'                => ['required', 'string', 'max:100'],
            'payment_method_id'    => ['nullable', 'integer', 'exists:payment_methods,id'],
            'items'                => ['nullable', 'array'],
            'items.*.item_id'      => ['required_with:items', 'integer', 'exists:master_items,id'],
            'items.*.qty'          => ['required_with:items', 'integer', 'min:1'],
            'items.*.price'        => ['required_with:items', 'numeric', 'min:0'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Data piutang manual tidak valid.',
            'errors' => $validator->getMessageBag(),
        ], 422));
    }
}
