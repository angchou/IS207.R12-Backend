<?php

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;

class SyncCartRequest extends FormRequest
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
            'items' => ['required', 'array', 'max:100'],
            'items.*.type' => ['required', 'string', 'in:product,combo'],
            'items.*.product_size_id' => ['nullable', 'integer', 'min:1'],
            'items.*.combo_id' => ['nullable', 'integer', 'min:1'],
            'items.*.addon_ids' => ['sometimes', 'array'],
            'items.*.addon_ids.*' => ['integer', 'min:1'],
            'items.*.quantity' => ['sometimes', 'integer', 'min:1', 'max:99'],
        ];
    }
}
