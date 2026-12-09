<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreComboRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'combo_name' => ['required', 'string', 'max:255', 'unique:combos,combo_name'],
            'price' => ['required', 'numeric', 'min:0'],
            'original_price' => ['required', 'numeric', 'gte:price'],
            'image' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'badge' => ['required', 'string', 'max:255'],
            'tag' => ['required', 'string', 'max:255'],
            'status' => ['sometimes', 'string', Rule::in(['AVAILABLE', 'UNAVAILABLE'])],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_size_id' => ['required', 'integer', 'distinct', 'exists:product_sizes,product_size_id'],
            'items.*.quantity' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'items.*.status' => ['sometimes', 'string', Rule::in(['AVAILABLE', 'UNAVAILABLE'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'combo_name.unique' => 'A combo with this name already exists.',
            'original_price.gte' => 'Original price must be greater than or equal to the combo price.',
            'items.required' => 'Please include at least one menu item size in the combo.',
            'items.*.product_size_id.distinct' => 'Duplicate product sizes are not allowed in the same combo.',
        ];
    }
}
