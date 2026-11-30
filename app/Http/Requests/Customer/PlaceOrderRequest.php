<?php

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;

class PlaceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'payment_id' => ['required', 'integer', 'exists:payment_methods,payment_id'],
            'shipping_info_id' => ['nullable', 'integer', 'min:1'],
            'receiver_name' => ['required_without:shipping_info_id', 'nullable', 'string', 'max:255'],
            'phone_number' => ['required_without:shipping_info_id', 'nullable', 'string', 'regex:/^[0-9]{10}$/'],
            'city' => ['required_without:shipping_info_id', 'nullable', 'string', 'max:255'],
            'district' => ['required_without:shipping_info_id', 'nullable', 'string', 'max:255'],
            'address' => ['required_without:shipping_info_id', 'nullable', 'string', 'max:255'],
            'customer_note' => ['nullable', 'string', 'max:255'],
            'used_point' => ['sometimes', 'integer', 'min:0'],
            'save_shipping_info' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone_number.regex' => 'Enter a phone number with exactly 10 digits.',
            'payment_id.exists' => 'Selected payment method is invalid.',
        ];
    }
}
