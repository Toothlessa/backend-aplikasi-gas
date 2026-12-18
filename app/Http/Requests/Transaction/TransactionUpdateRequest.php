<?php

namespace App\Http\Requests\Transaction;

use App\Enums\FulfillmentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class TransactionUpdateRequest extends FormRequest
{
   
    public function authorize(): bool
    {
        return $this->user() != null;
    }

    public function rules(): array
    {
        // return [
        //     'customer_id'   => ['required', 'numeric'],
        //     'item_id'       => ['required', 'numeric'],
        //     'quantity'      => ['required', 'numeric', 'min:1'],
        //     'description'   => ['max:100'],
        //     'amount'        => ['required', 'numeric', 'min:0'],
        // ];
        return [
            # customer
            'customer_id'   => ['required', 'numeric'],
            # item
            'item_id'       => ['required', 'numeric'],
            # transaction
            'quantity'         => ['required', 'numeric', 'min:1'],
            'description'      => ['nullable', 'max:100'],
            'amount'           => ['required', 'numeric', 'min:0'],
            'fulfillment_type' => ['nullable', 'string', Rule::enum(FulfillmentType::class)],
            # payment
            'payment_method'    => $this->filled('payment_method_id')
                ? ['required', 'string', 'max:50']
                : ['required', 'in:CASH,PARTIAL'],
            'payment_method_id' => ['nullable', 'integer', 'exists:payment_methods,id'],
            'paid_amount'       => ['required', 'numeric', 'min:0'],
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response([
            "errors" => $validator->getMessageBag()
        ], 400));
    }
}
