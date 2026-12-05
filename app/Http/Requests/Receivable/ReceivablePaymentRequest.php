<?php

namespace App\Http\Requests\Receivable;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ReceivablePaymentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'amount'            => ['required', 'numeric', 'min:1'],
            'payment_method'    => $this->filled('payment_method_id')
                ? ['required', 'string', 'max:50']
                : ['required', 'string', 'in:CASH,TRANSFER,QRIS,DEBIT,PARTIAL'],
            'payment_method_id' => ['nullable', 'integer', 'exists:payment_methods,id'],
            'description'       => ['nullable', 'string', 'max:100'],
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response([
            'errors' => $validator->getMessageBag()
        ], 400));
    }
}

