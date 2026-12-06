<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAddOnRequest extends FormRequest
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
        $addonId = (int) $this->route('addonId');

        return [
            'category_id' => ['nullable', 'integer', 'exists:addon_categories,category_id'],
            'addon_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('add_ons', 'addon_name')->ignore($addonId, 'addon_id'),
            ],
            'price' => ['required', 'numeric', 'min:0'],
            'image' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'addon_name.unique' => 'An add-on with this name already exists.',
        ];
    }
}
