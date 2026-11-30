<?php

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;

class AddCartItemRequest extends FormRequest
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
            'type' => ['required', 'string', 'in:product,combo'],
            'product_size_id' => ['required_if:type,product', 'nullable', 'integer', 'min:1'],
            'combo_id' => ['required_if:type,combo', 'nullable', 'integer', 'min:1'],
            'addon_ids' => ['sometimes', 'array'],
            'addon_ids.*' => ['integer', 'min:1'],
            'quantity' => ['sometimes', 'integer', 'min:1', 'max:99'],
        ];
    }
}
