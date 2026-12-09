<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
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
        $productId = (int) $this->route('productId');

        return [
            'category_id' => ['required', 'integer', 'exists:product_categories,category_id'],
            'product_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('products', 'product_name')->ignore($productId, 'product_id'),
            ],
            'image' => ['nullable', 'string', 'max:4000'],
            'description' => ['nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'string', Rule::in(['AVAILABLE', 'UNAVAILABLE'])],
            'tag' => ['required', 'string', 'max:255'],
            'sizes' => ['sometimes', 'array', 'min:1'],
            'sizes.*.size_id' => ['required_with:sizes', 'integer', 'distinct', 'exists:sizes,size_id'],
            'sizes.*.price' => ['required_with:sizes', 'numeric', 'min:0'],
            'addon_ids' => ['sometimes', 'array'],
            'addon_ids.*' => ['integer', 'distinct', 'exists:add_ons,addon_id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product_name.unique' => 'A product with this name already exists.',
            'sizes.min' => 'Please provide at least one serving size with a price.',
            'sizes.*.size_id.distinct' => 'Duplicate serving sizes are not allowed for the same product.',
        ];
    }
}
