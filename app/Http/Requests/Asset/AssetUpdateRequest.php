<?php

namespace App\Http\Requests\Asset;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class AssetUpdateRequest extends FormRequest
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
            'owner_id'      => ['required', 'numeric'],
            'item_id'       => ['required', 'numeric'],
            'quantity'      => ['required', 'numeric', 'not_in:0'],
            'flag'          => ['nullable', 'string', 'in:MASUK,KELUAR,masuk,keluar,IN,OUT,in,out,+,-'],
            'type'          => ['nullable', 'string', 'in:MASUK,KELUAR,masuk,keluar,IN,OUT,in,out,+,-'],
            'cogs'          => ['nullable', 'numeric', 'min:0'],
            'selling_price' => ['nullable', 'numeric', 'min:0'],
            'description'   => ['nullable', 'string', 'max:100'],
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response([
            'errors' => $validator->getMessageBag()
        ], 400));
    }
}

